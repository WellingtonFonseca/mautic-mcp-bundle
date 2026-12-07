<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Controller\Api;

use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Field\AbstractFieldWriteTool;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldReader;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldWriter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\RestConfirmationRunner;

/**
 * Read-only custom field routes the fields_usage and fields_get_definition tools wrap (FieldReader checks lead:fields:view first).
 *
 *   GET /api/mcp/fields/{object}/{alias}/usage   200 {object, alias, usedInSegment, segmentCount, segments[{id,name}], segmentsHidden}
 *   GET /api/mcp/fields/{object}/definition      200 {object, definitionVersion, count, fields[]}; ?aliases=a,b exports only those
 *   POST /api/mcp/fields/{object}/definition/apply {definition{fields[]}, dryRun=true}   add-only: creates the missing fields, never changes one
 *   POST /api/mcp/fields/{object}/create          {alias,label,type,...,dryRun=true}   add-only: creates one field
 *   The two POST routes need lead:fields:full; a dryRun answer carries a "confirmation" block (POST /api/confirmations/{key}).
 *   400 bad input, 403 no permission, 404 unknown alias
 */
class FieldsApiController extends AbstractController
{
    public function __construct(private FieldReader $reader, private FieldWriter $writer, private ConfirmationService $confirmations)
    {
    }

    public function usageAction(string $object, string $alias): JsonResponse
    {
        return $this->answer(fn (): array => $this->reader->usage(['object' => $object, 'alias' => $alias]));
    }

    public function definitionAction(Request $request, string $object): JsonResponse
    {
        $args    = ['object' => $object];
        $aliases = (string) $request->query->get('aliases', '');
        if ('' !== trim($aliases)) {
            $args['aliases'] = array_map('trim', explode(',', $aliases));
        }

        return $this->answer(fn (): array => $this->reader->definition($args));
    }

    public function applyAction(Request $request, string $object): JsonResponse
    {
        $body = $this->body($request);

        return $this->write($request, 'fields_apply_definition', ['object' => $object, 'definition' => $body['definition'] ?? null, 'dryRun' => $body['dryRun'] ?? true]);
    }

    public function createAction(Request $request, string $object): JsonResponse
    {
        $body = $this->body($request);
        $dry  = $body['dryRun'] ?? true;
        unset($body['dryRun']);
        $unknown = array_diff(array_keys($body), array_keys(AbstractFieldWriteTool::FIELD_PROPERTIES));
        if ([] !== $unknown) {
            return new JsonResponse(['errors' => [['code' => 400, 'message' => 'Unknown argument: '.implode(', ', $unknown).'.']]], 400);
        }

        return $this->write($request, 'fields_create', ['object' => $object] + $body + ['dryRun' => $dry]);
    }

    /**
     * @param array<string, mixed> $args tool arguments (object, ...), dryRun included
     */
    private function write(Request $request, string $tool, array $args): JsonResponse
    {
        $dryRun = $args['dryRun'] ?? true;
        if (!is_bool($dryRun)) {
            return new JsonResponse(['errors' => [['code' => 400, 'message' => '"dryRun" must be a boolean.']]], 400);
        }
        unset($args['dryRun']);
        $definition = 'fields_create' === $tool ? ['object' => $args['object'], 'definition' => ['fields' => [array_diff_key($args, ['object' => 1])]]] : $args;

        return $this->answer(fn (): array => $this->confirmations->withKey($this->writer->apply($definition, $dryRun), $tool, $args, $dryRun));
    }

    /**
     * @return array<string, mixed>
     */
    private function body(Request $request): array
    {
        $body = json_decode($request->getContent(), true);

        return is_array($body) ? $body : [];
    }

    /**
     * @param callable(): array<string, mixed> $run
     */
    private function answer(callable $run): JsonResponse
    {
        try {
            return new JsonResponse($run());
        } catch (FieldQueryException $e) {
            return new JsonResponse(['errors' => [['code' => $e->getStatus(), 'message' => $e->getMessage()]]], $e->getStatus());
        }
    }
}
