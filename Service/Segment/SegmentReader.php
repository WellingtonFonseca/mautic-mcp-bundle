<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Segment;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CampaignBundle\Entity\Campaign;
use Mautic\CampaignBundle\Model\CampaignModel;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\EmailBundle\Entity\Email;
use Mautic\EmailBundle\Model\EmailModel;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Entity\LeadList;
use Mautic\LeadBundle\Entity\ListLead;
use Mautic\LeadBundle\Model\LeadModel;
use Mautic\LeadBundle\Model\ListModel;
use MauticPlugin\MauticMcpBundle\Exception\SegmentQueryException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Read-only segment queries behind both doors: the /api/segments/* routes (SegmentApiController) and the segment MCP tools. Each query
 * checks the permission itself (lead:lists:view*, plus lead:leads:view* when it returns contacts), validates its arguments and throws
 * SegmentQueryException (400, 403, 404) when it cannot answer. Nothing here writes. Counts come from the segment count cache, never a live
 * COUNT. A user with only "own" access sees the segments they created and the global ones (as the Mautic screen does) and only the contacts
 * they own.
 */
class SegmentReader
{
    public const DEFAULT_LIMIT = 20;
    public const MAX_LIMIT     = 100;
    public const DEFAULT_DAYS  = 30;
    public const MAX_DAYS      = 366;

