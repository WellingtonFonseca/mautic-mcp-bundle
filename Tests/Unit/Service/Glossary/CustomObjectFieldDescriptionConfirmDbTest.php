<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Glossary;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use MauticPlugin\MauticMcpBundle\EventListener\CustomObjectDescriptionSubscriber;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\ToolInterface;
use MauticPlugin\MauticMcpBundle\Mcp\ToolRegistry;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessRoleDefinition;
use MauticPlugin\MauticMcpBundle\Service\Access\AccessUserDefinition;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\RestConfirmationRunner;
use MauticPlugin\MauticMcpBundle\Service\Glossary\CustomObjectDescriptionWriter;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionPending;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryState;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReplicator;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsWriter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Real MySQL (throwaway tables under the prefix `tcofd_`): the Custom Object field "description" must reach the store from the PATCH
 * dry run + POST /api/confirmations/{key}, from the PUT definition dry run + confirm, and from a real PUT definition on an existing field.
 */
#[Group('area:mcp')]
#[Group('risk:DADOS')]
class CustomObjectFieldDescriptionConfirmDbTest extends TestCase
{
    private const PREFIX = 'tcofd_';
    private const TABLES = ['mcp_field_description', 'mcp_glossary_state', 'custom_field', 'custom_object'];

    private Connection $db;
    private FieldDescriptionStore $store;
    private CustomObjectDescriptionWriter $writer;

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection([
            'driver'   => 'pdo_mysql',
            'host'     => (string) getenv('MAUTIC_DB_HOST'),
            'port'     => (int) (getenv('MAUTIC_DB_PORT') ?: 3306),
            'user'     => (string) getenv('MAUTIC_DB_USER'),
            'password' => (string) getenv('MAUTIC_DB_PASSWORD'),
            'dbname'   => (string) getenv('MAUTIC_DB_DATABASE'),
            'charset'  => 'utf8mb4',
        ]);
        $this->dropTables();
        $p = self::PREFIX;
        $this->db->executeStatement("CREATE TABLE {$p}mcp_field_description (id INT AUTO_INCREMENT PRIMARY KEY, object VARCHAR(16) NOT NULL, custom_object_alias VARCHAR(191) NOT NULL DEFAULT '', alias VARCHAR(191) NOT NULL, description TEXT NOT NULL, updated_at DATETIME NOT NULL, updated_by VARCHAR(190) DEFAULT NULL, UNIQUE KEY u (object, custom_object_alias, alias))");
        $this->db->executeStatement("CREATE TABLE {$p}mcp_glossary_state (id SMALLINT NOT NULL PRIMARY KEY, built_at DATETIME DEFAULT NULL, built_by VARCHAR(190) DEFAULT NULL, stale TINYINT(1) NOT NULL DEFAULT 1, stale_since DATETIME DEFAULT NULL, stale_version INT UNSIGNED NOT NULL DEFAULT 0, entry_count INT NOT NULL DEFAULT 0, missing_count INT NOT NULL DEFAULT 0, source_hash CHAR(40) DEFAULT NULL)");
        $this->db->executeStatement("INSERT INTO {$p}mcp_glossary_state (id, stale, stale_since) VALUES (1, 0, NOW())");
        $this->db->executeStatement("CREATE TABLE {$p}custom_object (id INT AUTO_INCREMENT PRIMARY KEY, alias VARCHAR(191) NOT NULL)");
        $this->db->executeStatement("CREATE TABLE {$p}custom_field (id INT AUTO_INCREMENT PRIMARY KEY, custom_object_id INT NOT NULL, alias VARCHAR(191) NOT NULL, label VARCHAR(255) NOT NULL)");
        $this->db->insert($p.'custom_object', ['alias' => 'co-fd-confirm']);
        $this->db->insert($p.'custom_field', ['custom_object_id' => (int) $this->db->lastInsertId(), 'alias' => 'existing', 'label' => 'Existing label']);

