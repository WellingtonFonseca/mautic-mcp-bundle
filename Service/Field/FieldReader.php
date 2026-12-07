<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Field;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\LeadBundle\Entity\LeadField;
use Mautic\LeadBundle\Model\FieldModel;
use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;

/**
 * Read-only queries on the core custom fields (contact and company) for the field MCP tools. Same data as core GET /api/fields/{object}.
 * Each query checks lead:fields:view before it looks anything up. Nothing here writes. A field whose column was not created yet (the
 * background column job has not run) is reported with columnPending=true: it is not usable until the column exists.
 */
class FieldReader
{
    public const OBJECTS = ['contact' => 'lead', 'company' => 'company'];

    public function __construct(
        private FieldModel $fieldModel,
        private CorePermissions $security,
        private FieldDescriptionStore $descriptions,
    ) {
    }

    /**
     * @param array<string, mixed> $args object, search, publishedOnly
     *
     * @return array<string, mixed>
     */
    public function list(array $args): array
    {
        $this->allow();
        $object = $this->object($args);
        $search = isset($args['search']) ? mb_strtolower(trim($this->string($args, 'search'))) : '';
        $only   = isset($args['publishedOnly']) && true === $args['publishedOnly'];

        $fields = [];
        foreach ($this->fieldModel->getRepository()->findBy(['object' => self::OBJECTS[$object]], ['order' => 'ASC', 'id' => 'ASC']) as $field) {
            /** @var LeadField $field */
            if ($only && !$field->isPublished()) {
                continue;
            }
            if ('' !== $search && !str_contains(mb_strtolower($field->getLabel().' '.$field->getAlias()), $search)) {
                continue;
            }
            $fields[] = $this->summary($field);
        }

        return ['object' => $object, 'count' => count($fields), 'fields' => $fields];
    }

    /**
     * @param array<string, mixed> $args object, alias
     *
     * @return array<string, mixed>
     */
    public function get(array $args): array
    {
        $this->allow();
        $object = $this->object($args);
        $alias  = trim($this->string($args, 'alias'));
        if ('' === $alias) {
            throw new FieldQueryException('"alias" is required.', 400);
        }

        $field = $this->fieldModel->getRepository()->findOneBy(['object' => self::OBJECTS[$object], 'alias' => $alias]);
        if (!$field instanceof LeadField) {
            throw new FieldQueryException("No {$object} field with alias \"{$alias}\".", 404);
        }

        return ['object' => $object, 'field' => $this->summary($field) + [
            'defaultValue'  => $field->getDefaultValue(),
            'properties'    => $field->getProperties(),
            'usedInSegment' => $this->fieldModel->isUsedField($field),
        ]];
    }

    /**
     * Segments whose filters use the field. Names only with lead:lists:viewother (else count only, segmentsHidden=true).
     *
     * @param array<string, mixed> $args object, alias
     *
     * @return array<string, mixed>
     */
    public function usage(array $args): array
    {
        $this->allow();
        $object = $this->object($args);
        $field  = $this->find($object, trim($this->string($args, 'alias')));

        $segments = [];
        foreach ($this->fieldModel->getFieldSegments($field) as $segment) {
            $segments[] = ['id' => (int) $segment->getId(), 'name' => (string) $segment->getName()];
        }
        $result = ['object' => $object, 'alias' => $field->getAlias(), 'usedInSegment' => [] !== $segments, 'segmentCount' => count($segments)];

        if ($this->security->isGranted('lead:lists:viewother')) {
            return $result + ['segments' => $segments, 'segmentsHidden' => false];
        }

        return $result + ['segments' => [], 'segmentsHidden' => true];
    }

