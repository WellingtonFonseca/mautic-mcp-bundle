<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Segment;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\LeadBundle\Entity\LeadList;
use Mautic\LeadBundle\Model\ListModel;
use MauticPlugin\MauticMcpBundle\DTO\SegmentRebuildResult;
use MauticPlugin\MauticMcpBundle\Exception\SegmentQueryException;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Creates and edits segments behind both doors (POST /api/mcp/segments, PATCH /api/mcp/segments/{id} and the segment write tools). Core's own
 * /api/segments new/edit routes are not used: they only check lead:lists:viewown. Here the permission is checked first
 * (lead:lists:create; editown/editother by the creator), then the input goes through core's ListType form (through ListModel::createForm), so
 * the Patches prefix/alias rules and the filter validation are the ones of the Mautic screen.
 *
 * Rules: isGlobal is always true and isPreferenceCenter always false for a segment made here (neither is accepted as input, on edit they stay as
 * they are); alias can be given on create and never changes on edit; filters are replaced as a whole; a "leadlist" filter may only name segments
 * the caller can see (global, own, or lead:lists:viewother). dryRun (default at the doors) submits and validates, then saves nothing. Errors are
 * SegmentQueryException (400, 403, 404, 409).
 */
class SegmentWriter
{
    private const NAME_MAX = 191;
    private const ALIAS_RE = '/^[a-z0-9][a-z0-9_-]{0,190}$/';

    private const CREATE_KEYS = ['name', 'alias', 'description', 'isPublished', 'publicName', 'category', 'prefix', 'filters'];
    private const EDIT_KEYS   = ['name', 'alias', 'description', 'isPublished', 'publicName', 'category', 'prefix', 'filters'];
    private const REFUSED     = [
        'isGlobal'           => 'Segments made through this door are always public: "isGlobal" is not accepted. Change it in the Mautic screen.',
        'isPreferenceCenter' => 'Segments made through this door are never preference-center segments: "isPreferenceCenter" is not accepted. Change it in the Mautic screen.',
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private ListModel $listModel,
        private CorePermissions $security,
        private UserHelper $userHelper,
        private FormFactoryInterface $formFactory,
        private SegmentRebuilder $rebuilder,
    ) {
    }

    /**
     * @param array<string, mixed> $in      name (required), alias, description, isPublished (default true), publicName, category (id), prefix, filters
     * @param bool                 $rebuild rebuild a published segment with filters after the save (not in dryRun)
     *
     * @return array<string, mixed>
     */
    public function create(array $in, bool $dryRun, bool $rebuild = true): array
    {
        if (!$this->security->isGranted('lead:lists:create')) {
            throw new SegmentQueryException('You do not have permission to create segments (lead:lists:create).', Response::HTTP_FORBIDDEN);
        }
        $this->checkKeys($in, self::CREATE_KEYS);

        $name = $in['name'] ?? null;
        if (!is_string($name) || '' === trim($name) || mb_strlen($name) > self::NAME_MAX) {
            throw new SegmentQueryException('"name" is required: a text of 1 to '.self::NAME_MAX.' characters.', Response::HTTP_BAD_REQUEST);
        }
        if (isset($in['alias'])) {
            $this->checkAlias($in['alias']);
            if (null !== $this->em->getRepository(LeadList::class)->findOneBy(['alias' => $in['alias']])) {
                throw new SegmentQueryException("The alias \"{$in['alias']}\" is already used by another segment.", Response::HTTP_CONFLICT);
            }
        }
        if (array_key_exists('filters', $in)) {
            $this->checkFilters($in['filters']);
        }

        $segment = new LeadList();
        $segment->setIsGlobal(true);
        $segment->setIsPreferenceCenter(false);
        $warnings = $this->submit($segment, $in + ['isPublished' => true], true);

        $report = [
            'dryRun'         => $dryRun,
            'action'         => 'create',
            'after'          => $this->shape($segment),
            'changes'        => [],
            'filtersChanged' => [] !== $segment->getFilters(),
            'warnings'       => $warnings,
        ];
        if ($dryRun) {
            return $report;
        }

        $this->listModel->saveEntity($segment);
        $report['id']       = (int) $segment->getId();
        $report['after']    = $this->shape($segment);
        $report['rebuild']  = $this->rebuild($segment, $rebuild, $report['filtersChanged']);

        return $report;
    }