    public function __construct(
        private EntityManagerInterface $em,
        private ListModel $listModel,
        private LeadModel $leadModel,
        private CampaignModel $campaignModel,
        private EmailModel $emailModel,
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
        $owner     = $this->scope('lead:lists', 'segments');
        $search    = isset($args['search']) ? trim($this->string($args, 'search')) : '';
        $published = $this->bool($args, 'publishedOnly');
        $start     = $this->int($args, 'start', 0, 0, PHP_INT_MAX);
        $limit     = $this->int($args, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT);

        $qb = $this->em->getRepository(LeadList::class)->createQueryBuilder('l');
        if (null !== $owner) {
            $qb->andWhere('l.isGlobal = 1 OR l.createdBy = :owner')->setParameter('owner', $owner);
        }
        if ('' !== $search) {
            $qb->andWhere('l.name LIKE :s OR l.alias LIKE :s')->setParameter('s', '%'.addcslashes($search, '%_\\').'%');
        }
        if ($published) {
            $qb->andWhere('l.isPublished = 1');
        }

        $total    = (int) (clone $qb)->select('COUNT(l.id)')->getQuery()->getSingleScalarResult();
        $segments = $qb->orderBy('l.name', 'ASC')->addOrderBy('l.id', 'ASC')->setFirstResult($start)->setMaxResults($limit)->getQuery()->getResult();
        $counts   = $this->counts(array_map(static fn (LeadList $s): int => (int) $s->getId(), $segments));

        return [
            'total'    => $total,
            'count'    => count($segments),
            'segments' => array_map(static fn (LeadList $s): array => SegmentFormat::summary($s, $counts[(int) $s->getId()] ?? 0), $segments),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function get(int $id): array
    {
        $segment = $this->segment($id, $this->scope('lead:lists', 'segments'));

        return ['segment' => SegmentFormat::detail($segment, $this->counts([$id])[$id] ?? 0)];
    }

    /**
     * @param array<string, mixed> $args dateFrom, dateTo (Y-m-d)
     *
     * @return array<string, mixed>
     */
    public function stats(int $id, array $args): array
    {
        $segment = $this->segment($id, $this->scope('lead:lists', 'segments'));
        $to      = $this->date($args, 'dateTo') ?? new \DateTime('today', new \DateTimeZone('UTC'));
        $from    = $this->date($args, 'dateFrom') ?? (clone $to)->modify('-'.self::DEFAULT_DAYS.' days');
        if ($from > $to) {
            throw new SegmentQueryException('"dateFrom" must not be after "dateTo".', Response::HTTP_BAD_REQUEST);
        }
        if ($from->diff($to)->days >= self::MAX_DAYS) {
            throw new SegmentQueryException('The period is at most '.self::MAX_DAYS.' days.', Response::HTTP_BAD_REQUEST);
        }

        $chart = $this->listModel->getSegmentContactsLineChartData('d', $from, (clone $to)->setTime(23, 59, 59), 'Y-m-d', ['leadlist_id' => ['value' => $id, 'list_column_name' => 't.lead_id']]);
        $days  = [];
        foreach ((array) ($chart['labels'] ?? []) as $i => $label) {
            $days[] = [
                'date'    => $label,
                'added'   => (int) ($chart['datasets'][0]['data'][$i] ?? 0),
                'removed' => (int) ($chart['datasets'][1]['data'][$i] ?? 0),
                'total'   => (int) ($chart['datasets'][2]['data'][$i] ?? 0),
            ];
        }

        return [
            'id'           => $id,
            'name'         => (string) $segment->getName(),
            'contactCount' => $this->counts([$id])[$id] ?? 0,
            'lastBuilt'    => $segment->getLastBuiltDate()?->format(\DATE_ATOM),
            'dateFrom'     => $from->format('Y-m-d'),
            'dateTo'       => $to->format('Y-m-d'),
            'days'         => $days,
        ];
    }

    /**
     * Where the segment is used. Campaigns, e-mails and dependent segments are listed only if the user may view them (viewown: own records, plus global segments); canDelete still counts all dependent segments.
     *
     * @return array<string, mixed>
     */
    public function usage(int $id): array
    {
        $segment = $this->segment($id, $this->scope('lead:lists', 'segments'));

        $campaigns  = $this->visible(Campaign::class, array_map('intval', $this->campaignModel->getCampaignIdsWithDependenciesOnSegment($id)), 'campaign:campaigns');
        $emails     = $this->visible(Email::class, array_map('intval', $this->emailModel->getEmailsIdsWithDependenciesOnSegment($id)), 'email:emails');
        $segOwner   = $this->scope('lead:lists', 'segments');
        $segments   = [];
        $dependents = 0;
        foreach ($this->listModel->getSegmentsWithDependenciesOnSegment($id, null) as $dependent) {
            if (!$dependent instanceof LeadList) {
                continue;
            }
            ++$dependents;
            if (null === $segOwner || $dependent->getIsGlobal() || (int) $dependent->getCreatedBy() === $segOwner) {
                $segments[] = ['id' => (int) $dependent->getId(), 'name' => (string) $dependent->getName()];
            }
        }

        return [
            'id'        => (int) $segment->getId(),
            'name'      => (string) $segment->getName(),
            'campaigns' => $campaigns,
            'segments'  => $segments,
            'emails'    => $emails,
            // Mautic's own rule: a segment other segments filter on cannot be deleted.
            'canDelete' => 0 === $dependents,
        ];
    }

    /**
     * @param array<string, mixed> $args start, limit, manual (any|added|removed)
     *
     * @return array<string, mixed>
     */
    public function contacts(int $id, array $args): array
    {
        $this->segment($id, $this->scope('lead:lists', 'segments'));
        $contactOwner = $this->scope('lead:leads', 'contacts');
        $start        = $this->int($args, 'start', 0, 0, PHP_INT_MAX);
        $limit        = $this->int($args, 'limit', self::DEFAULT_LIMIT, 1, self::MAX_LIMIT);
        $manual       = isset($args['manual']) ? $this->string($args, 'manual') : 'any';
        if (!in_array($manual, ['any', 'added', 'removed'], true)) {
            throw new SegmentQueryException('"manual" must be any, added or removed.', Response::HTTP_BAD_REQUEST);
        }

        $conn = $this->em->getConnection();
        $qb   = $conn->createQueryBuilder()
            ->select('c.id', 'c.email', 'c.firstname', 'c.lastname')
            ->from($this->em->getClassMetadata(Lead::class)->getTableName(), 'c')
            ->innerJoin('c', $this->em->getClassMetadata(ListLead::class)->getTableName(), 'il', 'il.lead_id = c.id')
            ->where('il.leadlist_id = :id')->setParameter('id', $id);
        match ($manual) {
            'added'   => $qb->andWhere('il.manually_added = 1 AND il.manually_removed = 0'),
            'removed' => $qb->andWhere('il.manually_removed = 1'),
            default   => $qb->andWhere('il.manually_removed = 0'),
        };
        if (null !== $contactOwner) {
            $qb->andWhere('COALESCE(c.owner_id, c.created_by) = :owner')->setParameter('owner', $contactOwner);
        }

        $total = (int) (clone $qb)->select('COUNT(c.id)')->executeQuery()->fetchOne();
        $rows  = $qb->orderBy('c.id', 'ASC')->setFirstResult($start)->setMaxResults($limit)->executeQuery()->fetchAllAssociative();

        return [
            'segmentId' => $id,
            'total'     => $total,
            'count'     => count($rows),
            'contacts'  => array_map(SegmentFormat::contact(...), $rows),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function contactSegments(int $contactId): array
    {
        $owner   = $this->scope('lead:leads', 'contacts');
        $contact = $this->leadModel->getEntity($contactId);
        if (!$contact instanceof Lead || (null !== $owner && (int) ($contact->getOwner()?->getId() ?? $contact->getCreatedBy()) !== $owner)) {
            throw new SegmentQueryException("Contact {$contactId} was not found.", Response::HTTP_NOT_FOUND);
        }

        $rows = $this->em->getRepository(LeadList::class)->getLeadLists($contactId, true, true);
        $out  = [];
        foreach ($rows as $row) {
            $out[] = ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'alias' => (string) $row['alias']];
        }

        return ['contactId' => $contactId, 'count' => count($out), 'segments' => $out];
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

    private function segment(int $id, ?int $owner): LeadList
    {
        $segment = $this->listModel->getEntity($id);
        if (!$segment instanceof LeadList || (null !== $owner && !$segment->getIsGlobal() && (int) $segment->getCreatedBy() !== $owner)) {
            throw new SegmentQueryException("Segment {$id} was not found.", Response::HTTP_NOT_FOUND);
        }

        return $segment;
    }

    /**
     * @param int[] $ids
     *
     * @return array<int, int>
     */
    private function counts(array $ids): array
    {
        return [] === $ids ? [] : array_map('intval', $this->listModel->getSegmentContactCountFromCache($ids));
    }

    /**
     * Records of $class the user may view: none without view permission, only own (createdBy) with viewown.
     *
     * @param class-string $class
     * @param int[]        $ids
     *
     * @return array<int, array<string, mixed>>
     */
    private function visible(string $class, array $ids, string $area): array
    {
        if ([] === $ids) {
            return [];
        }
        $all = $this->security->isGranted($area.':viewother');
        if (!$all && !$this->security->isGranted($area.':viewown')) {
            return [];
        }
        $userId = (int) $this->userHelper->getUser()?->getId();
        $out    = [];
        foreach ($this->em->getRepository($class)->findBy(['id' => $ids]) as $entity) {
            if ($all || (int) $entity->getCreatedBy() === $userId) {
                $out[] = ['id' => (int) $entity->getId(), 'name' => (string) $entity->getName()];
            }
        }
        usort($out, static fn (array $a, array $b): int => $a['id'] <=> $b['id']);

        return $out;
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
        // createFromFormat rolls 2025-02-31 over to 2025-03-03; getLastErrors() reports that as a warning.
        $errors = \DateTime::getLastErrors();
        if (false === $date || (false !== $errors && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            throw new SegmentQueryException("\"{$key}\" must be a date as YYYY-MM-DD.", Response::HTTP_BAD_REQUEST);
        }

        return $date;
    }
}
