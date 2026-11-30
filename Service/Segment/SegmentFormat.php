<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Segment;

use Mautic\LeadBundle\Entity\LeadList;

/**
 * The compact shapes of segment data. Both doors (REST and MCP tools) use them, so the outputs match.
 */
class SegmentFormat
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(LeadList $segment, int $contactCount): array
    {
        return [
            'id'           => (int) $segment->getId(),
            'name'         => (string) $segment->getName(),
            'alias'        => (string) $segment->getAlias(),
            'published'    => (bool) $segment->isPublished(),
            'global'       => (bool) $segment->getIsGlobal(),
            'filterCount'  => count($segment->getFilters()),
            'contactCount' => $contactCount,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(LeadList $segment, int $contactCount): array
    {
        $built = $segment->getLastBuiltDate();

        return self::summary($segment, $contactCount) + [
            'description' => $segment->getDescription(),
            'lastBuilt'   => $built?->format(\DATE_ATOM),
            'filters'     => self::filters($segment->getFilters()),
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $filters
     *
     * @return array<int, array<string, mixed>>
     */
    public static function filters(array $filters): array
    {
        return array_map(static function (array $f): array {
            $value = $f['properties']['filter'] ?? $f['filter'] ?? null;

            return [
                'glue'     => $f['glue'] ?? null,
                'object'   => $f['object'] ?? null,
                'field'    => $f['field'] ?? null,
                'type'     => $f['type'] ?? null,
                'operator' => $f['operator'] ?? null,
                'value'    => $value,
            ];
        }, array_values($filters));
    }

    /**
     * @param array<string, mixed> $row id, email, firstname, lastname
     *
     * @return array<string, mixed>
     */
    public static function contact(array $row): array
    {
        return [
            'id'    => (int) $row['id'],
            'email' => $row['email'] ?? null,
            'name'  => trim(($row['firstname'] ?? '').' '.($row['lastname'] ?? '')),
        ];
    }
}
