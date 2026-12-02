<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Controller\Api;

use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Exception\SettingsException;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\RestConfirmationRunner;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReader;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReplicator;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsWriter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The settings routes. Only the allowlisted keys of SettingsCatalog are served; reading and writing are for an admin, like the Configurações
 * screen. The POST routes take a JSON body and save nothing unless "dryRun" is false.
 *
 *   GET /api/settings/contact-columns
 *   GET /api/settings/prefixes?kind=campaign|segment
 *   POST /api/settings/contact-columns   {columns[], strict=false, dryRun=true, source?}
 *   POST /api/settings/prefixes          {kind, prefixes[], mode=replace|merge, dryRun=true, source?}
 *   GET /api/settings/export?keys=contact_columns,prefixes   (keys or group names; none = the default bundle)
 *   POST /api/settings/diff              {settings{export payload}, keys[]?, modes{key: replace|merge}?, strict=false}   read-only
 *   POST /api/settings/apply             {settings, keys[]?, modes?, strict=false, dryRun=true, source?}   writes only with dryRun=false
 *
 * A dryRun answer of the three write routes carries a "confirmation" block (key, expiresAt, howTo): POST /api/confirmations/{key} applies it.
 */
class SettingsApiController extends AbstractController
{
    public function __construct(private SettingsReader $settings, private SettingsWriter $writer, private SettingsReplicator $replicator, private ConfirmationService $confirmations)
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

    public function setContactColumnsAction(Request $request): JsonResponse
    {
        $body   = $this->body($request);
        $strict = $body['strict'] ?? false;
        $dryRun = $body['dryRun'] ?? true;
        if (!is_array($body['columns'] ?? null) || !is_bool($strict) || !is_bool($dryRun)) {
            return $this->error('"columns" must be a list of strings; strict and dryRun booleans.', Response::HTTP_BAD_REQUEST);
        }

        return $this->guarded(fn (): array => $this->confirmations->withKey($this->writer->setContactColumns($body['columns'], $strict, $dryRun, (string) ($body['source'] ?? '')), RestConfirmationRunner::SETTINGS_CONTACT_COLUMNS, $body, $dryRun), 'change');
    }

    public function setPrefixesAction(Request $request): JsonResponse
    {
        $body   = $this->body($request);
        $dryRun = $body['dryRun'] ?? true;
        if (!is_string($body['kind'] ?? null) || !is_array($body['prefixes'] ?? null) || !is_string($body['mode'] ?? 'replace') || !is_bool($dryRun)) {
            return $this->error('"kind" must be campaign or segment; "prefixes" a list of strings; mode a string; dryRun a boolean.', Response::HTTP_BAD_REQUEST);
        }

        return $this->guarded(fn (): array => $this->confirmations->withKey($this->writer->setPrefixes($body['kind'], $body['prefixes'], (string) ($body['mode'] ?? 'replace'), $dryRun, (string) ($body['source'] ?? '')), RestConfirmationRunner::SETTINGS_PREFIXES, $body, $dryRun), 'change');
    }

    public function diffAction(Request $request): JsonResponse
    {
        return $this->replicate($request, false);
    }

    public function applyAction(Request $request): JsonResponse
    {
        return $this->replicate($request, true);
    }

    public function exportAction(Request $request): JsonResponse
    {
        $keys  = trim((string) $request->query->get('keys', ''));
        $names = '' === $keys ? null : array_values(array_filter(array_map('trim', explode(',', $keys)), static fn (string $k): bool => '' !== $k));

        return $this->guarded(fn (): array => $this->settings->export($names, $request->getSchemeAndHttpHost()));
    }

    private function replicate(Request $request, bool $write): JsonResponse
    {
        $body   = $this->body($request);
        $keys   = $body['keys'] ?? null;
        $modes  = $body['modes'] ?? [];
        $strict = $body['strict'] ?? false;
        $dryRun = $write ? ($body['dryRun'] ?? true) : true;
        if (!is_array($body['settings'] ?? null) || (null !== $keys && !is_array($keys)) || !is_array($modes) || !is_bool($strict) || !is_bool($dryRun)) {
            return $this->error('"settings" must be the export payload; keys a list of strings; modes an object {key: replace|merge}; strict and dryRun booleans.', Response::HTTP_BAD_REQUEST);
        }

        return $this->guarded(
            function () use ($body, $keys, $modes, $strict, $dryRun, $write): array {
                $report = $this->replicator->replicate($body['settings'], null === $keys ? null : array_values(array_map('strval', $keys)), $modes, $strict, $dryRun, (string) ($body['source'] ?? ''), $write);

                return $write ? $this->confirmations->withKey($report, RestConfirmationRunner::SETTINGS_APPLY, $body, $dryRun) : $report;
            },
            $write ? 'change' : 'read'
        );
    }

    /**
     * @param callable(): array<string, mixed> $work
     */
    private function guarded(callable $work, string $verb = 'read'): JsonResponse
    {
        $caller = $this->getUser();
        if (!$caller instanceof User || !$caller->isAdmin()) {
            return $this->error('Only an admin can '.$verb.' the settings.', Response::HTTP_FORBIDDEN);
        }

        try {
            return new JsonResponse($work());
        } catch (SettingsException $e) {
            return $this->error($e->getMessage(), $e->getStatus());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function body(Request $request): array
    {
        $body = json_decode($request->getContent(), true);

        return is_array($body) ? $body : [];
    }

    private function error(string $message, int $code): JsonResponse
    {
        return new JsonResponse(['errors' => [['code' => $code, 'message' => $message]]], $code);
    }
}
