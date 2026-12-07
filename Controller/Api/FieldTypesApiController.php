<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Controller\Api;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\LeadBundle\Helper\FormFieldHelper;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * GET /api/mcp/fields/types: the custom field types this Mautic knows (core's FormFieldHelper). Core has no REST route for them. Read only.
 * "properties" are the keys a field of that type may carry in its "properties"; "listTypes" are the types whose values come from a list.
 *
 *   200 {types: [{alias, label, properties[]}], listTypes: [{alias, label}]}
 *   403 no lead:fields:view
 */
class FieldTypesApiController extends AbstractController
{
    public function __construct(private CorePermissions $security, private TranslatorInterface $translator)
    {
    }

    public function listAction(): JsonResponse
    {
        if (!$this->security->isGranted('lead:fields:view')) {
            return new JsonResponse(
                ['errors' => [['code' => Response::HTTP_FORBIDDEN, 'message' => 'Access denied.']]],
                Response::HTTP_FORBIDDEN
            );
        }

        $helper = new FormFieldHelper();
        $types  = [];
        foreach ($helper->getTypes() as $alias => $definition) {
            $definition = is_array($definition) ? $definition : [];
            $types[]    = [
                'alias'      => (string) $alias,
                'label'      => $this->label($definition['label'] ?? null, 'mautic.lead.field.type.'.$alias, (string) $alias),
                'properties' => array_map('strval', array_keys(is_array($definition['properties'] ?? null) ? $definition['properties'] : [])),
            ];
        }

        $listTypes = [];
        foreach ($helper->getListTypes() as $key => $value) {
            $alias       = is_string($key) ? $key : (string) $value;
            $listTypes[] = ['alias' => $alias, 'label' => $this->label(is_string($key) ? $value : null, 'mautic.lead.field.type.'.$alias, $alias)];
        }

        return new JsonResponse(['types' => $types, 'listTypes' => $listTypes]);
    }

    private function label(mixed $given, string $fallbackKey, string $alias): string
    {
        foreach ([is_string($given) ? $given : null, $fallbackKey] as $key) {
            if (null !== $key) {
                $text = $this->translator->trans($key);
                if ($text !== $key) {
                    return $text;
                }
            }
        }

        return is_string($given) && '' !== $given ? $given : $alias;
    }
}
