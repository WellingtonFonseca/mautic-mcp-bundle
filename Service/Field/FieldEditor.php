<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Field;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Model\AuditLogModel;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\LeadBundle\Entity\Company;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Entity\LeadField;
use Mautic\LeadBundle\Model\FieldModel;
use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Service\Glossary\CustomObjectDescriptionWriter;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionPending;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Edits and reorders EXISTING core custom fields (contact and company) for fields_edit and fields_reorder (and their REST routes).
 * Needs lead:fields:full, checked first. Never changes an alias or a type. delete() removes one field (see there). A fixed (core) field only takes label and visible.
 * Removing a list option that any row still holds is ALWAYS refused (no override); a charLengthLimit below the longest stored value is refused.
 * Row scans are capped (SCAN_CAP rows) and time-limited: when a scan cannot finish, affectedRows is "unknown" and a check that needs the
 * scan (option in use, length limit) refuses, because the edit cannot be proved safe.
 */
class FieldEditor
{
    public const SCAN_CAP     = 100000;
    public const SCAN_TIMEOUT = 3000;

    /** change name => [LeadField getter, setter] */
    private const CHANGES = [
        'label'             => ['getLabel', 'setLabel'],
        'group'             => ['getGroup', 'setGroup'],
        'defaultValue'      => ['getDefaultValue', 'setDefaultValue'],
        'required'          => ['isRequired', 'setIsRequired'],
        'visible'           => ['isVisible', 'setIsVisible'],
        'listable'          => ['isListable', 'setIsListable'],
        'publiclyUpdatable' => ['getIsPubliclyUpdatable', 'setIsPubliclyUpdatable'],
        'unique'            => ['getIsUniqueIdentifier', 'setIsUniqueIdentifier'],
        'published'         => ['isPublished', 'setIsPublished'],
        'charLengthLimit'   => ['getCharLengthLimit', 'setCharLengthLimit'],
    ];

    private const BOOLEANS     = ['required', 'visible', 'listable', 'publiclyUpdatable', 'unique', 'published'];
    private const FIXED_ALLOWED = ['label', 'visible', 'description'];
    private const LIST_TYPES    = ['select', 'multiselect', 'lookup'];

    public function __construct(
        private FieldModel $fieldModel,
        private CorePermissions $security,
        private ValidatorInterface $validator,
        private AuditLogModel $auditLog,
        private EntityManagerInterface $em,
        private FieldDescriptionStore $descriptions,
        private FieldDescriptionPending $pending,
        private ?CustomObjectDescriptionWriter $customObjectDescriptions = null,
    ) {
    }

