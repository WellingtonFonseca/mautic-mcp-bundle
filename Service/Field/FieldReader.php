<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Field;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\LeadBundle\Entity\LeadField;
use Mautic\LeadBundle\Model\FieldModel;
use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;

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
}
