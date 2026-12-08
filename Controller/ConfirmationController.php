<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Controller;

use Mautic\CoreBundle\Controller\CommonController;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Service\FlashBag;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationLister;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Admin menu > Chaves de confirmação: the dryRun confirmation keys. Each user sees their own keys, an admin everyone's. The only action is
 * "Descartar" (same as answering "não"); a key is never applied from here.
 */
class ConfirmationController extends CommonController
{
    public const CSRF_ID = 'mcp_confirmation_discard';

    private const SESSION_VAR   = 'mcp.confirmations';
    private const DEFAULT_LIMIT = 30;

    public function indexAction(Request $request, ConfirmationLister $lister, CoreParametersHelper $params, int $page = 1): Response
    {
        $this->setListFilters(self::SESSION_VAR);

        $admin  = $this->user->isAdmin();
        $limit  = (int) $request->getSession()->get('mautic.'.self::SESSION_VAR.'.limit', self::DEFAULT_LIMIT);
        $limit  = $limit > 0 ? $limit : self::DEFAULT_LIMIT;
        $search = trim((string) $request->query->get('key', ''));
        $userId = $admin ? ('' !== (string) $request->query->get('user', '') ? (int) $request->query->get('user') : null) : (int) $this->user->getId();

        $result = $lister->list($userId, $search, $page, $limit);
        $last   = (int) ceil($result['total'] / $limit) ?: 1;
        if ($page > $last) {
            $page   = $last;
            $result = $lister->list($userId, $search, $page, $limit);
        }

        // A full pasted key that is not in the list says why (not there, or of another user).
        $lookup = null;
        if (1 === preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $search) && [] === $result['items']) {
            $lookup = 'missing';
        }

        $zone = new \DateTimeZone((string) ($params->get('default_timezone') ?: 'UTC'));
        $items = array_map(static function (array $item) use ($zone): array {
            foreach (['createdAt', 'expiresAt'] as $field) {
                $item[$field] = (new \DateTimeImmutable($item[$field]))->setTimezone($zone)->format('d/m/Y H:i');
            }

            return $item;
        }, $result['items']);

        $query = array_filter(['key' => $search, 'user' => null !== $userId && $admin ? (string) $userId : ''], static fn ($v) => '' !== $v);

        return $this->delegateView([
            'viewParameters' => [
                'items'       => $items,
                'totalItems'  => $result['total'],
                'page'        => max(1, $page),
                'limit'       => $limit,
                'isAdmin'     => $admin,
                'filters'     => ['key' => $search, 'user' => $admin ? $userId : null],
                'hasFilters'  => [] !== $query,
                'queryString' => [] === $query ? '' : '&'.http_build_query($query),
                'lookup'      => $lookup,
                'users'       => $admin ? $lister->users() : [],
                'tmpl'        => $request->get('tmpl', 'index'),
                'csrfId'      => self::CSRF_ID,
            ],
            'contentTemplate' => '@MauticMcp/Confirmation/list.html.twig',
            'passthroughVars' => [
                'activeLink'    => '#mautic_mcp_confirmations_index',
                'mauticContent' => 'mcpConfirmations',
                'route'         => $this->generateUrl('mautic_mcp_confirmations_index', ['page' => max(1, $page)] + $query),
            ],
        ]);
    }

    public function discardAction(Request $request, ConfirmationLister $lister, CsrfTokenManagerInterface $csrf, string $key): Response
    {
        if (!$csrf->isTokenValid(new CsrfToken(self::CSRF_ID, (string) $request->request->get('_token')))) {
            return $this->accessDenied();
        }
        $deleted = $lister->discard($key, (int) $this->user->getId(), $this->user->isAdmin());
        $this->addFlashMessage($deleted ? 'mautic.mcp.confirmations.discarded' : 'mautic.mcp.confirmations.not_found', [], $deleted ? FlashBag::LEVEL_NOTICE : FlashBag::LEVEL_ERROR);

        return new RedirectResponse($this->generateUrl('mautic_mcp_confirmations_index'));
    }
}