    /**
     * @param array<string, mixed> $args object, alias, changes
     *
     * @return array<string, mixed> object, alias, dryRun, applied, changes{name: {from,to}}, unchanged[], affectedRows, warnings[]
     */
    public function edit(array $args, bool $dryRun): array
    {
        $object = $this->allow($args);
        $alias  = is_string($args['alias'] ?? null) ? trim($args['alias']) : '';
        if ('' === $alias) {
            throw new FieldQueryException('"alias" is required.', 400);
        }
        $field = $this->fieldModel->getRepository()->findOneBy(['object' => FieldReader::OBJECTS[$object], 'alias' => $alias]);
        if (!$field instanceof LeadField) {
            throw new FieldQueryException("No {$object} field with alias \"{$alias}\".", 404);
        }
        $changes = $args['changes'] ?? null;
        if (!is_array($changes) || [] === $changes || array_is_list($changes)) {
            throw new FieldQueryException('"changes" must be an object with at least one change.', 400);
        }
        $this->checkKeys($field, $changes);

        $refused = $warnings = $diff = $unchanged = $new = [];
        if (!array_key_exists('description', $changes) && '' === (string) $this->descriptions->get((string) $field->getObject(), '', $alias)) {
            $refused[] = '"description" is required: this field has no description yet, send it in changes.';
        }
        foreach ($changes as $name => $value) {
            $problem = $this->normalize($field, $name, $value, $new);
            if (null !== $problem) {
                $refused[] = $problem;
            }
        }
        if ([] !== $refused) {
            throw new FieldQueryException(implode(' ', $refused), 422);
        }

        foreach ($new as $name => $to) {
            $from = $this->current($field, $name);
            if ($this->same($from, $to)) {
                $unchanged[] = $name;
                continue;
            }
            $diff[$name] = ['from' => $from, 'to' => $to];
        }

        $affected = null; // null = not counted (no change that needs a row count, or column not created yet)
        if ([] !== $diff) {
            $table = $this->table($object);
            $pending = $field->getColumnIsNotCreated();
            if ($pending) {
                $warnings[] = 'The database column of this field is not created yet (background job): no stored values to check.';
            }
            if (isset($diff['options'])) {
                if (null === $diff['options']['from']) {
                    $refused[] = 'The current option list of this field cannot be read, so removed options cannot be checked against stored values: options change refused.';
                }
                $refused = array_merge($refused, $this->optionsInUse($field, $table, $diff['options'], $pending));
            }
            if (isset($diff['charLengthLimit']) && null !== $diff['charLengthLimit']['to'] && !$pending
                && (null === $diff['charLengthLimit']['from'] || (int) $diff['charLengthLimit']['to'] < (int) $diff['charLengthLimit']['from'])) {
                $refused = array_merge($refused, $this->lengthTooLong($field, $table, (int) $diff['charLengthLimit']['to']));
            }
            if ([] !== $refused) {
                throw new FieldQueryException(implode(' ', $refused), 422);
            }
            if (array_intersect(['options', 'charLengthLimit', 'unique', 'required', 'published'], array_keys($diff)) && !$pending) {
                $affected = $this->countFilled($field, $table);
                if ('unknown' === $affected) {
                    $warnings[] = 'affectedRows is "unknown": the row count was capped at '.self::SCAN_CAP.' rows or timed out.';
                }
            }
            $warnings = array_merge($warnings, $this->warnings($field, $diff));
            if (!$this->apply($field, $diff, $dryRun, $object)) {
                throw new FieldQueryException('The edit is not valid for this field: '.$this->lastViolation, 422);
            }
        }

        return ['object' => $object, 'alias' => $alias, 'dryRun' => $dryRun, 'applied' => !$dryRun && [] !== $diff, 'changes' => $diff, 'unchanged' => $unchanged, 'affectedRows' => $affected, 'warnings' => $warnings];
    }

    /**
     * Sets or replaces the glossary description of ONE field (contact or company, fixed fields too); nothing else of the field changes.
     *
     * @param array<string, mixed> $args object, alias, description
     *
     * @return array<string, mixed> object, alias, dryRun, applied, from, to, unchanged
     */
    public function setDescription(array $args, bool $dryRun): array
    {
        if ('custom_object' === ($args['object'] ?? null)) {
            return $this->setCustomObjectDescription($args, $dryRun);
        }
        $object = $this->allow($args);
        $alias  = is_string($args['alias'] ?? null) ? trim($args['alias']) : '';
        if ('' === $alias) {
            throw new FieldQueryException('"alias" is required.', 400);
        }
        $field = $this->fieldModel->getRepository()->findOneBy(['object' => FieldReader::OBJECTS[$object], 'alias' => $alias]);
        if (!$field instanceof LeadField) {
            throw new FieldQueryException("No {$object} field with alias \"{$alias}\".", 404);
        }
        $to = is_string($args['description'] ?? null) ? trim($args['description']) : '';
        if ('' === $to || mb_strlen($to) > 1000) {
            throw new FieldQueryException('"description" must be a non-empty string up to 1000 characters.', 422);
        }
        $from      = trim((string) $this->descriptions->get((string) $field->getObject(), '', $alias));
        $unchanged = $from === $to;
        if (!$dryRun && !$unchanged) {
            $this->descriptions->upsert((string) $field->getObject(), '', $alias, $to);
            try {
                $this->auditLog->writeToLog([
                    'bundle'    => 'lead',
                    'object'    => 'field',
                    'objectId'  => (int) $field->getId(),
                    'action'    => 'update',
                    'details'   => ['mcp' => 'fields_set_description', 'object' => $object, 'alias' => $alias, 'changes' => ['description']],
                    'ipAddress' => '',
                ]);
            } catch (\Throwable) {
                // the audit is best effort: the saved description must still be reported
            }
        }

        return ['object' => $object, 'alias' => $alias, 'dryRun' => $dryRun, 'applied' => !$dryRun && !$unchanged, 'from' => $from, 'to' => $to, 'unchanged' => $unchanged];
    }