        $state        = new GlossaryState($this->db, $p);
        $this->store  = new FieldDescriptionStore($this->db, $state, $p);
        $this->writer = new CustomObjectDescriptionWriter($this->store, $this->db, $p);
    }

    protected function tearDown(): void
    {
        $this->dropTables();
    }

    private function dropTables(): void
    {
        foreach (self::TABLES as $t) {
            $this->db->executeStatement('DROP TABLE IF EXISTS '.self::PREFIX.$t);
        }
    }

    /** @param array<string, mixed> $structured */
    private function runner(array $structured, ?array &$received = null): RestConfirmationRunner
    {
        $tool = $this->createMock(ToolInterface::class);
        $tool->method('call')->willReturnCallback(static function (array $args) use ($structured, &$received): array {
            $received = $args;

            return ['structuredContent' => $structured];
        });
        $registry = $this->createMock(ToolRegistry::class);
        $registry->method('get')->willReturn($tool);

        return new RestConfirmationRunner(
            $this->createMock(SettingsWriter::class),
            $this->createMock(SettingsReplicator::class),
            $this->createMock(AccessRoleDefinition::class),
            $this->createMock(AccessUserDefinition::class),
            $this->createMock(TokenStorageInterface::class),
            static fn (): ToolRegistry => $registry,
            $this->writer,
        );
    }

    public function testConfirmedPatchStoresTheDescriptionKeptBesideTheCall(): void
    {
        $received = null;
        $runner   = $this->runner(['dryRun' => false, 'applied' => true], $received);

        $runner->run('custom_objects_edit_definition', ['alias' => 'co-fd-confirm', 'field' => 'existing', 'changes' => ['label' => 'X'], '_description' => 'Meaning of the field'], false);

        self::assertSame('Meaning of the field', $this->store->get('custom_object', 'co-fd-confirm', 'existing'));
        self::assertArrayNotHasKey('_description', $received, 'the tool refuses unknown keys');
    }

    public function testDryRunOrBlockedConfirmWritesNothing(): void
    {
        $args = ['alias' => 'co-fd-confirm', 'field' => 'existing', 'changes' => ['label' => 'X'], '_description' => 'Should not be saved'];

        $this->runner(['dryRun' => true], $unused)->run('custom_objects_edit_definition', $args, true);
        self::assertNull($this->store->get('custom_object', 'co-fd-confirm', 'existing'), 'dry run');

        $this->runner(['dryRun' => false, 'applied' => false, 'blockedBy' => ['data loss']], $unused)->run('custom_objects_edit_definition', $args, false);
        self::assertNull($this->store->get('custom_object', 'co-fd-confirm', 'existing'), 'tool blocked the change');
    }

    public function testConfirmedDefinitionStoresDescriptionsOfExistingFieldsAndSkipsUnsavedOnes(): void
    {
        $definition = ['customFields' => [
            ['alias' => 'existing', 'label' => 'Existing label', 'description' => 'Existing meaning'],
            ['alias' => 'fresh', 'label' => 'Fresh', 'description' => 'Fresh meaning'],
        ]];
        $runner = $this->runner(['dryRun' => false, 'alias' => 'co-fd-confirm'], $unused);

        $runner->run('custom_objects_apply_definition', ['definition' => $definition], false);

        self::assertSame('Existing meaning', $this->store->get('custom_object', 'co-fd-confirm', 'existing'));
        self::assertNull($this->store->get('custom_object', 'co-fd-confirm', 'fresh'), 'a new field is written by the post-save of the plugin, not here');
    }

    private function subscriber(?ConfirmationService $confirmations = null): CustomObjectDescriptionSubscriber
    {
        return new CustomObjectDescriptionSubscriber(
            $this->store,
            new GlossaryState($this->db, self::PREFIX),
            new FieldDescriptionPending(),
            new RequestStack(),
            $this->db,
            self::PREFIX,
            $this->writer,
            $confirmations,
        );
    }

    /** @param array<string, mixed> $body */
    private function request(string $method, string $path, array $body): Request
    {
        return Request::create($path, $method, [], [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode($body));
    }

    /** Runs the request listener and returns the 422 response, if it answered. */
    private function onRequest(CustomObjectDescriptionSubscriber $sub, Request $request): ?Response
    {
        $event = new RequestEvent($this->createMock(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);
        $sub->onRequest($event);

        return $event->getResponse();
    }

    private function onResponse(CustomObjectDescriptionSubscriber $sub, Request $request, array $report): Response
    {
        $response = new JsonResponse($report);
        $event    = new ResponseEvent($this->createMock(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $response);
        $sub->onResponse($event);

        return $event->getResponse();
    }

    public function testPatchDescriptionOnlyDryRunHandsTheTextToTheConfirmationKeyAndSavesNothing(): void
    {
        $confirmations = $this->createMock(ConfirmationService::class);
        $confirmations->expects(self::once())->method('amendArgs')->with('key-1', ['_description' => 'New meaning']);
        $sub     = $this->subscriber($confirmations);
        $request = $this->request('PATCH', '/api/customobjects/co-fd-confirm/fields/existing', ['description' => 'New meaning', 'dryRun' => true]);

        self::assertNull($this->onRequest($sub, $request));
        $forwarded = json_decode($request->getContent(), true);
        self::assertArrayNotHasKey('description', $forwarded, 'the plugin editor refuses the key');
        self::assertSame('Existing label', $forwarded['label'], 'a description-only edit still gives the editor one editable key');

        $response = $this->onResponse($sub, $request, ['dryRun' => true, 'changes' => [], 'confirmation' => ['key' => 'key-1']]);

        self::assertSame('New meaning', json_decode((string) $response->getContent(), true)['changes']['description']['to']);
        self::assertNull($this->store->get('custom_object', 'co-fd-confirm', 'existing'), 'a dry run saves nothing');
    }

    public function testRealPatchStoresTheDescription(): void
    {
        $sub     = $this->subscriber();
        $request = $this->request('PATCH', '/api/customobjects/co-fd-confirm/fields/existing', ['description' => 'Saved now', 'dryRun' => false]);
        $this->onRequest($sub, $request);

        $this->onResponse($sub, $request, ['dryRun' => false, 'changes' => []]);

        self::assertSame('Saved now', $this->store->get('custom_object', 'co-fd-confirm', 'existing'));
    }

    public function testRealPutDefinitionStoresDescriptionOfExistingFieldOnly(): void
    {
        $sub     = $this->subscriber();
        $request = $this->request('PUT', '/api/customobjects/co-fd-confirm/definition', ['dryRun' => false, 'customFields' => [
            ['alias' => 'existing', 'label' => 'Existing label', 'description' => 'From the PUT'],
            ['alias' => 'brandnew', 'label' => 'New', 'description' => 'Needs the plugin save'],
        ]]);
        self::assertNull($this->onRequest($sub, $request));

        $this->onResponse($sub, $request, ['dryRun' => false, 'alias' => 'co-fd-confirm']);

        self::assertSame('From the PUT', $this->store->get('custom_object', 'co-fd-confirm', 'existing'));
        self::assertNull($this->store->get('custom_object', 'co-fd-confirm', 'brandnew'));
    }

    public function testPutDefinitionDryRunStoresNothing(): void
    {
        $sub     = $this->subscriber();
        $request = $this->request('PUT', '/api/customobjects/co-fd-confirm/definition', ['dryRun' => true, 'customFields' => [
            ['alias' => 'existing', 'label' => 'Existing label', 'description' => 'Not yet'],
        ]]);
        $this->onRequest($sub, $request);

        $this->onResponse($sub, $request, ['dryRun' => true, 'alias' => 'co-fd-confirm']);

        self::assertNull($this->store->get('custom_object', 'co-fd-confirm', 'existing'));
    }

    public function testNewFieldWithoutDescriptionIsRefusedWith422(): void
    {
        $request  = $this->request('PUT', '/api/customobjects/co-fd-confirm/definition', ['customFields' => [['alias' => 'brandnew', 'label' => 'New']]]);
        $response = $this->onRequest($this->subscriber(), $request);

        self::assertSame(422, $response?->getStatusCode());
        self::assertStringContainsString('description required', (string) $response->getContent());
    }

    public function testExistingFieldWithoutDescriptionIsAccepted(): void
    {
        $request = $this->request('PUT', '/api/customobjects/co-fd-confirm/definition', ['customFields' => [['alias' => 'existing', 'label' => 'Existing label']]]);

        self::assertNull($this->onRequest($this->subscriber(), $request));
    }
}
