<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Campaign;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Mautic\CampaignBundle\Entity\Campaign;
use Mautic\CampaignBundle\Entity\Event;
use Mautic\CampaignBundle\Entity\FailedLeadEventLog;
use Mautic\CampaignBundle\Entity\Lead as CampaignLead;
use Mautic\CampaignBundle\Entity\LeadEventLog;
use Mautic\CategoryBundle\Entity\Category;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\FormBundle\Entity\Form;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Entity\LeadList;
use Mautic\LeadBundle\Model\LeadModel;
use MauticPlugin\MauticMcpBundle\Exception\SegmentQueryException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Read-only campaign queries behind both doors: GET /api/campaigns/{id}/stats (CampaignApiController) and the campaign MCP tools. Each query
 * checks the permission itself (campaign:campaigns:view*, plus lead:leads:view* when it returns contacts), validates its arguments and throws
 * SegmentQueryException (400, 403, 404) when it cannot answer. Nothing here writes. A user with only "own" access sees the campaigns they
 * created and only the contacts they own.
 */
class CampaignReader
{
    public const DEFAULT_LIMIT = 20;
    public const MAX_LIMIT     = 100;
    public const DEFAULT_DAYS  = 30;
    public const MAX_DAYS      = 366;

    public function __construct(
        private EntityManagerInterface $em,
        private LeadModel $leadModel,
        private CorePermissions $security,
        private UserHelper $userHelper,
    ) {
    }