    /**
     * The "custom_object" case of setDescription: the field lives in the Custom Objects plugin; only its glossary text is written.
     * Needs the edit permission of that Custom Object (custom_objects:custom_objects:editown/editother), like the definition edit route.
     *
     * @param array<string, mixed> $args object=custom_object, customObject, alias, description
     *
     * @return array<string, mixed>
     */
    private function setCustomObjectDescription(array $args, bool $dryRun): array
    {
        $coAlias = is_string($args['customObject'] ?? null) ? trim($args['customObject']) : '';
        $alias   = is_string($args['alias'] ?? null) ? trim($args['alias']) : '';
        $writer = $this->customObjectDescriptions;
        if (null === $writer || !class_exists('MauticPlugin\\CustomObjectsBundle\\CustomObjectsBundle')) {
            throw new FieldQueryException('The Custom Objects plugin is not installed or not enabled: object=custom_object is unavailable.', 409);
        }
        if (!$this->security->isGranted('custom_objects:custom_objects:view')) {
            throw new FieldQueryException('Permission denied: custom_objects:custom_objects:view is required.', 403);
        }
        if ('' === $coAlias || '' === $alias) {
            throw new FieldQueryException('"customObject" (the Custom Object alias) and "alias" (the field alias) are required for object=custom_object.', 400);
        }
        $co = $writer->findObject($coAlias);
        if (null === $co) {
            throw new FieldQueryException("No Custom Object with alias \"{$coAlias}\".", 404);
        }
        if (!$this->security->hasEntityAccess('custom_objects:custom_objects:editown', 'custom_objects:custom_objects:editother', $co['createdBy'])) {
            throw new FieldQueryException('Permission denied: edit permission on this Custom Object is required.', 403);
        }
        if (!$writer->fieldExists($coAlias, $alias)) {
            throw new FieldQueryException("No field with alias \"{$alias}\" in Custom Object \"{$coAlias}\".", 404);
        }
        $to = is_string($args['description'] ?? null) ? trim($args['description']) : '';
        if ('' === $to || mb_strlen($to) > 1000) {
            throw new FieldQueryException('"description" must be a non-empty string up to 1000 characters.', 422);
        }
        $from      = $writer->read($coAlias, $alias);
        $unchanged = $from === $to;
        if (!$dryRun && !$unchanged) {
            $writer->write($coAlias, $alias, $to);
            try {
                $this->auditLog->writeToLog([
                    'bundle'    => 'customObjects',
                    'object'    => 'customObject',
                    'objectId'  => $co['id'],
                    'action'    => 'update',
                    'details'   => ['mcp' => 'fields_set_description', 'customObject' => $coAlias, 'alias' => $alias, 'changes' => ['description']],
                    'ipAddress' => '',
                ]);
            } catch (\Throwable) {
                // the audit is best effort: the saved description must still be reported
            }
        }

        return ['object' => 'custom_object', 'customObject' => $coAlias, 'alias' => $alias, 'dryRun' => $dryRun, 'applied' => !$dryRun && !$unchanged, 'from' => $from, 'to' => $to, 'unchanged' => $unchanged];
    }

