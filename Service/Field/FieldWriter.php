<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Field;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Model\AuditLogModel;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\LeadBundle\Entity\LeadField;
use Mautic\LeadBundle\Field\Exception\AbortColumnCreateException;
use Mautic\LeadBundle\Field\Exception\CustomFieldLimitException;
use Mautic\LeadBundle\Helper\FormFieldHelper;
use Mautic\LeadBundle\Model\FieldModel;
use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionPending;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Add-only writes of the core custom fields (contact and company): creates fields that do not exist yet, never changes or deletes an
 * existing one. Used by fields_apply_definition and fields_create (and their REST routes). Needs lead:fields:full, checked first.
 * Same core calls as POST /api/fields/{object}/new: FieldModel::saveEntity creates the column, or leaves it to the background job
 * (create_custom_field_in_background): then the field is reported with columnPending=true and it is NOT usable yet (never waited for).
 * An alias is never renamed: an alias that is taken (any object: core keeps aliases unique), reserved or malformed is refused.
 */
class FieldWriter
{
    public const MAX_FIELDS = 100;

    public function __construct(
        private FieldModel $fieldModel,
        private CorePermissions $security,
        private ValidatorInterface $validator,
        private TranslatorInterface $translator,
        private AuditLogModel $auditLog,
        private EntityManagerInterface $em,
        private FieldDescriptionPending $pending,
        private FieldDescriptionStore $descriptions,
    ) {
    }

