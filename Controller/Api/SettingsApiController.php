<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Controller\Api;

use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Exception\SettingsException;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReader;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The read-only settings routes. Only the allowlisted keys of SettingsCatalog are served; reading is for an admin, like the Configurações
 * screen.
 *
 *   GET /api/settings/contact-columns
 *   GET /api/settings/prefixes?kind=campaign|segment
 *   GET /api/settings/export?keys=contact_columns,prefixes   (keys or group names; none = the default bundle)
 */
class SettingsApiController extends AbstractController
{
    public function __construct(private SettingsReader $settings)
    {
    }

    public function contactColumnsAction(): JsonResponse
    {
        return $this->guarded(fn (): array => $this->settings->contactColumns());
    }

    public function prefixesAction(Request $request): JsonResponse
    {
        $kind = $request->query->get('kind');

        return $this->guarded(fn (): array => $this->settings->prefixes(is_string($kind) && '' !== $kind ? $kind : null));
    }

    public function exportAction(Request $request): JsonResponse
    {
        $keys  = trim((string) $request->query->get('keys', ''));
        $names = '' === $keys ? null : array_values(array_filter(array_map('trim', explode(',', $keys)), static fn (string $k): bool => '' !== $k));

        return $this->guarded(fn (): array => $this->settings->export($names, $request->getSchemeAndHttpHost()));
    }

    /**
     * @param callable(): array<string, mixed> $work
     */
    private function guarded(callable $work): JsonResponse
    {
        $caller = $this->getUser();
        if (!$caller instanceof User || !$caller->isAdmin()) {
            return $this->error('Only an admin can read the settings.', Response::HTTP_FORBIDDEN);
        }

        try {
            return new JsonResponse($work());
        } catch (SettingsException $e) {
            return $this->error($e->getMessage(), $e->getStatus());
        }
    }

    private function error(string $message, int $code): JsonResponse
    {
        return new JsonResponse(['errors' => [['code' => $code, 'message' => $message]]], $code);
    }
}
