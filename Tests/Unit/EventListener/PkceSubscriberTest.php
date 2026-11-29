<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\EventListener;

use Mautic\CoreBundle\Helper\CacheStorageHelper;
use MauticPlugin\MauticMcpBundle\EventListener\PkceSubscriber;
use MauticPlugin\MauticMcpBundle\Service\ClientRegistrar;
use MauticPlugin\MauticMcpBundle\Service\OAuthMetadata;
use MauticPlugin\MauticMcpBundle\Service\Pkce;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class PkceSubscriberTest extends TestCase
{
    private const VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';

    /** @var array<string, mixed> */
    private array $store = [];
    private Pkce $pkce;
    private Session $session;
    private bool $published = true;

    protected function setUp(): void
    {
        $this->store = [];
        $cache       = $this->createMock(CacheStorageHelper::class);
        $cache->method('set')->willReturnCallback(function (string $k, $v) { $this->store[$k] = $v; return true; });
        $cache->method('get')->willReturnCallback(fn (string $k) => $this->store[$k] ?? false);
        $this->pkce    = new Pkce($cache);
        $this->session = new Session(new MockArraySessionStorage());
    }

    private function subscriber(): PkceSubscriber
    {
        $metadata = $this->createMock(OAuthMetadata::class);
        $metadata->method('isPublished')->willReturnCallback(fn () => $this->published);

        $registrar = $this->createMock(ClientRegistrar::class);
        $registrar->method('isRegisteredClient')->willReturnCallback(fn (string $id) => str_starts_with($id, '7_'));

        return new PkceSubscriber($metadata, $this->pkce, $registrar);
    }

    private function request(string $method, string $path, array $params): Request
    {
        $r = 'POST' === $method ? Request::create($path, 'POST', $params) : Request::create($path, 'GET', $params);
        $r->setSession($this->session);

        return $r;
    }

    private function onRequest(Request $r): ?Response
    {
        $event = new RequestEvent($this->createMock(HttpKernelInterface::class), $r, HttpKernelInterface::MAIN_REQUEST);
        $this->subscriber()->onRequest($event);

        return $event->getResponse();
    }

    private function onResponse(Request $r, Response $resp): void
    {
        $this->subscriber()->onResponse(new ResponseEvent($this->createMock(HttpKernelInterface::class), $r, HttpKernelInterface::MAIN_REQUEST, $resp));
    }

    /** authorize (login) request then the redirect carrying the code; returns the code */
    private function authorize(string $code, string $clientId = 'cid', string $state = 'st', ?string $challenge = null, bool $consentForm = false): string
    {
        $challenge ??= $this->pkce->computeChallenge(self::VERIFIER);
        $get = $this->request('GET', '/oauth/v2/authorize', ['client_id' => $clientId, 'state' => $state, 'response_type' => 'code', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256']);
        self::assertNull($this->onRequest($get));
        $final = $consentForm
            ? $this->request('POST', '/oauth/v2/authorize', ['fos_oauth_server_authorize_form' => ['client_id' => $clientId, 'state' => $state], 'accepted' => '1'])
            : $get;
        $this->onResponse($final, new RedirectResponse('https://app.test/cb?code='.$code.'&state='.$state));

        return $code;
    }

    private function token(array $params): ?Response
    {
        return $this->onRequest($this->request('POST', '/oauth/v2/token', $params + ['grant_type' => 'authorization_code']));
    }

    private function error(?Response $r): ?string
    {
        return $r ? (json_decode((string) $r->getContent(), true)['error'] ?? null) : null;
    }

    public function testS256FlowWithRightVerifierPasses(): void
    {
        $code = $this->authorize('code1');
        self::assertNull($this->token(['code' => $code, 'code_verifier' => self::VERIFIER]));
    }

    public function testWrongVerifierIsInvalidGrant(): void
    {
        $code = $this->authorize('code2');
        $r    = $this->token(['code' => $code, 'code_verifier' => str_repeat('a', 43)]);
        self::assertSame(400, $r->getStatusCode());
        self::assertSame('invalid_grant', $this->error($r));
    }

    public function testMissingVerifierIsInvalidGrant(): void
    {
        $code = $this->authorize('code3');
        self::assertSame('invalid_grant', $this->error($this->token(['code' => $code])));
    }

    public function testCodeReuseIsInvalidGrant(): void
    {
        $code = $this->authorize('code4');
        self::assertNull($this->token(['code' => $code, 'code_verifier' => self::VERIFIER]));
        self::assertSame('invalid_grant', $this->error($this->token(['code' => $code, 'code_verifier' => self::VERIFIER])));
    }

    public function testWrongAttemptBurnsTheCode(): void
    {
        $code = $this->authorize('code5');
        $this->token(['code' => $code, 'code_verifier' => str_repeat('a', 43)]);
        self::assertSame('invalid_grant', $this->error($this->token(['code' => $code, 'code_verifier' => self::VERIFIER])));
    }

    public function testConsentFormWithNestedClientIdBindsTheCode(): void
    {
        $code = $this->authorize('code6', consentForm: true);
        self::assertSame('invalid_grant', $this->error($this->token(['code' => $code])));
        $code = $this->authorize('code7', consentForm: true);
        self::assertNull($this->token(['code' => $code, 'code_verifier' => self::VERIFIER]));
    }

    public function testTwoFlowsOfTheSameClientKeepTheirOwnChallenge(): void
    {
        $other = $this->pkce->computeChallenge(str_repeat('b', 43));
        $this->authorize('codeA', 'cid', 'stA');
        $this->authorize('codeB', 'cid', 'stB', $other);
        self::assertNull($this->token(['code' => 'codeA', 'code_verifier' => self::VERIFIER]));
        self::assertNull($this->token(['code' => 'codeB', 'code_verifier' => str_repeat('b', 43)]));
    }

    public function testManualClientWithoutPkceStillWorks(): void
    {
        // n8n: authorize without code_challenge, token without verifier
        $get = $this->request('GET', '/oauth/v2/authorize', ['client_id' => 'n8n', 'state' => 's', 'response_type' => 'code']);
        self::assertNull($this->onRequest($get));
        $this->onResponse($get, new RedirectResponse('https://n8n.test/cb?code=n8ncode&state=s'));
        self::assertNull($this->token(['code' => 'n8ncode']));
        self::assertNull($this->token(['code' => 'n8ncode', 'client_id' => 'n8n']));
    }

    public function testOtherGrantsAreNeverTouched(): void
    {
        self::assertNull($this->onRequest($this->request('POST', '/oauth/v2/token', ['grant_type' => 'client_credentials'])));
        self::assertNull($this->onRequest($this->request('POST', '/oauth/v2/token', ['grant_type' => 'refresh_token', 'refresh_token' => 'x'])));
    }

    public function testAuthorizeRejectsPlainAndMalformedChallenge(): void
    {
        $plain = $this->request('GET', '/oauth/v2/authorize', ['client_id' => 'c', 'code_challenge' => $this->pkce->computeChallenge(self::VERIFIER), 'code_challenge_method' => 'plain']);
        self::assertSame('invalid_request', $this->error($this->onRequest($plain)));
        $bad = $this->request('GET', '/oauth/v2/authorize', ['client_id' => 'c', 'code_challenge' => 'short', 'code_challenge_method' => 'S256']);
        self::assertSame('invalid_request', $this->error($this->onRequest($bad)));
    }

    public function testUnpublishedPluginDoesNothing(): void
    {
        $this->published = false;
        $bad             = $this->request('GET', '/oauth/v2/authorize', ['client_id' => 'c', 'code_challenge' => 'short', 'code_challenge_method' => 'plain']);
        self::assertNull($this->onRequest($bad));
    }

    public function testAuthorizeWithoutChallengeForRegisteredClientIsInvalidRequest(): void
    {
        $reg = $this->request('GET', '/oauth/v2/authorize', ['client_id' => '7_abc', 'response_type' => 'code', 'state' => 's']);
        self::assertSame('invalid_request', $this->error($this->onRequest($reg)));
        $manual = $this->request('GET', '/oauth/v2/authorize', ['client_id' => '3_abc', 'response_type' => 'code', 'state' => 's']);
        self::assertNull($this->onRequest($manual));
    }

    public function testRegisteredClientCodeWithoutChallengeIsInvalidGrant(): void
    {
        self::assertSame('invalid_grant', $this->error($this->token(['code' => 'nochallenge', 'client_id' => '7_abc'])));
        self::assertNull($this->token(['code' => 'nochallenge', 'client_id' => '3_abc']));
    }

    public function testBasicRegisteredClientWithConflictingBodyClientIdIsStillInvalidGrant(): void
    {
        $r = Request::create('/oauth/v2/token', 'POST', ['grant_type' => 'authorization_code', 'code' => 'nochallenge', 'client_id' => '3_manual'], [], [], ['PHP_AUTH_USER' => '7_abc', 'PHP_AUTH_PW' => 'secret']);
        $r->setSession($this->session);
        self::assertSame('invalid_grant', $this->error($this->onRequest($r)));
    }

    public function testPostWithConflictingQueryUsesBodyOnly(): void
    {
        // Query claims a harmless grant and a manual client; the body (what the OAuth server reads) is the real request.
        $r = Request::create('/oauth/v2/token?grant_type=refresh_token&code=other&client_id=3_manual', 'POST', ['grant_type' => 'authorization_code', 'code' => 'nochallenge', 'client_id' => '7_abc']);
        $r->setSession($this->session);
        self::assertSame('invalid_grant', $this->error($this->onRequest($r)));

        // Body is not authorization_code: a query authorization_code must not trigger the check.
        $r2 = Request::create('/oauth/v2/token?grant_type=authorization_code&code=x&client_id=7_abc', 'POST', ['grant_type' => 'client_credentials']);
        $r2->setSession($this->session);
        self::assertNull($this->onRequest($r2));
    }
}