    /**
     * @param array<string, mixed> $args object, definition{fields[]} (as fields_get_definition exports), descriptions{alias: text} (optional: fills the missing description of a NEW field), dryRun
     *
     * @return array<string, mixed> object, dryRun, created[], unchanged[], typeMismatches[], aliasCollisions[], invalid[], columnPending[], limitHit, notApplied[], missingDescription[], descriptionCopied[], descriptionKept[]
     */
    public function apply(array $args, bool $dryRun): array
    {
        if (!$this->security->isGranted('lead:fields:full')) {
            throw new FieldQueryException('Permission denied: lead:fields:full is required.', 403);
        }
        $object = $args['object'] ?? null;
        if (!is_string($object) || !isset(FieldReader::OBJECTS[$object])) {
            throw new FieldQueryException('"object" is required and must be "contact" or "company".', 400);
        }
        $definition = $args['definition'] ?? null;
        $fields     = is_array($definition) ? ($definition['fields'] ?? null) : null;
        if (!is_array($fields) || [] === $fields || !array_is_list($fields) || count($fields) > self::MAX_FIELDS) {
            throw new FieldQueryException('"definition.fields" must be a list of 1 to '.self::MAX_FIELDS.' field definitions.', 400);
        }
        if (isset($definition['object']) && $definition['object'] !== $object) {
            throw new FieldQueryException('The definition is for object "'.(is_string($definition['object']) ? $definition['object'] : '?').'", not "'.$object.'".', 400);
        }

        $overrides = $args['descriptions'] ?? [];
        if (!is_array($overrides) || array_is_list($overrides) && [] !== $overrides) {
            throw new FieldQueryException('"descriptions" must be an object {alias: text}.', 400);
        }
        $missing = $this->missingDescriptions($fields, $overrides);
        if (!$dryRun && [] !== $missing) {
            throw new FieldQueryException('Nothing was applied: these new fields have no description: '.implode(', ', $missing).'. Send "description" on each field or "descriptions": {alias: text} covering all of them (dryRun lists them in missingDescription).', 422);
        }

        $report = ['object' => $object, 'dryRun' => $dryRun, 'created' => [], 'unchanged' => [], 'typeMismatches' => [], 'aliasCollisions' => [], 'invalid' => [], 'columnPending' => [], 'limitHit' => false, 'notApplied' => [], 'missingDescription' => $missing, 'descriptionCopied' => [], 'descriptionKept' => []];
        $types  = array_keys((new FormFieldHelper())->getTypes());
        $seen   = [];
        $order  = $this->nextOrder($object);
        $emClosed = false;

        foreach ($fields as $i => $raw) {
            $alias = is_array($raw) && is_string($raw['alias'] ?? null) ? trim($raw['alias']) : '';
            if ($report['limitHit'] || $emClosed) {
                $report['notApplied'][] = $alias;
                continue;
            }
            if (!is_array($raw)) {
                $report['invalid'][] = ['index' => $i, 'alias' => '', 'error' => 'A field definition must be an object.'];
                continue;
            }
            if (isset($seen[$alias])) {
                $report['aliasCollisions'][] = ['alias' => $alias, 'reason' => 'The alias appears twice in the definition.'];
                continue;
            }
            $seen[$alias] = true;

            if (1 !== preg_match('/^[a-z][a-z0-9_]{0,24}$/', $alias)) {
                $report['aliasCollisions'][] = ['alias' => $alias, 'reason' => 'Alias must start with a lowercase letter and have only a-z, 0-9 and _ (up to 25 characters).'];
                continue;
            }
            $type = is_string($raw['type'] ?? null) ? $raw['type'] : '';
            if (!in_array($type, $types, true)) {
                $report['invalid'][] = ['index' => $i, 'alias' => $alias, 'error' => 'Unknown type "'.$type.'" (see fields_types).'];
                continue;
            }

            if (is_string($overrides[$alias] ?? null) && '' === trim((string) ($raw['description'] ?? ''))) {
                $raw['description'] = $overrides[$alias];
            }

            $existing = $this->fieldModel->getRepository()->findOneBy(['alias' => $alias]);
            if ($existing instanceof LeadField) {
                if ($existing->getObject() !== FieldReader::OBJECTS[$object]) {
                    $report['aliasCollisions'][] = ['alias' => $alias, 'reason' => 'The alias is used by a field of the other object (aliases are unique across contact and company).'];
                } elseif ($existing->getType() !== $type) {
                    $report['typeMismatches'][] = ['alias' => $alias, 'existingType' => (string) $existing->getType(), 'definitionType' => $type];
                } else {
                    $report['unchanged'][] = $alias;
                    $error = $this->carryDescription($existing, $raw, $dryRun, $report);
                    if (null !== $error) {
                        $report['invalid'][] = ['index' => $i, 'alias' => $alias, 'error' => $error];
                    }
                }
                continue;
            }

            if (in_array($alias, $missing, true)) {
                continue;
            }
            $field = $this->build($object, $alias, $type, $raw, $order);
            if (is_string($field)) {
                $report['invalid'][] = ['index' => $i, 'alias' => $alias, 'error' => $field];
                continue;
            }
            $problem = $this->violation($field);
            if (null !== $problem) {
                $report[$problem[0]][] = 'aliasCollisions' === $problem[0] ? ['alias' => $alias, 'reason' => $problem[1]] : ['index' => $i, 'alias' => $alias, 'error' => $problem[1]];
                continue;
            }
            ++$order;

            if ($dryRun) {
                $report['created'][] = $this->summary($field);
                continue;
            }
            try {
                $this->fieldModel->saveEntity($field);
            } catch (AbortColumnCreateException) {
                // core saved the field and left the column to the background job
            } catch (CustomFieldLimitException) {
                $report['limitHit'] = true;
                $report['notApplied'][] = $alias;
                continue;
            } catch (\Throwable $e) {
                if ($e instanceof \Doctrine\DBAL\Exception && $e->getMessage() === $this->translator->trans('mautic.lead.field.max_column_error')) {
                    $report['limitHit']     = true;
                    $report['notApplied'][] = $alias;
                    continue;
                }
                $report['invalid'][]    = ['index' => $i, 'alias' => $alias, 'error' => 'Could not create the field: '.$e->getMessage()];
                $report['notApplied'][] = $alias;
                // a DB/ORM failure closes the EntityManager: nothing else can be written, the remaining aliases go to notApplied
                $emClosed = !$this->em->isOpen();
                continue;
            }
            $created = $this->summary($field) + ['id' => (int) $field->getId()];
            $report['created'][] = $created;
            if ($field->getColumnIsNotCreated()) {
                $report['columnPending'][] = $alias;
            }
        }

        if (!$dryRun && [] !== $report['created']) {
            try {
                $this->auditLog->writeToLog([
                    'bundle'    => 'lead',
                    'object'    => 'field',
                    'objectId'  => 0,
                    'action'    => 'create',
                    'details'   => ['mcp' => 'fields_apply', 'object' => $object, 'created' => array_column($report['created'], 'alias')],
                    'ipAddress' => '',
                ]);
            } catch (\Throwable) {
                // the audit is best effort (e.g. EntityManager closed): the report of the created fields must still be returned
            }
        }

        return $report;
    }

    /**
     * Aliases of NEW fields (valid alias, not in the database yet) that have no description, neither in the field nor in $overrides.
     *
     * @param array<int, mixed>    $fields
     * @param array<string, mixed> $overrides
     *
     * @return string[]
     */
    private function missingDescriptions(array $fields, array $overrides): array
    {
        $missing = [];
        foreach ($fields as $raw) {
            $alias = is_array($raw) && is_string($raw['alias'] ?? null) ? trim($raw['alias']) : '';
            if (1 !== preg_match('/^[a-z][a-z0-9_]{0,24}$/', $alias) || in_array($alias, $missing, true)) {
                continue;
            }
            $text = is_string($raw['description'] ?? null) ? trim($raw['description']) : '';
            if ('' === $text && is_string($overrides[$alias] ?? null)) {
                $text = trim($overrides[$alias]);
            }
            if ('' === $text && !$this->fieldModel->getRepository()->findOneBy(['alias' => $alias]) instanceof LeadField) {
                $missing[] = $alias;
            }
        }

        return $missing;
    }

