<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\EventListener;

use Doctrine\DBAL\Connection;
use Mautic\CoreBundle\CoreEvents;
use Mautic\CoreBundle\Event\CustomContentEvent;
use MauticPlugin\CustomObjectsBundle\Event\CustomObjectEvent;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use MauticPlugin\MauticMcpBundle\Service\Glossary\CustomObjectDescriptionWriter;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionPending;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryState;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Keeps the field descriptions in step with the Custom Objects plugin, when it is installed (its events never fire otherwise; the event
 * names are plain strings so this class loads without the plugin): a deleted custom object loses its descriptions, a removed field loses
 * its description, a renamed alias moves them. It also writes the "Descrição" of each field of a saved object, from the field screen
 * (see CustomFieldDescriptionFormExtension) or from the REST API (key "description" on each field of POST /api/customobjects and of
 * PUT .../definition, and in the body of PATCH .../fields/{fieldAlias}).
 *
 * Spike S2 (screen): a type extension on the plugin's CustomFieldType adds the textarea to the modal and a hidden input to the panel; the
 * plugin's JS copies panel inputs to the modal by id suffix, so no hook in the plugin is needed (Plan A). The save of an object has no
 * request hook for the REST side either: the plugin's editor refuses unknown keys and the importer ignores them, so this class validates
 * and strips the key on kernel.request (a missing description on a new field is a 422) and writes it on the post-save or, for PATCH, on
 * the successful response of a real (not dry-run) call.
 */
class CustomObjectDescriptionSubscriber implements EventSubscriberInterface
{
    // MauticPlugin\CustomObjectsBundle\CustomObjectEvents::ON_CUSTOM_OBJECT_PRE_SAVE / _POST_SAVE / _POST_DELETE
    private const PRE_SAVE    = 'custom.object.on_pre_save';
    private const POST_SAVE   = 'custom.object.on_post_save';
    private const POST_DELETE = 'custom.object.on_post_delete';

    /** @var array<int, string> custom object id => alias before the save */
    private array $previousAlias = [];

    private const ROUTE = '#^/api/customobjects(?:/([^/]+)(?:/(definition)|/fields/([^/]+))?)?/?$#';

