<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Controller\Api;

use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Field\AbstractFieldWriteTool;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldEditor;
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
 *   PATCH /api/mcp/fields/{object}/{alias}        {changes{label,group,defaultValue,required,visible,listable,publiclyUpdatable,unique,published,charLengthLimit,options}, dryRun=true}   edits one field
 *   DELETE /api/mcp/fields/{object}/{alias}       {confirmAlias, dryRun=true}   deletes one field and its column; 422 when blockedBy (segment use, fixed, unique, pending column)
 *   POST /api/mcp/fields/{object}/reorder         {aliases[] ordered, dryRun=true}   reorders the listed fields
 *   The write routes need lead:fields:full; 422 an edit that is refused; a dryRun answer carries a "confirmation" block (POST /api/confirmations/{key}).
 *   400 bad input, 403 no permission, 404 unknown alias
 */
class FieldsApiController extends AbstractController
{
    public function __construct(private FieldReader $reader, private FieldWriter $writer, private FieldEditor $editor, private ConfirmationService $confirmations)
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

        return $this->write($request, 'fields_apply_definition', ['object' => $object, 'definition' => $body['definition'] ?? null] + (isset($body['descriptions']) ? ['descriptions' => $body['descriptions']] : []) + ['dryRun' => $body['dryRun'] ?? true]);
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

        if ('' === trim(is_string($body['description'] ?? null) ? $body['description'] : '')) {
            return new JsonResponse(['errors' => [['code' => 422, 'message' => '"description" is required (what the field and its values mean, up to 1000 characters). Nothing was written.']]], 422);
        }

        return $this->write($request, 'fields_create', ['object' => $object] + $body + ['dryRun' => $dry]);
    }

    public function editAction(Request $request, string $object, string $alias): JsonResponse
    {
        $body = $this->body($request);
        $bad  = $this->unknownKeys($body, ['changes', 'dryRun']);

        return $bad ?? $this->editWrite('fields_edit', ['object' => $object, 'alias' => $alias, 'changes' => $body['changes'] ?? null], $body['dryRun'] ?? true, fn (array $a, bool $d): array => $this->editor->edit($a, $d));
    }

    public function descriptionAction(Request $request, string $object, string $alias): JsonResponse
    {
        $body = $this->body($request);
        $bad  = $this->unknownKeys($body, ['description', 'dryRun']);

        return $bad ?? $this->editWrite('fields_set_description', ['object' => $object, 'alias' => $alias, 'description' => $body['description'] ?? null], $body['dryRun'] ?? true, fn (array $a, bool $d): array => $this->editor->setDescription($a, $d));
    }

    public function customObjectDescriptionAction(Request $request, string $customObject, string $alias): JsonResponse
    {
        $body = $this->body($request);
        $bad  = $this->unknownKeys($body, ['description', 'dryRun']);

        return $bad ?? $this->editWrite('fields_set_description', ['object' => 'custom_object', 'customObject' => $customObject, 'alias' => $alias, 'description' => $body['description'] ?? null], $body['dryRun'] ?? true, fn (array $a, bool $d): array => $this->editor->setDescription($a, $d));
    }

    public function deleteAction(Request $request, string $object, string $alias): JsonResponse
    {
        $body = $this->body($request);
        $bad  = $this->unknownKeys($body, ['confirmAlias', 'dryRun']);
        $dry  = $body['dryRun'] ?? $request->query->get('dryRun', true);
        if (is_string($dry)) {
            $dry = !in_array(strtolower($dry), ['false', '0'], true);
        }
        // The stored confirmation carries the alias as confirmAlias: the reviewed dry run is the confirmation.
        $args = ['object' => $object, 'alias' => $alias, 'confirmAlias' => $alias];
        if (false === $dry && ($body['confirmAlias'] ?? $request->query->get('confirmAlias')) !== $alias) {
            return new JsonResponse(['errors' => [['code' => 422, 'message' => '"confirmAlias" must equal "'.$alias.'" to delete the field.']]], 422);
        }

        return $bad ?? $this->editWrite('fields_delete', $args, $dry, fn (array $a, bool $d): array => $this->editor->delete($a, $d));
    }

    public function reorderAction(Request $request, string $object): JsonResponse
    {
        $body = $this->body($request);
        $bad  = $this->unknownKeys($body, ['aliases', 'dryRun']);

        return $bad ?? $this->editWrite('fields_reorder', ['object' => $object, 'aliases' => $body['aliases'] ?? null], $body['dryRun'] ?? true, fn (array $a, bool $d): array => $this->editor->reorder($a, $d));
    }

    /**
     * @param array<string, mixed> $body
     * @param string[]             $allowed
     */
    private function unknownKeys(array $body, array $allowed): ?JsonResponse
    {
        $unknown = array_diff(array_keys($body), $allowed);

        return [] === $unknown ? null : new JsonResponse(['errors' => [['code' => 400, 'message' => 'Unknown argument: '.implode(', ', $unknown).'.']]], 400);
    }

    /**
     * @param array<string, mixed>                          $args stored with the confirmation key (no dryRun)
     * @param callable(array<string, mixed>, bool): array<string, mixed> $run
     */
    private function editWrite(string $tool, array $args, mixed $dryRun, callable $run): JsonResponse
    {
        if (!is_bool($dryRun)) {
            return new JsonResponse(['errors' => [['code' => 400, 'message' => '"dryRun" must be a boolean.']]], 400);
        }

        return $this->answer(fn (): array => $this->confirmations->withKey($run($args, $dryRun), $tool, $args, $dryRun));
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