    /**
     * Clone-style definition of the non-fixed fields (or only the given aliases): same shape a later apply can take. definitionVersion is a
     * hash of the fields content (ids excluded), so two instances with the same fields give the same version.
     *
     * @param array<string, mixed> $args object, aliases
     *
     * @return array<string, mixed>
     */
    public function definition(array $args): array
    {
        $this->allow();
        $object  = $this->object($args);
        $aliases = $args['aliases'] ?? null;
        if (null !== $aliases && (!is_array($aliases) || array_filter($aliases, static fn ($a): bool => !is_string($a) || '' === trim($a)))) {
            throw new FieldQueryException('"aliases" must be a list of non-empty strings.', 400);
        }

        $fields = [];
        if (is_array($aliases) && [] !== $aliases) {
            foreach (array_values(array_unique(array_map('trim', $aliases))) as $alias) {
                $fields[] = $this->find($object, $alias);
            }
        } else {
            foreach ($this->fieldModel->getRepository()->findBy(['object' => self::OBJECTS[$object]], ['order' => 'ASC', 'id' => 'ASC']) as $field) {
                if (!$field->isFixed()) {
                    $fields[] = $field;
                }
            }
        }

        usort($fields, static fn (LeadField $a, LeadField $b): int => [$a->getOrder(), $a->getId()] <=> [$b->getOrder(), $b->getId()]);

        $list = array_map(fn (LeadField $f): array => [
            'alias'            => (string) $f->getAlias(),
            'description'      => $this->description($f),
            'label'            => (string) $f->getLabel(),
            'type'             => (string) $f->getType(),
            'group'            => (string) $f->getGroup(),
            'isPublished'      => (bool) $f->isPublished(),
            'isRequired'       => (bool) $f->isRequired(),
            'isFixed'          => (bool) $f->isFixed(),
            'isVisible'        => (bool) $f->isVisible(),
            'isListable'       => (bool) $f->isListable(),
            'isUniqueIdentifier' => (bool) $f->getIsUniqueIdentifier(),
            'order'            => (int) $f->getOrder(),
            'defaultValue'     => $f->getDefaultValue(),
            'properties'       => $f->getProperties(),
        ], $fields);

        return ['object' => $object, 'definitionVersion' => sha1((string) json_encode($list)), 'count' => count($list), 'fields' => $list];
    }

    private function find(string $object, string $alias): LeadField
    {
        if ('' === $alias) {
            throw new FieldQueryException('"alias" is required.', 400);
        }
        $field = $this->fieldModel->getRepository()->findOneBy(['object' => self::OBJECTS[$object], 'alias' => $alias]);
        if (!$field instanceof LeadField) {
            throw new FieldQueryException("No {$object} field with alias \"{$alias}\".", 404);
        }

        return $field;
    }

    private function allow(): void
    {
        if (!$this->security->isGranted('lead:fields:view')) {
            throw new FieldQueryException('Permission denied: lead:fields:view is required.', 403);
        }
    }

    /**
     * @param array<string, mixed> $args
     */
    private function object(array $args): string
    {
        $object = $args['object'] ?? null;
        if (!is_string($object) || !isset(self::OBJECTS[$object])) {
            throw new FieldQueryException('"object" is required and must be "contact" or "company".', 400);
        }

        return $object;
    }

    /**
     * @param array<string, mixed> $args
     */
    private function string(array $args, string $key): string
    {
        $value = $args[$key] ?? null;
        if (!is_string($value)) {
            throw new FieldQueryException("\"{$key}\" is required and must be a string.", 400);
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(LeadField $field): array
    {
        return [
            'id'               => (int) $field->getId(),
            'label'            => (string) $field->getLabel(),
            'alias'            => (string) $field->getAlias(),
            'description'      => $this->description($field),
            'type'             => (string) $field->getType(),
            'group'            => (string) $field->getGroup(),
            'published'        => (bool) $field->isPublished(),
            'required'         => (bool) $field->isRequired(),
            'fixed'            => (bool) $field->isFixed(),
            'visible'          => (bool) $field->isVisible(),
            'listable'         => (bool) $field->isListable(),
            'uniqueIdentifier' => (bool) $field->getIsUniqueIdentifier(),
            'order'            => (int) $field->getOrder(),
            'columnPending'    => (bool) $field->getColumnIsNotCreated(),
        ];
    }

    /** The glossary description of the field ('' when none). */
    private function description(LeadField $field): string
    {
        return (string) $this->descriptions->get((string) $field->getObject(), '', (string) $field->getAlias());
    }
}
