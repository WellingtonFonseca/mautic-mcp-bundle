<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Campaign;

/**
 * The compact shapes of campaign data. Both doors (REST and MCP tools) use them, so the outputs match.
 */
class CampaignFormat
{
    /**
     * @param array<string, mixed> $row campaigns row plus "category" (title) and "contactCount"
     *
     * @return array<string, mixed>
     */
    public static function summary(array $row): array
    {
        return [
            'id'           => (int) $row['id'],
            'name'         => (string) $row['name'],
            'published'    => (bool) $row['is_published'],
            'category'     => $row['category'] ?? null,
            'publishUp'    => self::date($row['publish_up'] ?? null),
            'publishDown'  => self::date($row['publish_down'] ?? null),
            'dateAdded'    => self::date($row['date_added'] ?? null),
            'dateModified' => self::date($row['date_modified'] ?? null),
            'contactCount' => (int) ($row['contactCount'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $row campaign_events row
     *
     * @return array<string, mixed>
     */
    public static function event(array $row): array
    {
        $trigger = ['mode' => $row['trigger_mode'] ?? null];
        if ('date' === $trigger['mode']) {
            $trigger['date'] = self::date($row['trigger_date'] ?? null);
        } elseif ('interval' === $trigger['mode']) {
            $trigger['interval'] = (int) $row['trigger_interval'];
            $trigger['unit']     = $row['trigger_interval_unit'];
        }

        return [
            'id'       => (int) $row['id'],
            'name'     => (string) $row['name'],
            'type'     => (string) $row['type'],
            'kind'     => (string) $row['event_type'],
            'parent'   => null === $row['parent_id'] ? null : (int) $row['parent_id'],
            'path'     => $row['decision_path'] ?: null,
            'trigger'  => $trigger,
        ];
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

    public static function date(mixed $value): ?string
    {
        if (null === $value || '' === $value) {
            return null;
        }

        return (new \DateTimeImmutable((string) $value, new \DateTimeZone('UTC')))->format(\DATE_ATOM);
    }
}
