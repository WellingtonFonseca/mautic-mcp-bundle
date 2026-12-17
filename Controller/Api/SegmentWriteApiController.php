<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Controller\Api;

use MauticPlugin\MauticMcpBundle\Exception\SegmentQueryException;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use MauticPlugin\MauticMcpBundle\Service\Segment\SegmentWriter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * The segment write routes the segments_create and segments_edit tools wrap. Core's /api/segments new/edit only check lead:lists:viewown, so these
 * routes (under /mcp/, which core's /segments/{id} never takes) check the permission themselves, in SegmentWriter.
 *
 *   POST  /api/mcp/segments       {name, alias?, description?, isPublished?=true, publicName?, category?, prefix?, filters?[], rebuild?=true, dryRun?=true}
 *   PATCH /api/mcp/segments/{id}  {changes{name, description, isPublished, publicName, category, prefix, filters[] (full replace)}, rebuild?=true, confirmEmpty?=false, dryRun?=true}
 *
 * A dryRun answer (the default) saves nothing and carries a "confirmation" block (POST /api/confirmations/{key}). "isGlobal" and
 * "isPreferenceCenter" are not accepted; the alias of an existing segment cannot change.
 *
 *   400 bad input   403 no permission   404 no such segment   409 alias already used   422 empty filters without confirmEmpty
 */
class SegmentWriteApiController extends AbstractController
{
    public function __construct(private SegmentWriter $writer, private ConfirmationService $confirmations)
    {
    }

    public function createAction(Request $request): JsonResponse
    {
        $body = $this->body($request);
        $dry  = $body['dryRun'] ?? true;
        $reb  = $body['rebuild'] ?? true;
        if (!is_bool($dry) || !is_bool($reb)) {
            return $this->error(400, '"dryRun" and "rebuild" must be booleans.');
        }
        unset($body['dryRun'], $body['rebuild']);

        $args = $body + ['rebuild' => $reb];

        return $this->answer(fn (): array => $this->confirmations->withKey($this->writer->create($body, $dry, $reb), 'segments_create', $args, $dry));
    }

    public function editAction(Request $request, int $id): JsonResponse
    {
        $body    = $this->body($request);
        $unknown = array_diff(array_keys($body), ['changes', 'rebuild', 'confirmEmpty', 'dryRun']);
        if ([] !== $unknown) {
            return $this->error(400, 'Unknown argument: '.implode(', ', $unknown).'.');
        }
        $dry   = $body['dryRun'] ?? true;
        $reb   = $body['rebuild'] ?? true;
        $empty = $body['confirmEmpty'] ?? false;
        if (!is_bool($dry) || !is_bool($reb) || !is_bool($empty)) {
            return $this->error(400, '"dryRun", "rebuild" and "confirmEmpty" must be booleans.');
        }
        $changes = $body['changes'] ?? null;
        if (!is_array($changes) || [] === $changes) {
            return $this->error(400, '"changes" must be an object with at least one field to change.');
        }

        $args = ['id' => $id, 'changes' => $changes, 'rebuild' => $reb, 'confirmEmpty' => $empty];

        return $this->answer(fn (): array => $this->confirmations->withKey($this->writer->edit($id, $changes, $dry, $reb, $empty), 'segments_edit', $args, $dry));
    }

    /**
     * @return array<string, mixed>
     */
    private function body(Request $request): array
    {
        $body = json_decode($request->getContent(), true);

        return is_array($body) ? $body : [];
    }

    private function error(int $code, string $message): JsonResponse
    {
        return new JsonResponse(['errors' => [['code' => $code, 'message' => $message]]], $code);
    }

    /**
     * @param callable(): array<string, mixed> $run
     */
    private function answer(callable $run): JsonResponse
    {
        try {
            return new JsonResponse($run());
        } catch (SegmentQueryException $e) {
            return $this->error($e->getStatus(), $e->getMessage());
        }
    }
}