    public function __construct(
        private FieldDescriptionStore $store,
        private GlossaryState $state,
        private FieldDescriptionPending $pending,
        private RequestStack $requests,
        private Connection $db,
        private ?string $tablePrefix = null,
        private ?CustomObjectDescriptionWriter $writer = null,
        private ?ConfirmationService $confirmations = null
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            self::PRE_SAVE    => ['onPreSave', 0],
            self::POST_SAVE   => ['onPostSave', 0],
            self::POST_DELETE => ['onPostDelete', 0],
            KernelEvents::REQUEST  => ['onRequest', 0],
            KernelEvents::RESPONSE => ['onResponse', 0],
            CoreEvents::VIEW_INJECT_CUSTOM_CONTENT => 'injectViewCustomContent',
        ];
    }

    public function onPreSave(CustomObjectEvent $event): void
    {
        $object = $event->getCustomObject();
        if (null === $object->getId()) {
            return;
        }
        $alias = $this->db->fetchOne(sprintf('SELECT alias FROM %scustom_object WHERE id = :id', $this->tablePrefix ?? ''), ['id' => $object->getId()]);
        if (false !== $alias && null !== $alias) {
            $this->previousAlias[(int) $object->getId()] = (string) $alias;
        }
    }

    public function onPostSave(CustomObjectEvent $event): void
    {
        $object = $event->getCustomObject();
        $alias  = (string) $object->getAlias();
        $id     = (int) $object->getId();

        if (isset($this->previousAlias[$id])) {
            $this->store->renameCustomObject($this->previousAlias[$id], $alias);
            unset($this->previousAlias[$id]);
        }

        $fromBody = $this->bodyDescriptions();
        foreach ($object->getCustomFields() as $field) {
            $fieldAlias = (string) $field->getAlias();
            $text       = $this->pending->take($field) ?? ($fromBody[$fieldAlias] ?? null);
            if (null !== $text) {
                $this->store->stage('custom_object', $alias, $fieldAlias, $text);
            }
            $this->store->persistStaged('custom_object', $alias, $fieldAlias);
        }

        // An empty list is a partial save, not "every field removed": leave the rows (the build ignores rows without a live field).
        $keep = [];
        foreach ($object->getCustomFields() as $field) {
            $keep[] = (string) $field->getAlias();
        }
        if ([] !== $keep) {
            $this->store->deleteCustomObjectFieldsExcept($alias, $keep);
        }
        $this->state->markStale();
    }

    public function onPostDelete(CustomObjectEvent $event): void
    {
        $this->store->deleteByCustomObject((string) $event->getCustomObject()->getAlias());
    }

    /**
     * POST /api/customobjects, PUT .../definition: every new field needs a description (422), an existing one may carry one. PATCH
     * .../fields/{alias}: "description" is optional (a missing key keeps the stored text, an empty one clears it); the key is taken out of
     * the body, because the plugin's editor refuses it, and saved on the response.
     */
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !in_array($request->getMethod(), ['POST', 'PUT', 'PATCH'], true) || 1 !== preg_match(self::ROUTE, $request->getPathInfo(), $m)) {
            return;
        }
        $body = json_decode($request->getContent(), true);
        if (!is_array($body)) {
            return;
        }
        $errors = [];
        if ('PATCH' === $request->getMethod() && isset($m[3])) {
            if (!array_key_exists('description', $body)) {
                return;
            }
            $text = $body['description'];
            unset($body['description']);
            if (null !== $text && !is_string($text)) {
                $errors['description'] = 'description must be a text';
            } elseif (mb_strlen(trim((string) $text)) > FieldDescriptionStore::MAX_LENGTH) {
                $errors['description'] = 'description too long (max '.FieldDescriptionStore::MAX_LENGTH.')';
            } else {
                $request->attributes->set('_mcp_description', [(string) $m[1], urldecode($m[3]), trim((string) $text)]);
                if ([] === array_diff(array_keys($body), ['dryRun', 'confirmDataLoss'])) {
                    // only the description changes: the editor wants at least one editable key, so resend the label as it is
                    $label = $this->db->fetchOne(sprintf('SELECT label FROM %scustom_field WHERE alias = :a', $this->tablePrefix ?? ''), ['a' => urldecode($m[3])]);
                    if (false !== $label) {
                        $body['label'] = (string) $label;
                    }
                }
                $this->replaceBody($request, $body);
            }
        } elseif (('POST' === $request->getMethod() && !isset($m[1])) || ('PUT' === $request->getMethod() && isset($m[2]))) {
            $existing = isset($m[1]) && 'PUT' === $request->getMethod() ? $this->existingFieldAliases(urldecode($m[1])) : [];
            foreach (is_array($body['customFields'] ?? null) ? $body['customFields'] : [] as $index => $field) {
                if (!is_array($field)) {
                    continue;
                }
                $name = is_string($field['alias'] ?? null) && '' !== $field['alias'] ? $field['alias'] : (string) $index;
                $text = $field['description'] ?? null;
                if (null !== $text && !is_string($text)) {
                    $errors['customFields.'.$name.'.description'] = 'description must be a text';
                } elseif (mb_strlen(trim((string) $text)) > FieldDescriptionStore::MAX_LENGTH) {
                    $errors['customFields.'.$name.'.description'] = 'description too long (max '.FieldDescriptionStore::MAX_LENGTH.')';
                } elseif ('' === trim((string) $text) && !in_array($field['alias'] ?? null, $existing, true)) {
                    $errors['customFields.'.$name.'.description'] = 'description required';
                }
            }
            if ([] === $errors && 'PUT' === $request->getMethod() && isset($m[1]) && null !== $this->writer) {
                // the importer saves nothing for a field that exists (no post-save): the texts are written on the successful response
                $request->attributes->set('_mcp_definition_descriptions', [urldecode($m[1]), $this->writer->fromDefinition($body)]);
            }
        }
        if ([] !== $errors) {
            $event->setResponse(new JsonResponse(['errors' => [['code' => 422, 'message' => implode('; ', $errors), 'details' => array_map(static fn (string $e): array => [$e], $errors)]]], 422));
        }
    }

    /**
     * PATCH .../fields/{alias} with a description: add it to the report's "changes" and, on a real (not dry-run) call, save it; a dry run
     * hands the text to its confirmation key, so "sim" on /api/confirmations saves it too (see RestConfirmationRunner).
     * PUT .../definition: on a real call, write the descriptions of the fields that exist (the importer does not save them).
     */
    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || 200 !== $event->getResponse()->getStatusCode()) {
            return;
        }
        $pending    = $request->attributes->get('_mcp_description');
        $definition = $request->attributes->get('_mcp_definition_descriptions');
        if (!is_array($pending) && !is_array($definition)) {
            return;
        }
        $report = json_decode((string) $event->getResponse()->getContent(), true);
        if (!is_array($report) || !array_key_exists('dryRun', $report)) {
            return;
        }
        if (is_array($definition)) {
            if (false === $report['dryRun'] && null !== $this->writer) {
                $this->writer->writeExisting((string) ($report['alias'] ?? $definition[0]), $definition[1]);
            }

            return;
        }
        $from = (string) $this->store->get('custom_object', $pending[0], $pending[1]);
        if ($from === $pending[2]) {
            return;
        }
        // The editor does not know the description: say it in the report, like the keys it edits.
        $report['changes'] = (array) ($report['changes'] ?? []) + ['description' => ['from' => '' === $from ? null : $from, 'to' => '' === $pending[2] ? null : $pending[2]]];
        if (false === $report['dryRun']) {
            $this->store->upsert('custom_object', $pending[0], $pending[1], $pending[2]);
            $report['changed'] = true;
        } elseif (is_string($report['confirmation']['key'] ?? null) && null !== $this->confirmations) {
            $this->confirmations->amendArgs($report['confirmation']['key'], ['_description' => $pending[2]]);
        }
        $event->setResponse(new JsonResponse($report, 200, $event->getResponse()->headers->all()));
    }

    public function injectViewCustomContent(CustomContentEvent $event): void
    {
        if ('page.header.left' === $event->getContext()) {
            $event->addContent('<script>'.self::script().'</script>');
        }
    }

    /**
     * Moves the "Descrição" row of the Custom Object field modal (loaded by ajax, so it is watched for) into the General tab below the
     * Label row, adds its help line and styles it with core's own form classes (so the dark theme follows).
     *
     * It also closes that modal on Cancel by itself: the Custom Objects JS binds Cancel only to the first load, so after a save that
     * fails validation (e.g. the required "Descrição") the re-rendered Cancel falls back to core's ajax cancel URL, which does not exist
     * for the field (404 -> "Não foi possível processar sua solicitação"). The capture listener does what the plugin's own Cancel does.
     */
    public static function script(): string
    {
        return '(function(){'
            .'if(window.mcpCoFieldDescription){return;}'
            .'window.mcpCoFieldDescription=true;'
            .'function move(){'
            .'var $d=mQuery("#custom_field_description");'
            .'if(!$d.length||$d.data("moved")){return;}'
            .'$d.data("moved",true);'
            .'var $row=$d.closest(".form-group"),$label=mQuery("#custom_field_label").closest(".col-md-6").parent();'
            .'if(!$label.length){return;}'
            .'$row.append(\'<span class="help-block">Explique o significado do campo e de seus valores. A IA usa este texto.</span>\');'
            .'$row.addClass("col-xs-12").wrap(\'<div class="row"><div class="col-md-6"><div class="row"></div></div></div>\');'
            .'$row.parent().parent().parent().insertAfter($label);'
            .'}'
            .'document.addEventListener("click",function(e){'
            .'var b=e.target.closest?e.target.closest("#objectFieldModal button.btn-cancel"):null;'
            .'if(!b){return;}'
            .'e.preventDefault();e.stopPropagation();'
            .'mQuery("#objectFieldModal").modal("hide");'
            .'},true);'
            .'new MutationObserver(move).observe(document.body,{childList:true,subtree:true});'
            .'})();';
    }

    /** @return array<string, string> field alias => description sent in the body of the current REST request */
    private function bodyDescriptions(): array
    {
        $request = $this->requests->getMainRequest();
        if (!$request instanceof Request || 1 !== preg_match(self::ROUTE, $request->getPathInfo())) {
            return [];
        }
        $body = json_decode($request->getContent(), true);
        $out  = [];
        foreach (is_array($body['customFields'] ?? null) ? $body['customFields'] : [] as $field) {
            if (is_array($field) && is_string($field['alias'] ?? null) && is_string($field['description'] ?? null)) {
                $out[$field['alias']] = $field['description'];
            }
        }

        return $out;
    }

    /** @return string[] */
    private function existingFieldAliases(string $objectAlias): array
    {
        return array_map('strval', $this->db->fetchFirstColumn(
            sprintf('SELECT f.alias FROM %1$scustom_field f JOIN %1$scustom_object o ON o.id = f.custom_object_id WHERE o.alias = :a', $this->tablePrefix ?? ''),
            ['a' => $objectAlias]
        ));
    }

    /** @param mixed[] $body */
    private function replaceBody(Request $request, array $body): void
    {
        $request->initialize($request->query->all(), $request->request->all(), $request->attributes->all(), $request->cookies->all(), $request->files->all(), $request->server->all(), (string) json_encode($body));
    }
}