    /**
     * @param array<string, mixed> $args search, publishedOnly, start, limit
     *
     * @return array<string, mixed>
     */
    public function overview(array $args): array
    {
        $owner     = $this->scope('campaign:campaigns', 'campaigns');
        $search    = isset($args['search']) ? trim($this->string($args, 'search')) : '';
        $published = $this->bool($args, 'publishedOnly');
        $start     = $this->int($args, 'start', 0, 0, PHP_INT_MAX);
        $limit     = $this->int($args, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT);

        $qb = $this->conn()->createQueryBuilder()->from($this->table(Campaign::class), 'c')->where('c.deleted IS NULL');
        if (null !== $owner) {
            $qb->andWhere('c.created_by = :owner')->setParameter('owner', $owner);
        }
        if ('' !== $search) {
            $qb->andWhere('c.name LIKE :s')->setParameter('s', '%'.addcslashes($search, '%_\\').'%');
        }
        if ($published) {
            $qb->andWhere('c.is_published = 1');
        }

        $total = (int) (clone $qb)->select('COUNT(c.id)')->executeQuery()->fetchOne();
        $rows  = $qb->select('c.id', 'c.name', 'c.is_published', 'c.publish_up', 'c.publish_down', 'c.date_added', 'c.date_modified', 'cat.title AS category')
            ->leftJoin('c', $this->table(Category::class), 'cat', 'cat.id = c.category_id')
            ->orderBy('c.name', 'ASC')->addOrderBy('c.id', 'ASC')->setFirstResult($start)->setMaxResults($limit)->executeQuery()->fetchAllAssociative();
        $counts = $this->memberCounts(array_map(static fn (array $r): int => (int) $r['id'], $rows));

        return [
            'total'     => $total,
            'count'     => count($rows),
            'campaigns' => array_map(static fn (array $r): array => CampaignFormat::summary($r + ['contactCount' => $counts[(int) $r['id']] ?? 0]), $rows),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function get(int $id): array
    {
        $row = $this->campaign($id, $this->scope('campaign:campaigns', 'campaigns'));
        $conn = $this->conn();

        $events = $conn->createQueryBuilder()->select('e.*')->from($this->table(Event::class), 'e')
            ->where('e.campaign_id = :id AND e.deleted IS NULL')->setParameter('id', $id)->orderBy('e.id', 'ASC')->executeQuery()->fetchAllAssociative();
        $segments = $conn->createQueryBuilder()->select('l.id', 'l.name')->from($this->table(LeadList::class), 'l')
            ->innerJoin('l', $this->xref('lists'), 'x', 'x.leadlist_id = l.id')->where('x.campaign_id = :id')->setParameter('id', $id)->orderBy('l.id')->executeQuery()->fetchAllAssociative();
        $forms = $conn->createQueryBuilder()->select('f.id', 'f.name')->from($this->table(Form::class), 'f')
            ->innerJoin('f', $this->xref('forms'), 'x', 'x.form_id = f.id')->where('x.campaign_id = :id')->setParameter('id', $id)->orderBy('f.id')->executeQuery()->fetchAllAssociative();

        return ['campaign' => CampaignFormat::summary($row + ['contactCount' => $this->memberCounts([$id])[$id] ?? 0]) + [
            'description'  => $row['description'],
            'allowRestart' => (bool) $row['allow_restart'],
            'segments'     => array_map(static fn (array $s): array => ['id' => (int) $s['id'], 'name' => (string) $s['name']], $segments),
            'forms'        => array_map(static fn (array $f): array => ['id' => (int) $f['id'], 'name' => (string) $f['name']], $forms),
            'events'       => array_map(CampaignFormat::event(...), $events),
        ]];
    }

    /**
     * Per event: triggered (ran in the period), nonActionPath (of those, took the "no" path), failed (failed in the period), scheduled (waiting now) and overdue (waiting past its trigger date now).
     *
     * @param array<string, mixed> $args dateFrom, dateTo (Y-m-d)
     *
     * @return array<string, mixed>
     */
    public function stats(int $id, array $args): array
    {
        $row  = $this->campaign($id, $this->scope('campaign:campaigns', 'campaigns'));
        $to   = $this->date($args, 'dateTo') ?? new \DateTime('today', new \DateTimeZone('UTC'));
        $from = $this->date($args, 'dateFrom') ?? (clone $to)->modify('-'.self::DEFAULT_DAYS.' days');
        if ($from > $to) {
            throw new SegmentQueryException('"dateFrom" must not be after "dateTo".', Response::HTTP_BAD_REQUEST);
        }
        if ($from->diff($to)->days >= self::MAX_DAYS) {
            throw new SegmentQueryException('The period is at most '.self::MAX_DAYS.' days.', Response::HTTP_BAD_REQUEST);
        }
        $start = $from->format('Y-m-d 00:00:00');
        $end   = $to->format('Y-m-d 23:59:59');
        $now   = (new \DateTime('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $conn  = $this->conn();

        $members = $conn->createQueryBuilder()
            ->select('COALESCE(SUM(manually_removed = 0), 0) AS active', 'COALESCE(SUM(manually_removed = 1), 0) AS removed')
            ->from($this->table(CampaignLead::class))->where('campaign_id = :id')->setParameter('id', $id)->executeQuery()->fetchAssociative();

        $logs = [];
        foreach ($conn->executeQuery(
            'SELECT event_id,
                    SUM(is_scheduled = 0 AND date_triggered BETWEEN :s AND :e) AS triggered,
                    SUM(is_scheduled = 0 AND non_action_path_taken = 1 AND date_triggered BETWEEN :s AND :e) AS nonaction,
                    SUM(is_scheduled = 1) AS scheduled,
                    SUM(is_scheduled = 1 AND trigger_date < :now) AS overdue
               FROM '.$this->table(LeadEventLog::class).' WHERE campaign_id = :id GROUP BY event_id',
            ['s' => $start, 'e' => $end, 'now' => $now, 'id' => $id]
        )->fetchAllAssociative() as $r) {
            $logs[(int) $r['event_id']] = $r;
        }
        $failed = [];
        foreach ($conn->executeQuery(
            'SELECT l.event_id, COUNT(*) AS n FROM '.$this->table(FailedLeadEventLog::class).' f
               INNER JOIN '.$this->table(LeadEventLog::class).' l ON l.id = f.log_id
              WHERE l.campaign_id = :id AND f.date_added BETWEEN :s AND :e GROUP BY l.event_id',
            ['s' => $start, 'e' => $end, 'id' => $id]
        )->fetchAllAssociative() as $r) {
            $failed[(int) $r['event_id']] = (int) $r['n'];
        }

        $events = [];
        foreach ($conn->createQueryBuilder()->select('e.id', 'e.name', 'e.type', 'e.event_type', 'e.parent_id', 'e.decision_path')->from($this->table(Event::class), 'e')
            ->where('e.campaign_id = :id AND e.deleted IS NULL')->setParameter('id', $id)->orderBy('e.id', 'ASC')->executeQuery()->fetchAllAssociative() as $e) {
            $l        = $logs[(int) $e['id']] ?? [];
            $events[] = [
                'id'            => (int) $e['id'],
                'name'          => (string) $e['name'],
                'type'          => (string) $e['type'],
                'kind'          => (string) $e['event_type'],
                'parent'        => null === $e['parent_id'] ? null : (int) $e['parent_id'],
                'path'          => $e['decision_path'] ?: null,
                'triggered'     => (int) ($l['triggered'] ?? 0),
                'nonActionPath' => (int) ($l['nonaction'] ?? 0),
                'failed'        => $failed[(int) $e['id']] ?? 0,
                'scheduled'     => (int) ($l['scheduled'] ?? 0),
                'overdue'       => (int) ($l['overdue'] ?? 0),
            ];
        }

        return [
            'id'       => $id,
            'name'     => (string) $row['name'],
            'contacts' => ['active' => (int) $members['active'], 'removed' => (int) $members['removed']],
            'dateFrom' => $from->format('Y-m-d'),
            'dateTo'   => $to->format('Y-m-d'),
            'events'   => $events,
        ];
    }

    /**
     * @param array<string, mixed> $args start, limit
     *
     * @return array<string, mixed>
     */
    public function contacts(int $id, array $args): array
    {
        $this->campaign($id, $this->scope('campaign:campaigns', 'campaigns'));
        $contactOwner = $this->scope('lead:leads', 'contacts');
        $start        = $this->int($args, 'start', 0, 0, PHP_INT_MAX);
        $limit        = $this->int($args, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT);

        $qb = $this->conn()->createQueryBuilder()
            ->select('c.id', 'c.email', 'c.firstname', 'c.lastname')
            ->from($this->table(Lead::class), 'c')
            ->innerJoin('c', $this->table(CampaignLead::class), 'cl', 'cl.lead_id = c.id')
            ->where('cl.campaign_id = :id AND cl.manually_removed = 0')->setParameter('id', $id);
        if (null !== $contactOwner) {
            $qb->andWhere('COALESCE(c.owner_id, c.created_by) = :owner')->setParameter('owner', $contactOwner);
        }

        $total = (int) (clone $qb)->select('COUNT(c.id)')->executeQuery()->fetchOne();
        $rows  = $qb->orderBy('c.id', 'ASC')->setFirstResult($start)->setMaxResults($limit)->executeQuery()->fetchAllAssociative();

        return [
            'campaignId' => $id,
            'total'      => $total,
            'count'      => count($rows),
            'contacts'   => array_map(CampaignFormat::contact(...), $rows),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function contactCampaigns(int $contactId): array
    {
        $this->contact($contactId);
        $rows = $this->conn()->createQueryBuilder()
            ->select('c.id', 'c.name', 'c.is_published', 'cl.date_added', 'cl.manually_added', 'cl.manually_removed')
            ->from($this->table(CampaignLead::class), 'cl')
            ->innerJoin('cl', $this->table(Campaign::class), 'c', 'c.id = cl.campaign_id')
            ->where('cl.lead_id = :lead AND c.deleted IS NULL')->setParameter('lead', $contactId)->orderBy('c.id')->executeQuery()->fetchAllAssociative();

        return ['contactId' => $contactId, 'count' => count($rows), 'campaigns' => array_map(static fn (array $r): array => [
            'id'              => (int) $r['id'],
            'name'            => (string) $r['name'],
            'published'       => (bool) $r['is_published'],
            'dateAdded'       => CampaignFormat::date($r['date_added']),
            'manuallyAdded'   => (bool) $r['manually_added'],
            'manuallyRemoved' => (bool) $r['manually_removed'],
        ], $rows)];
    }

    /**
     * The events one contact went through, newest first (scheduled ones included), in one campaign or in all campaigns the user may view.
     *
     * @param array<string, mixed> $args campaignId, start, limit
     *
     * @return array<string, mixed>
     */
    public function contactEvents(int $contactId, array $args): array
    {
        $owner      = $this->scope('campaign:campaigns', 'campaigns');
        $campaignId = isset($args['campaignId']) ? $this->int($args, 'campaignId', 0, 1, PHP_INT_MAX) : null;
        $start      = $this->int($args, 'start', 0, 0, PHP_INT_MAX);
        $limit      = $this->int($args, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT);
        if (null !== $campaignId) {
            $this->campaign($campaignId, $owner);
        }
        $this->contact($contactId);

        $qb = $this->conn()->createQueryBuilder()
            ->from($this->table(LeadEventLog::class), 'l')
            ->innerJoin('l', $this->table(Event::class), 'e', 'e.id = l.event_id')
            ->innerJoin('l', $this->table(Campaign::class), 'c', 'c.id = l.campaign_id')
            ->leftJoin('l', $this->table(FailedLeadEventLog::class), 'f', 'f.log_id = l.id')
            ->where('l.lead_id = :lead AND c.deleted IS NULL')->setParameter('lead', $contactId);
        if (null !== $campaignId) {
            $qb->andWhere('l.campaign_id = :cid')->setParameter('cid', $campaignId);
        }
        if (null !== $owner) {
            $qb->andWhere('c.created_by = :owner')->setParameter('owner', $owner);
        }

        $total = (int) (clone $qb)->select('COUNT(l.id)')->executeQuery()->fetchOne();
        $rows  = $qb->select('l.id', 'l.event_id', 'e.name AS event', 'e.type', 'e.event_type', 'l.campaign_id', 'c.name AS campaign', 'l.date_triggered', 'l.is_scheduled', 'l.trigger_date', 'l.non_action_path_taken', 'f.log_id IS NOT NULL AS failed')
            ->orderBy('l.id', 'DESC')->setFirstResult($start)->setMaxResults($limit)->executeQuery()->fetchAllAssociative();

        return ['contactId' => $contactId, 'total' => $total, 'count' => count($rows), 'events' => array_map(static fn (array $r): array => [
            'eventId'       => (int) $r['event_id'],
            'event'         => (string) $r['event'],
            'type'          => (string) $r['type'],
            'kind'          => (string) $r['event_type'],
            'campaignId'    => (int) $r['campaign_id'],
            'campaign'      => (string) $r['campaign'],
            'scheduled'     => (bool) $r['is_scheduled'],
            'triggeredAt'   => CampaignFormat::date($r['date_triggered']),
            'triggerDate'   => CampaignFormat::date($r['trigger_date']),
            'nonActionPath' => (bool) $r['non_action_path_taken'],
            'failed'        => (bool) $r['failed'],
        ], $rows)];
    }

    private function conn(): Connection
    {
        return $this->em->getConnection();
    }

    private function table(string $class): string
    {
        return $this->em->getClassMetadata($class)->getTableName();
    }

    /**
     * @param string $kind lists|forms
     */
    private function xref(string $kind): string
    {
        $prefix = substr($this->table(Campaign::class), 0, -strlen('campaigns'));

        return $prefix.('lists' === $kind ? 'campaign_leadlist_xref' : 'campaign_form_xref');
    }

    /**
     * Current members (not manually removed) per campaign.
     *
     * @param int[] $ids
     *
     * @return array<int, int>
     */
    private function memberCounts(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }
        $out = [];
        foreach ($this->conn()->createQueryBuilder()->select('campaign_id', 'COUNT(lead_id) AS n')->from($this->table(CampaignLead::class))
            ->where('manually_removed = 0 AND campaign_id IN (:ids)')->setParameter('ids', $ids, Connection::PARAM_INT_ARRAY)->groupBy('campaign_id')->executeQuery()->fetchAllAssociative() as $r) {
            $out[(int) $r['campaign_id']] = (int) $r['n'];
        }

        return $out;
    }

    /**
     * @return array<string, mixed> campaigns row plus its category title
     */
    private function campaign(int $id, ?int $owner): array
    {
        $row = $this->conn()->createQueryBuilder()->select('c.*', 'cat.title AS category')->from($this->table(Campaign::class), 'c')
            ->leftJoin('c', $this->table(Category::class), 'cat', 'cat.id = c.category_id')
            ->where('c.id = :id AND c.deleted IS NULL')->setParameter('id', $id)->executeQuery()->fetchAssociative();
        if (false === $row || (null !== $owner && (int) $row['created_by'] !== $owner)) {
            throw new SegmentQueryException("Campaign {$id} was not found.", Response::HTTP_NOT_FOUND);
        }

        return $row;
    }

    private function contact(int $contactId): void
    {
        $owner   = $this->scope('lead:leads', 'contacts');
        $contact = $this->leadModel->getEntity($contactId);
        if (!$contact instanceof Lead || (null !== $owner && (int) ($contact->getOwner()?->getId() ?? $contact->getCreatedBy()) !== $owner)) {
            throw new SegmentQueryException("Contact {$contactId} was not found.", Response::HTTP_NOT_FOUND);
        }
    }

    /**
     * @return int|null null = all records, int = only those of this user ("own" access)
     */
    private function scope(string $area, string $label): ?int
    {
        if ($this->security->isGranted($area.':viewother')) {
            return null;
        }
        if ($this->security->isGranted($area.':viewown')) {
            return (int) $this->userHelper->getUser()?->getId();
        }

        throw new SegmentQueryException("You do not have permission to view {$label} ({$area}:view*).", Response::HTTP_FORBIDDEN);
    }

    /**
     * @param array<string, mixed> $args
     */
    private function string(array $args, string $key): string
    {
        if (!is_string($args[$key])) {
            throw new SegmentQueryException("\"{$key}\" must be a string.", Response::HTTP_BAD_REQUEST);
        }

        return $args[$key];
    }

    /**
     * @param array<string, mixed> $args
     */
    private function bool(array $args, string $key): bool
    {
        if (!isset($args[$key])) {
            return false;
        }
        $value = is_string($args[$key]) ? filter_var($args[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : $args[$key];
        if (!is_bool($value)) {
            throw new SegmentQueryException("\"{$key}\" must be a boolean.", Response::HTTP_BAD_REQUEST);
        }

        return $value;
    }

    /**
     * An integer in [min, max]: below min is an error, above max is clamped to max.
     *
     * @param array<string, mixed> $args
     */
    private function int(array $args, string $key, int $default, int $min, int $max): int
    {
        if (!isset($args[$key])) {
            return $default;
        }
        $value = $args[$key];
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            throw new SegmentQueryException("\"{$key}\" must be an integer.", Response::HTTP_BAD_REQUEST);
        }
        if ((int) $value < $min) {
            throw new SegmentQueryException("\"{$key}\" must be at least {$min}.", Response::HTTP_BAD_REQUEST);
        }

        return min($max, (int) $value);
    }

    /**
     * @param array<string, mixed> $args
     */
    private function date(array $args, string $key): ?\DateTime
    {
        if (!isset($args[$key]) || '' === $args[$key]) {
            return null;
        }
        $date = is_string($args[$key]) ? \DateTime::createFromFormat('!Y-m-d', $args[$key], new \DateTimeZone('UTC')) : false;
        $errors = \DateTime::getLastErrors();
        if (false === $date || (false !== $errors && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            throw new SegmentQueryException("\"{$key}\" must be a date as YYYY-MM-DD.", Response::HTTP_BAD_REQUEST);
        }

        return $date;
    }
}