    private string $lastViolation = '';

    /**
     * Sets the new values on the field and validates. dryRun: the managed entity is refreshed afterwards so nothing can be flushed by accident.
     *
     * @param array<string, array{from: mixed, to: mixed}> $diff
     */
    private function apply(LeadField $field, array $diff, bool $dryRun, string $object): bool
    {
        foreach ($diff as $name => $change) {
            if ('options' === $name) {
                $properties         = $field->getProperties() ?: [];
                $properties['list'] = $change['to'];
                $field->setProperties($properties);
                continue;
            }
            if ('description' === $name) {
                if (!$dryRun) {
                    $this->pending->set($field, (string) $change['to']);
                }
                continue;
            }
            [, $setter] = self::CHANGES[$name];
            $field->{$setter}($change['to']);
        }
        foreach ($this->validator->validate($field) as $violation) {
            $this->lastViolation = (string) $violation->getMessage();
            $this->em->refresh($field);

            return false;
        }
        if ($dryRun) {
            $this->em->refresh($field);

            return true;
        }

        $this->fieldModel->saveEntity($field);
        try {
            $this->auditLog->writeToLog([
                'bundle'    => 'lead',
                'object'    => 'field',
                'objectId'  => (int) $field->getId(),
                'action'    => 'update',
                'details'   => ['mcp' => 'fields_edit', 'object' => $object, 'alias' => (string) $field->getAlias(), 'changes' => array_keys($diff)],
                'ipAddress' => '',
            ]);
        } catch (\Throwable) {
            // the audit is best effort: the saved edit must still be reported
        }

        return true;
    }

    /**
     * Deletes ONE custom field (and its database column, with every value stored in it). Refused, never overridable: fixed core field,
     * unique identifier, field used by any segment filter, column still pending, field locked by another user.
     * dryRun reports blockedBy and rowsWithValue (rows holding a value; null when the column is pending; "unknown" when capped or timed out).
     * A real run (dryRun=false) needs confirmAlias equal to alias.
     *
     * @param array<string, mixed> $args object, alias, confirmAlias
     *
     * @return array<string, mixed> object, alias, label, type, dryRun, applied, deletable, blockedBy[{code,message}], rowsWithValue, warnings[]
     */
    public function delete(array $args, bool $dryRun): array
    {
        $object = $this->allow($args);
        $alias  = is_string($args['alias'] ?? null) ? trim($args['alias']) : '';
        if ('' === $alias) {
            throw new FieldQueryException('"alias" is required.', 400);
        }
        $field = $this->fieldModel->getRepository()->findOneBy(['object' => FieldReader::OBJECTS[$object], 'alias' => $alias]);
        if (!$field instanceof LeadField) {
            throw new FieldQueryException("No {$object} field with alias \"{$alias}\".", 404);
        }

        $blocked = [];
        if ($field->isFixed()) {
            $blocked[] = ['code' => 'fixed', 'message' => 'A fixed core field cannot be deleted.'];
        }
        if ($field->getIsUniqueIdentifier()) {
            $blocked[] = ['code' => 'unique_identifier', 'message' => 'The field is a unique identifier (contact dedupe and merge depend on it). Remove "unique" with fields_edit first.'];
        }
        if ($field->getColumnIsNotCreated()) {
            $blocked[] = ['code' => 'column_pending', 'message' => 'The database column of this field is not created yet (background job). Wait for it to finish.'];
        }
        if ($this->fieldModel->isLocked($field)) {
            $blocked[] = ['code' => 'locked', 'message' => 'The field is being edited by another user.'];
        }
        $segments = [];
        foreach ($this->fieldModel->getFieldSegments($field) as $segment) {
            $segments[] = ['id' => (int) $segment->getId(), 'name' => (string) $segment->getName()];
        }
        if ([] !== $segments) {
            $canName   = $this->security->isGranted('lead:lists:viewother');
            $blocked[] = ['code' => 'used_in_segment', 'message' => 'The field is used by '.count($segments).' segment filter(s); never deletable while used (remove it from the segments first).', 'segmentCount' => count($segments), 'segments' => $canName ? $segments : []];
        }

        $rows = null;
        if (!$field->getColumnIsNotCreated()) {
            $rows = $this->countFilled($field, $this->table($object));
        }
        $warnings = ['Deleting drops the database column and every value stored in it; this cannot be undone.'];
        if ('unknown' === $rows) {
            $warnings[] = 'rowsWithValue is "unknown": the row count was capped at '.self::SCAN_CAP.' rows or timed out.';
        }

        $result = ['object' => $object, 'alias' => $alias, 'label' => (string) $field->getLabel(), 'type' => (string) $field->getType(), 'dryRun' => $dryRun, 'applied' => false, 'deletable' => [] === $blocked, 'blockedBy' => $blocked, 'rowsWithValue' => $rows, 'warnings' => $warnings];
        if ([] !== $blocked) {
            if (!$dryRun) {
                throw new FieldQueryException('Field "'.$alias.'" cannot be deleted: '.implode(' ', array_column($blocked, 'message')), 422);
            }

            return $result;
        }
        if ($dryRun) {
            return $result;
        }
        if (($args['confirmAlias'] ?? null) !== $alias) {
            throw new FieldQueryException('"confirmAlias" must equal "'.$alias.'" to delete the field.', 422);
        }

        $id = (int) $field->getId();
        $this->fieldModel->deleteEntity($field);
        try {
            $this->auditLog->writeToLog([
                'bundle'    => 'lead',
                'object'    => 'field',
                'objectId'  => $id,
                'action'    => 'delete',
                'details'   => ['mcp' => 'fields_delete', 'object' => $object, 'alias' => $alias, 'rowsWithValue' => $rows],
                'ipAddress' => '',
            ]);
        } catch (\Throwable) {
            // best effort
        }

        return ['applied' => true] + $result;
    }

