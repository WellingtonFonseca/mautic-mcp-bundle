<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\EventListener;

use Mautic\CoreBundle\CoreEvents;
use Mautic\CoreBundle\Event\CustomContentEvent;
use Mautic\LeadBundle\Event\LeadFieldEvent;
use Mautic\LeadBundle\LeadEvents;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionPending;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryState;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Keeps the field descriptions in step with the core contact and company fields: a saved field writes its staged description and flags
 * the glossary stale; a deleted field loses its description. It also puts the "Descrição" row of the field form (see
 * FieldDescriptionFormExtension) below the Label, and adds "description" to GET /api/fields/{object}[/{id}].
 *
 * Spike S1 (REST): the POST/PATCH/PUT side needs no request listener, because the fields API submits FieldType, which carries the
 * extension's field (422 and keep/delete rules live there). Only the GET side needs a hook: kernel.response, which sees the
 * serialized JSON (kernel.request and kernel.controller run before the entity is loaded).
 */
class FieldDescriptionSubscriber implements EventSubscriberInterface
{
    public function __construct(private FieldDescriptionStore $store, private GlossaryState $state, private FieldDescriptionPending $pending)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            LeadEvents::FIELD_POST_SAVE   => ['onPostSave', 0],
            LeadEvents::FIELD_POST_DELETE => ['onPostDelete', 0],
            CoreEvents::VIEW_INJECT_CUSTOM_CONTENT => 'injectViewCustomContent',
            KernelEvents::RESPONSE => ['onResponse', 0],
        ];
    }

    public function onPostSave(LeadFieldEvent $event): void
    {
        $field = $event->getField();
        $object = (string) $field->getObject();
        $alias  = (string) $field->getAlias();
        $text   = $this->pending->take($field);
        if (null !== $text) {
            $this->store->stage($object, '', $alias, $text);
        }
        $this->store->persistStaged($object, '', $alias);
        // A new or renamed field changes the glossary even without a description (it becomes a "missing" entry).
        $this->state->markStale();
    }

    public function onPostDelete(LeadFieldEvent $event): void
    {
        $field = $event->getField();
        $this->store->delete((string) $field->getObject(), '', (string) $field->getAlias());
    }

    /** POST .../new, PATCH/PUT .../{id}/edit with no description to save: 422. GET /api/fields/{object}[/{id}]: every field of the JSON gets its "description" ('' when none). */
    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if ($event->isMainRequest() && in_array($request->getMethod(), ['POST', 'PATCH', 'PUT'], true) && 1 === preg_match('#^/api/fields/(contact|company|lead)/(new|\d+/edit)/?$#', $request->getPathInfo())) {
            // Core answers a form error with 400; a missing description is a 422.
            $response = $event->getResponse();
            $body     = json_decode((string) $response->getContent(), true);
            if (400 === $response->getStatusCode() && isset($body['errors'][0]['details']['description'])) {
                $body['errors'][0]['code'] = 422;
                $event->setResponse(new JsonResponse($body, 422));
            }

            return;
        }
        if (!$event->isMainRequest() || 'GET' !== $request->getMethod() || 1 !== preg_match('#^/api/fields/(contact|company|lead)(/\d+)?/?$#', $request->getPathInfo(), $m)) {
            return;
        }
        $response = $event->getResponse();
        $data     = json_decode((string) $response->getContent(), true);
        if (200 !== $response->getStatusCode() || !is_array($data)) {
            return;
        }
        $texts = $this->store->getMany('contact' === $m[1] ? 'lead' : $m[1]);
        $add   = static function (array $field) use ($texts): array {
            $alias = (string) ($field['alias'] ?? '');
            $field['description'] = $texts[$alias] ?? '';

            return $field;
        };
        if (isset($data['field']) && is_array($data['field'])) {
            $data['field'] = $add($data['field']);
        } elseif (isset($data['fields']) && is_array($data['fields'])) {
            $data['fields'] = array_map($add, $data['fields']);
        } else {
            return;
        }
        $event->setResponse(new JsonResponse($data, $response->getStatusCode(), $response->headers->all()));
    }

    public function injectViewCustomContent(CustomContentEvent $event): void
    {
        if ('page.header.left' === $event->getContext()) {
            $event->addContent('<script>'.self::script().'</script>');
        }
    }

    /**
     * Moves the "Descrição" row below the Label row (core's template does not list it, so form_end() renders it at the bottom), adds
     * its help line, and styles it with core's own form classes (so the dark theme follows). Runs on first load and after each ajax page load.
     */
    public static function script(): string
    {
        return '(function(){'
            .'if(window.mcpFieldDescription){return;}'
            .'window.mcpFieldDescription=true;'
            .'function move(){'
            .'var $d=mQuery("#leadfield_description"),$l=mQuery("#leadfield_label");'
            .'if(!$d.length||!$l.length||$d.data("moved")){return;}'
            .'$d.data("moved",true);'
            .'var $row=$d.closest(".form-group");'
            .'$row.append(\'<span class="help-block">Explique o significado do campo e de seus valores. A IA usa este texto.</span>\');'
            .'$row.wrap(\'<div class="row"><div class="col-md-12"><div class="row"></div></div></div>\');'
            .'$row.parent().parent().parent().insertAfter($l.closest(".pa-md").children(".row").first());'
            .'}'
            .'var original=Mautic.onPageLoad;'
            .'Mautic.onPageLoad=function(){var result=original.apply(this,arguments);move();return result;};'
            .'mQuery(move);'
            .'})();';
    }
}