    /**
     * @param array<string, mixed> $changes only the given keys change; "filters" is the full new list
     *
     * @return array<string, mixed>
     */
    public function edit(int $id, array $changes, bool $dryRun, bool $rebuild = true, bool $confirmEmpty = false): array
    {
        $segment = $this->listModel->getEntity($id);
        if (!$segment instanceof LeadList) {
            throw new SegmentQueryException("Segment {$id} was not found.", Response::HTTP_NOT_FOUND);
        }
        if (!$this->rebuilder->hasEditAccess($segment)) {
            throw new SegmentQueryException('You do not have permission to edit this segment (lead:lists:editown / editother).', Response::HTTP_FORBIDDEN);
        }
        if ([] === $changes) {
            throw new SegmentQueryException('"changes" must name at least one field to change.', Response::HTTP_BAD_REQUEST);
        }
        $this->checkKeys($changes, self::EDIT_KEYS);

        if (isset($changes['alias']) && $changes['alias'] !== $segment->getAlias()) {
            throw new SegmentQueryException('The alias of a segment cannot be changed here (change it in the Mautic screen).', Response::HTTP_BAD_REQUEST);
        }
        unset($changes['alias']);
        if (isset($changes['name']) && (!is_string($changes['name']) || '' === trim($changes['name']) || mb_strlen($changes['name']) > self::NAME_MAX)) {
            throw new SegmentQueryException('"name" must be a text of 1 to '.self::NAME_MAX.' characters.', Response::HTTP_BAD_REQUEST);
        }
        if (array_key_exists('filters', $changes)) {
            $this->checkFilters($changes['filters']);
            if ([] === $changes['filters'] && !$confirmEmpty) {
                throw new SegmentQueryException('"filters": [] would leave the segment with no filters (it matches nobody). Send "confirmEmpty": true to do it.', Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        $before       = $this->shape($segment);
        $wasPublished = $segment->isPublished();
        $saved        = false;
        try {
            $warnings = $this->submit($segment, $changes, false);
            $after    = $this->shape($segment);

            $diff = [];
            foreach ($after as $key => $to) {
                if ($to !== $before[$key]) {
                    $diff[$key] = ['from' => $before[$key], 'to' => $to];
                }
            }
            $filtersChanged = isset($diff['filters']);
            if ($wasPublished && !$segment->isPublished()) {
                $warnings[] = 'Unpublishing a segment does not remove its members.';
            }

            $report = [
                'dryRun'         => $dryRun,
                'action'         => 'edit',
                'id'             => $id,
                'before'         => $before,
                'after'          => $after,
                'changes'        => $diff,
                'filtersChanged' => $filtersChanged,
                'warnings'       => $warnings,
            ];
            if ($dryRun) {
                return $report;
            }

            if ([] !== $diff) {
                $this->listModel->saveEntity($segment);
                $saved = true;
            }
            $report['rebuild'] = $this->rebuild($segment, $rebuild, $filtersChanged || (!$wasPublished && $segment->isPublished()));

            return $report;
        } finally {
            // Dry run or a failed submit leaves the managed entity dirty: forget it so nothing flushes it later in the request.
            if (!$saved) {
                $this->em->detach($segment);
            }
        }
    }

    /**
     * Submits only the given keys through the ListType form; isGlobal and isPreferenceCenter are never sent.
     *
     * @param array<string, mixed> $data
     *
     * @return string[] warnings
     */
    private function submit(LeadList $segment, array $data, bool $isNew): array
    {
        $form = $this->listModel->createForm($segment, $this->formFactory, null, ['csrf_protection' => false, 'allow_extra_fields' => true]);

        $warnings = [];
        if (array_key_exists('prefix', $data) && !$form->has('prefix')) {
            throw new SegmentQueryException('"prefix" is not accepted: the Patches plugin (segment prefixes) is not installed.', Response::HTTP_BAD_REQUEST);
        }
        if ($form->has('prefix') && isset($data['publicName'])) {
            unset($data['publicName']);
            $warnings[] = '"publicName" was ignored: with segment prefixes it is always "prefix - name".';
        }
        if ($form->has('prefix') && $isNew && !isset($data['prefix'])) {
            throw new SegmentQueryException('"prefix" is required (see segments_prefixes_get for the registered ones).', Response::HTTP_BAD_REQUEST);
        }

        // 1/0, not true/false: the form turns a scalar into a string, and false would read as "no answer".
        if (array_key_exists('isPublished', $data)) {
            $data['isPublished'] = $data['isPublished'] ? 1 : 0;
        }
        if (array_key_exists('filters', $data)) {
            $data['filters'] = array_values($data['filters']);
        }

        $form->submit($data, false);
        if (!$form->isValid()) {
            throw new SegmentQueryException($this->errors($form), Response::HTTP_BAD_REQUEST);
        }

        return $warnings;
    }

    private function errors(FormInterface $form): string
    {
        $out = [];
        foreach ($form->getErrors(true) as $error) {
            $origin = $error->getOrigin();
            $out[]  = ($origin && $origin !== $form ? $origin->getName().': ' : '').$error->getMessage();
        }

        return [] === $out ? 'The segment is not valid.' : implode(' | ', array_unique($out));
    }

    /**
     * @param array<string, mixed> $in
     * @param string[]             $allowed
     */
    private function checkKeys(array $in, array $allowed): void
    {
        foreach (self::REFUSED as $key => $message) {
            if (array_key_exists($key, $in)) {
                throw new SegmentQueryException($message, Response::HTTP_BAD_REQUEST);
            }
        }
        $unknown = array_diff(array_keys($in), $allowed);
        if ([] !== $unknown) {
            throw new SegmentQueryException('Unknown argument: '.implode(', ', $unknown).'.', Response::HTTP_BAD_REQUEST);
        }
        if (array_key_exists('isPublished', $in) && !is_bool($in['isPublished'])) {
            throw new SegmentQueryException('"isPublished" must be a boolean (null is not accepted).', Response::HTTP_BAD_REQUEST);
        }
        foreach (['name', 'description', 'publicName', 'prefix'] as $text) {
            if (array_key_exists($text, $in) && !is_string($in[$text])) {
                throw new SegmentQueryException("\"{$text}\" must be a text.", Response::HTTP_BAD_REQUEST);
            }
        }
    }

    private function checkAlias(mixed $alias): void
    {
        if (!is_string($alias) || 1 !== preg_match(self::ALIAS_RE, $alias)) {
            throw new SegmentQueryException('"alias" must use only a-z, 0-9, "_" and "-" (up to '.self::NAME_MAX.' characters).', Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Every filter names an existing field; a "leadlist" filter only names segments the caller can see (the SegmentReader rule). Other filter
     * values (email, campaign, asset, company ids) are validated by core's form only.
     */
    private function checkFilters(mixed $filters): void
    {
        if (!is_array($filters)) {
            throw new SegmentQueryException('"filters" must be a list of filters.', Response::HTTP_BAD_REQUEST);
        }
        $choices = $this->listModel->getChoiceFields();
        foreach (array_values($filters) as $i => $filter) {
            if (!is_array($filter) || !isset($filter['field']) || !is_string($filter['field'])) {
                throw new SegmentQueryException("Filter {$i}: \"field\" is required.", Response::HTTP_BAD_REQUEST);
            }
            $object = is_string($filter['object'] ?? null) ? $filter['object'] : 'lead';
            if (!isset($choices[$object][$filter['field']])) {
                throw new SegmentQueryException("Filter {$i}: the field \"{$filter['field']}\" does not exist for the object \"{$object}\".", Response::HTTP_BAD_REQUEST);
            }
            if ('leadlist' === $filter['field']) {
                $this->checkSegmentIds($i, $filter['properties']['filter'] ?? $filter['filter'] ?? []);
            }
        }
    }

    private function checkSegmentIds(int $index, mixed $value): void
    {
        $ids = is_array($value) ? $value : [$value];
        foreach ($ids as $raw) {
            if (!is_int($raw) && !(is_string($raw) && ctype_digit($raw))) {
                throw new SegmentQueryException("Filter {$index}: a segment filter takes segment ids.", Response::HTTP_BAD_REQUEST);
            }
            $id      = (int) $raw;
            $segment = $this->listModel->getEntity($id);
            if (!$segment instanceof LeadList || !$this->canSee($segment)) {
                throw new SegmentQueryException("Filter {$index}: you cannot use the segment {$id} (it does not exist or is not visible to you).", Response::HTTP_FORBIDDEN);
            }
        }
    }

    private function canSee(LeadList $segment): bool
    {
        if ($this->security->isGranted('lead:lists:viewother')) {
            return true;
        }

        return $this->security->isGranted('lead:lists:viewown')
            && ($segment->getIsGlobal() || (int) $segment->getCreatedBy() === (int) $this->userHelper->getUser()?->getId());
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(LeadList $segment): array
    {
        return [
            'name'        => (string) $segment->getName(),
            'alias'       => (string) $segment->getAlias(),
            'publicName'  => $segment->getPublicName(),
            'description' => $segment->getDescription(),
            'published'   => (bool) $segment->isPublished(),
            'category'    => $segment->getCategory()?->getId(),
            'filters'     => SegmentFormat::filters((array) $segment->getFilters()),
        ];
    }

    private function rebuild(LeadList $segment, bool $wanted, bool $needed): string
    {
        if (!$wanted) {
            return 'skipped';
        }
        if (!$needed) {
            return 'not_needed';
        }

        $result = $this->rebuilder->request((int) $segment->getId());

        return match ($result->status) {
            SegmentRebuildResult::DISPATCHED    => 'dispatched',
            SegmentRebuildResult::NOT_PUBLISHED => 'not_published',
            default                             => 'failed',
        };
    }
}