    /**
     * @param array<string, mixed> $args object, aliases (ordered)
     *
     * @return array<string, mixed> object, dryRun, applied, order{from[],to[]} (each {alias,order}), unchanged
     */
    public function reorder(array $args, bool $dryRun): array
    {
        $object  = $this->allow($args);
        $aliases = $args['aliases'] ?? null;
        if (!is_array($aliases) || !array_is_list($aliases) || count($aliases) < 2 || count($aliases) > FieldWriter::MAX_FIELDS
            || array_filter($aliases, static fn ($a): bool => !is_string($a) || '' === trim($a))) {
            throw new FieldQueryException('"aliases" must be a list of 2 to '.FieldWriter::MAX_FIELDS.' field aliases.', 400);
        }
        $aliases = array_map('trim', $aliases);
        if (count(array_unique($aliases)) !== count($aliases)) {
            throw new FieldQueryException('"aliases" must not repeat an alias.', 400);
        }
        $fields = [];
        foreach ($aliases as $alias) {
            $field = $this->fieldModel->getRepository()->findOneBy(['object' => FieldReader::OBJECTS[$object], 'alias' => $alias]);
            if (!$field instanceof LeadField) {
                throw new FieldQueryException("No {$object} field with alias \"{$alias}\".", 404);
            }
            $fields[$alias] = $field;
        }

        // The listed fields keep the order slots they hold now; only who sits in which slot changes. Unlisted fields never move.
        $current = array_values($fields);
        usort($current, static fn (LeadField $a, LeadField $b): int => [$a->getOrder(), $a->getId()] <=> [$b->getOrder(), $b->getId()]);
        $slots = array_map(static fn (LeadField $f): int => (int) $f->getOrder(), $current);
        $from  = array_map(static fn (LeadField $f): array => ['alias' => (string) $f->getAlias(), 'order' => (int) $f->getOrder()], $current);
        $to    = [];
        foreach ($aliases as $i => $alias) {
            $to[] = ['alias' => $alias, 'order' => $slots[$i]];
        }
        if (count(array_unique($slots)) !== count($slots)) {
            throw new FieldQueryException('The listed fields share the same order slot, so the new order is ambiguous. Fix the order in the fields screen first.', 422);
        }
        $changed = $from !== $to;

        if ($changed && !$dryRun) {
            foreach ($to as $row) {
                $fields[$row['alias']]->setOrder($row['order']);
                $this->em->persist($fields[$row['alias']]);
            }
            $this->em->flush();
            try {
                $this->auditLog->writeToLog([
                    'bundle'    => 'lead',
                    'object'    => 'field',
                    'objectId'  => 0,
                    'action'    => 'update',
                    'details'   => ['mcp' => 'fields_reorder', 'object' => $object, 'aliases' => $aliases],
                    'ipAddress' => '',
                ]);
            } catch (\Throwable) {
                // best effort
            }
        }

        return ['object' => $object, 'dryRun' => $dryRun, 'applied' => $changed && !$dryRun, 'order' => ['from' => $from, 'to' => $to], 'unchanged' => !$changed];
    }