    /**
     * An existing target field keeps its description; the definition's one is copied only when the target has none (never overwritten).
     *
     * @param array<string, mixed> $raw
     * @param array<string, mixed> $report
     *
     * @return string|null error when the description is over 1000 characters (nothing is stored), else null
     */
    private function carryDescription(LeadField $existing, array $raw, bool $dryRun, array &$report): ?string
    {
        $text = is_string($raw['description'] ?? null) ? trim($raw['description']) : '';
        if ('' === $text) {
            return null;
        }
        if (mb_strlen($text) > 1000) {
            return '"description" must be up to 1000 characters.';
        }
        $alias   = (string) $existing->getAlias();
        $current = trim((string) $this->descriptions->get((string) $existing->getObject(), '', $alias));
        if ('' === $current) {
            if (!$dryRun) {
                $this->descriptions->upsert((string) $existing->getObject(), '', $alias, $text);
            }
            $report['descriptionCopied'][] = $alias;
        } elseif ($current !== $text) {
            $report['descriptionKept'][] = $alias;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function build(string $object, string $alias, string $type, array $raw, int $order): LeadField|string
    {
        $label = is_string($raw['label'] ?? null) ? trim($raw['label']) : '';
        if ('' === $label || mb_strlen($label) > 191) {
            return '"label" is required (up to 191 characters).';
        }
        foreach (['isPublished', 'isRequired', 'isVisible', 'isListable', 'isUniqueIdentifier'] as $flag) {
            if (isset($raw[$flag]) && !is_bool($raw[$flag])) {
                return '"'.$flag.'" must be a boolean.';
            }
        }
        if (isset($raw['properties']) && !is_array($raw['properties'])) {
            return '"properties" must be an object.';
        }
        $description = is_string($raw['description'] ?? null) ? trim($raw['description']) : '';
        if ('' === $description || mb_strlen($description) > 1000) {
            return '"description" is required (what the field and its values mean, up to 1000 characters).';
        }
        $default = $raw['defaultValue'] ?? null;
        if (null !== $default && !is_scalar($default)) {
            return '"defaultValue" must be a scalar.';
        }

        $field = new LeadField();
        $field->setObject(FieldReader::OBJECTS[$object]);
        $field->setAlias($alias);
        $field->setLabel($label);
        $this->pending->set($field, $description);
        $field->setType($type);
        $field->setGroup(is_string($raw['group'] ?? null) && '' !== $raw['group'] ? $raw['group'] : 'core');
        $field->setIsPublished($raw['isPublished'] ?? true);
        $field->setIsRequired($raw['isRequired'] ?? false);
        $field->setIsVisible($raw['isVisible'] ?? true);
        $field->setIsListable($raw['isListable'] ?? true);
        $field->setIsUniqueIdentifier($raw['isUniqueIdentifier'] ?? false);
        $field->setIsFixed(false);
        // an incoming "order" is ignored: core would reorder the existing fields
        $field->setOrder($order);
        $field->setDefaultValue(null === $default ? null : (string) $default);

        $set = $this->fieldModel->setFieldProperties($field, $raw['properties'] ?? []);
        if (true !== $set) {
            return 'Invalid properties: '.(is_string($set) ? $set : 'not valid for this type').'.';
        }

        return $field;
    }

    /**
     * @return array{0: string, 1: string}|null [report key, message]
     */
    private function violation(LeadField $field): ?array
    {
        foreach ($this->validator->validate($field) as $violation) {
            $message = (string) $violation->getMessage();

            return ['alias' === $violation->getPropertyPath() || '' === $violation->getPropertyPath() ? 'aliasCollisions' : 'invalid', $message];
        }

        return null;
    }

    private function nextOrder(string $object): int
    {
        $max = 0;
        foreach ($this->fieldModel->getRepository()->findBy(['object' => FieldReader::OBJECTS[$object]]) as $field) {
            $max = max($max, (int) $field->getOrder());
        }

        return $max + 1;
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(LeadField $field): array
    {
        return ['alias' => (string) $field->getAlias(), 'label' => (string) $field->getLabel(), 'type' => (string) $field->getType(), 'group' => (string) $field->getGroup(), 'order' => (int) $field->getOrder()];
    }
}