    /**
     * @param array<string, mixed> $args
     */
    private function allow(array $args): string
    {
        if (!$this->security->isGranted('lead:fields:full')) {
            throw new FieldQueryException('Permission denied: lead:fields:full is required.', 403);
        }
        $object = $args['object'] ?? null;
        if (!is_string($object) || !isset(FieldReader::OBJECTS[$object])) {
            throw new FieldQueryException('"object" is required and must be "contact" or "company".', 400);
        }

        return $object;
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function checkKeys(LeadField $field, array $changes): void
    {
        foreach (['alias', 'type'] as $never) {
            if (array_key_exists($never, $changes)) {
                throw new FieldQueryException('A field "'.$never.'" can never be changed; create a new field instead.', 422);
            }
        }
        $unknown = array_diff(array_keys($changes), [...array_keys(self::CHANGES), 'options', 'description']);
        if ([] !== $unknown) {
            throw new FieldQueryException('Unknown change: '.implode(', ', array_map('strval', $unknown)).'.', 400);
        }
        if ($field->isFixed()) {
            $blocked = array_diff(array_keys($changes), self::FIXED_ALLOWED);
            if ([] !== $blocked) {
                throw new FieldQueryException('"'.$field->getAlias().'" is a fixed core field: only label, visible and description can change (refused: '.implode(', ', $blocked).').', 422);
            }
        }
    }

    /**
     * Validates one requested change and puts its new value in $new. Returns the refusal text, or null.
     *
     * @param array<string, mixed> $new
     */
    private function normalize(LeadField $field, string $name, mixed $value, array &$new): ?string
    {
        if (in_array($name, self::BOOLEANS, true)) {
            if (!is_bool($value)) {
                return '"'.$name.'" must be a boolean.';
            }
        } elseif ('description' === $name) {
            if (!is_string($value) || '' === trim($value) || mb_strlen(trim($value)) > 1000) {
                return '"description" must be a non-empty string up to 1000 characters.';
            }
            $value = trim($value);
        } elseif ('label' === $name) {
            if (!is_string($value) || '' === trim($value) || mb_strlen(trim($value)) > 191) {
                return '"label" must be a non-empty string up to 191 characters.';
            }
            $value = trim($value);
        } elseif ('group' === $name) {
            if (!is_string($value) || '' === trim($value)) {
                return '"group" must be a non-empty string.';
            }
            $value = trim($value);
        } elseif ('defaultValue' === $name) {
            if (null !== $value && !is_scalar($value)) {
                return '"defaultValue" must be a scalar or null.';
            }
            $value = null === $value ? null : (string) $value;
        } elseif ('charLengthLimit' === $name) {
            if (null !== $value && (!is_int($value) || $value < 1 || $value > 191)) {
                return '"charLengthLimit" must be an integer from 1 to 191, or null.';
            }
        } elseif ('options' === $name) {
            $type = (string) $field->getType();
            if (!in_array($type, self::LIST_TYPES, true)) {
                return '"options" only applies to select, multiselect and lookup fields, not "'.$type.'".';
            }
            $options = $this->options($type, $value);
            if (is_string($options)) {
                return $options;
            }
            $value = $options;
        }
        $new[$name] = $value;

        return null;
    }

    /**
     * @return list<mixed>|string normalized list (select/multiselect: [{label,value}], lookup: [string]) or the refusal text
     */
    private function options(string $type, mixed $value): array|string
    {
        if (!is_array($value) || !array_is_list($value) || [] === $value) {
            return '"options" must be a non-empty list.';
        }
        $out  = [];
        $seen = [];
        foreach ($value as $item) {
            if (is_string($item) && '' !== trim($item)) {
                $label = $val = trim($item);
            } elseif (is_array($item) && is_string($item['value'] ?? null) && '' !== trim($item['value'])) {
                $val   = trim($item['value']);
                $label = is_string($item['label'] ?? null) && '' !== trim($item['label']) ? trim($item['label']) : $val;
            } else {
                return 'Each option must be a non-empty string or {label, value}.';
            }
            if ('multiselect' === $type && str_contains($val, '|')) {
                return 'A multiselect option value cannot contain "|".';
            }
            if (isset($seen[$val])) {
                return 'Option value "'.$val.'" appears twice.';
            }
            $seen[$val] = true;
            $out[]      = 'lookup' === $type ? $val : ['label' => $label, 'value' => $val];
        }

        return $out;
    }

    private function current(LeadField $field, string $name): mixed
    {
        if ('options' === $name) {
            return $this->currentOptions($field);
        }
        if ('description' === $name) {
            return (string) $this->descriptions->get((string) $field->getObject(), '', (string) $field->getAlias());
        }
        [$getter] = self::CHANGES[$name];

        return $field->{$getter}();
    }

    /**
     * @return list<mixed>|null
     */
    private function currentOptions(LeadField $field): ?array
    {
        $list = ($field->getProperties() ?: [])['list'] ?? null;
        if (null === $list || '' === $list || [] === $list) {
            return [];
        }
        // legacy storage: 'a|b|c'
        if (is_string($list)) {
            $list = explode('|', $list);
        }
        if (!is_array($list)) {
            return null;
        }
        $isList = array_is_list($list);
        $out    = [];
        foreach ($list as $key => $item) {
            if (is_array($item)) {
                $val   = (string) ($item['value'] ?? $item['label'] ?? '');
                $label = (string) ($item['label'] ?? $val);
            } elseif (is_scalar($item)) {
                // plain string, or value => label map
                $val   = $isList ? (string) $item : (string) $key;
                $label = (string) $item;
            } else {
                return null;
            }
            $out[] = 'lookup' === $field->getType() ? $val : ['label' => $label, 'value' => $val];
        }

        return $out;
    }

    private function same(mixed $from, mixed $to): bool
    {
        return json_encode($from) === json_encode($to);
    }

    /**
     * @param array<string, array{from: mixed, to: mixed}> $diff
     *
     * @return string[]
     */
    private function warnings(LeadField $field, array $diff): array
    {
        $w = [];
        if (isset($diff['unique'])) {
            $w[] = 'Changing "unique" changes which fields identify a contact: contact dedupe and merge behave differently afterwards.';
        }
        if (isset($diff['published']) && false === $diff['published']['to'] && $this->fieldModel->isUsedField($field)) {
            $w[] = 'The field is used by segment filters; unpublishing it may break them.';
        }
        if (isset($diff['required']) && true === $diff['required']['to']) {
            $w[] = 'Existing rows with an empty value are not changed; forms and edits will require a value.';
        }
        if (isset($diff['defaultValue'])) {
            $w[] = 'defaultValue only applies to new contacts; stored values are not changed.';
        }

        return $w;
    }

    private function table(string $object): string
    {
        return $this->em->getClassMetadata('contact' === $object ? Lead::class : Company::class)->getTableName();
    }

    /**
     * @param array{from: mixed, to: mixed} $change
     *
     * @return string[] refusals
     */
    private function optionsInUse(LeadField $field, string $table, array $change, bool $pending): array
    {
        $values = static fn (mixed $list): array => array_map(static fn ($o): string => is_array($o) ? (string) $o['value'] : (string) $o, is_array($list) ? $list : []);
        $removed = array_values(array_diff($values($change['from']), $values($change['to'])));
        if ([] === $removed || $pending) {
            return [];
        }
        $col      = $this->em->getConnection()->quoteIdentifier((string) $field->getAlias());
        $multi    = 'multiselect' === $field->getType();
        $refusals = [];
        foreach ($removed as $value) {
            $where = $multi ? "CONCAT('|', {$col}, '|') LIKE :v" : "{$col} = :v";
            $param = $multi ? '%|'.addcslashes($value, '\\%_').'|%' : $value;
            try {
                $found = $this->em->getConnection()->fetchOne("SELECT /*+ MAX_EXECUTION_TIME(".self::SCAN_TIMEOUT.") */ 1 FROM {$table} WHERE {$where} LIMIT 1", ['v' => $param]);
            } catch (\Throwable) {
                $refusals[] = 'Option "'.$value.'" cannot be removed: the check for contacts using it timed out or failed, so it cannot be proved unused.';
                continue;
            }
            if (false !== $found) {
                $refusals[] = 'Option "'.$value.'" cannot be removed: stored values still use it (never overridable).';
            }
        }

        return $refusals;
    }

    /**
     * @return string[] refusals
     */
    private function lengthTooLong(LeadField $field, string $table, int $limit): array
    {
        $col = $this->em->getConnection()->quoteIdentifier((string) $field->getAlias());
        try {
            $row = $this->em->getConnection()->fetchAssociative("SELECT /*+ MAX_EXECUTION_TIME(".self::SCAN_TIMEOUT.") */ MAX(CHAR_LENGTH(c)) AS m, COUNT(*) AS n FROM (SELECT {$col} AS c FROM {$table} WHERE {$col} IS NOT NULL LIMIT ".(self::SCAN_CAP + 1).') x');
        } catch (\Throwable) {
            return ['"charLengthLimit" cannot be lowered: the check of the longest stored value timed out or failed.'];
        }
        $max = (int) ($row['m'] ?? 0);
        if ($max > $limit) {
            return ['"charLengthLimit" '.$limit.' is below the longest stored value ('.$max.' characters).'];
        }
        if ((int) ($row['n'] ?? 0) > self::SCAN_CAP) {
            return ['"charLengthLimit" cannot be lowered: more than '.self::SCAN_CAP.' rows hold a value, so the longest one could not be proved to fit.'];
        }

        return [];
    }

    private function countFilled(LeadField $field, string $table): int|string
    {
        $col = $this->em->getConnection()->quoteIdentifier((string) $field->getAlias());
        try {
            $n = (int) $this->em->getConnection()->fetchOne("SELECT /*+ MAX_EXECUTION_TIME(".self::SCAN_TIMEOUT.") */ COUNT(*) FROM (SELECT 1 FROM {$table} WHERE {$col} IS NOT NULL AND CAST({$col} AS CHAR) <> '' LIMIT ".(self::SCAN_CAP + 1).') x');
        } catch (\Throwable) {
            return 'unknown';
        }

        return $n > self::SCAN_CAP ? 'unknown' : $n;
    }
}
