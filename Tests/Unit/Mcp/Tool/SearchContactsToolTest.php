<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp\Tool;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\LeadBundle\Model\LeadModel;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\SearchContactsTool;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;

#[Group('area:mcp')]
#[Group('risk:INFRA')]
class SearchContactsToolTest extends TestCase
{
    private LeadModel&MockObject $leadModel;
    private CorePermissions&MockObject $permissions;

    protected function setUp(): void
    {
        $this->leadModel = $this->createMock(LeadModel::class);
        $this->permissions = $this->createMock(CorePermissions::class);
    }

    private function createTool(): SearchContactsTool
    {
        return new SearchContactsTool($this->leadModel, $this->permissions);
    }

    public function testConstructorAcceptsLeadModelAndPermissions(): void
    {
        $tool = $this->createTool();

        $this->assertInstanceOf(SearchContactsTool::class, $tool);
    }

    public function testNameReturnsSearchContacts(): void
    {
        $tool = $this->createTool();

        $this->assertSame('search_contacts', $tool->name());
    }

    public function testDescriptionIsNotEmpty(): void
    {
        $tool = $this->createTool();

        $this->assertNotEmpty($tool->description());
        $this->assertIsString($tool->description());
    }

    public function testInputSchemaReturnsArray(): void
    {
        $tool = $this->createTool();

        $schema = $tool->inputSchema();

        $this->assertIsArray($schema);
    }

    public function testOutputSchemaReturnsArray(): void
    {
        $tool = $this->createTool();

        $schema = $tool->outputSchema();

        $this->assertIsArray($schema);
    }

    public function testCallDefaultLimitIsTen(): void
    {
        $this->permissions->expects($this->once())
            ->method('isGranted')
            ->with('lead:leads:viewother')
            ->willReturn(true);

        $this->leadModel->expects($this->once())
            ->method('getEntities')
            ->with($this->callback(function ($args) {
                return isset($args['limit']) && $args['limit'] === 10;
            }))
            ->willReturn(['count' => 0, 'results' => []]);

        $tool = $this->createTool();
        $result = $tool->call(['query' => 'test']);

        $this->assertIsArray($result);
    }

    public function testCallClamps0ToLimit1(): void
    {
        $this->permissions->expects($this->once())
            ->method('isGranted')
            ->with('lead:leads:viewother')
            ->willReturn(true);

        $this->leadModel->expects($this->once())
            ->method('getEntities')
            ->with($this->callback(function ($args) {
                return isset($args['limit']) && $args['limit'] === 1;
            }))
            ->willReturn(['count' => 0, 'results' => []]);

        $tool = $this->createTool();
        $result = $tool->call(['query' => 'test', 'limit' => 0]);

        $this->assertIsArray($result);
    }

    public function testCallClamps99ToLimit50(): void
    {
        $this->permissions->expects($this->once())
            ->method('isGranted')
            ->with('lead:leads:viewother')
            ->willReturn(true);

        $this->leadModel->expects($this->once())
            ->method('getEntities')
            ->with($this->callback(function ($args) {
                return isset($args['limit']) && $args['limit'] === 50;
            }))
            ->willReturn(['count' => 0, 'results' => []]);

        $tool = $this->createTool();
        $result = $tool->call(['query' => 'test', 'limit' => 99]);

        $this->assertIsArray($result);
    }

    public function testCallEmailBecomesFilterString(): void
    {
        $this->permissions->expects($this->once())
            ->method('isGranted')
            ->with('lead:leads:viewother')
            ->willReturn(true);

        $this->leadModel->expects($this->once())
            ->method('getEntities')
            ->with($this->callback(function ($args) {
                return isset($args['filter']['string']) &&
                       strpos($args['filter']['string'], 'email:"test@example.com"') !== false;
            }))
            ->willReturn(['count' => 0, 'results' => []]);

        $tool = $this->createTool();
        $result = $tool->call(['email' => 'test@example.com']);

        $this->assertIsArray($result);
    }

    public function testCallSearchStringContainsAnonymousFilter(): void
    {
        $this->permissions->expects($this->once())
            ->method('isGranted')
            ->with('lead:leads:viewother')
            ->willReturn(true);

        $this->leadModel->expects($this->once())
            ->method('getEntities')
            ->with($this->callback(function ($args) {
                return isset($args['filter']['string']) &&
                       strpos($args['filter']['string'], '!is:anonymous') !== false;
            }))
            ->willReturn(['count' => 0, 'results' => []]);

        $tool = $this->createTool();
        $result = $tool->call(['query' => 'test']);

        $this->assertIsArray($result);
    }

    public function testCallWithoutQueryNorEmailReturnsError(): void
    {
        $this->permissions->expects($this->once())
            ->method('isGranted')
            ->with('lead:leads:viewother')
            ->willReturn(true);

        $tool = $this->createTool();
        $result = $tool->call([]);

        $this->assertIsArray($result);
        $this->assertTrue($result['isError']);
    }

    public function testCallWithViewOwnOnlyUsesOwnerFilter(): void
    {
        $this->permissions->expects($this->atLeastOnce())
            ->method('isGranted')
            ->willReturnCallback(function ($permission) {
                return $permission === 'lead:leads:viewown';
            });

        $this->leadModel->expects($this->once())
            ->method('getEntities')
            ->with($this->callback(function ($args) {
                return isset($args['filter']['force']) &&
                       is_array($args['filter']['force']) &&
                       isset($args['filter']['force'][0]) &&
                       $args['filter']['force'][0]['column'] === 'l.owner_id' &&
                       $args['filter']['force'][0]['expr'] === 'eq';
            }))
            ->willReturn(['count' => 0, 'results' => []]);

        $tool = $this->createTool();
        $result = $tool->call(['query' => 'test']);

        $this->assertIsArray($result);
    }

    public function testCallWithNoPermissionsReturnsError(): void
    {
        $this->permissions->expects($this->atLeastOnce())
            ->method('isGranted')
            ->willReturn(false);

        $this->leadModel->expects($this->never())
            ->method('getEntities');

        $tool = $this->createTool();
        $result = $tool->call(['query' => 'test']);

        $this->assertIsArray($result);
        $this->assertTrue($result['isError']);
    }

    public function testCallReturnsStructuredContent(): void
    {
        $this->permissions->expects($this->once())
            ->method('isGranted')
            ->with('lead:leads:viewother')
            ->willReturn(true);

        $mockContact = [
            'id' => 1,
            'email' => 'john@example.com',
            'firstname' => 'John',
            'lastname' => 'Doe',
            'company' => 'Acme',
            'phone' => '123456789',
            'points' => 100,
            'dateModified' => '2025-01-01',
        ];

        $this->leadModel->expects($this->once())
            ->method('getEntities')
            ->willReturn(['count' => 1, 'results' => [$mockContact]]);

        $tool = $this->createTool();
        $result = $tool->call(['query' => 'test']);

        $this->assertIsArray($result);
        $this->assertFalse($result['isError']);
        $this->assertArrayHasKey('structuredContent', $result);
        $this->assertArrayHasKey('content', $result);
        $this->assertIsArray($result['content']);
        $this->assertArrayHasKey('type', $result['content'][0]);
        $this->assertSame('text', $result['content'][0]['type']);
        $this->assertArrayHasKey('text', $result['content'][0]);
    }

    public function testCallReturnsTotalCount(): void
    {
        $this->permissions->expects($this->once())
            ->method('isGranted')
            ->with('lead:leads:viewother')
            ->willReturn(true);

        $this->leadModel->expects($this->once())
            ->method('getEntities')
            ->with($this->callback(function ($args) {
                return isset($args['withTotalCount']) && $args['withTotalCount'] === true;
            }))
            ->willReturn(['count' => 42, 'results' => []]);

        $tool = $this->createTool();
        $result = $tool->call(['query' => 'test']);

        $this->assertIsArray($result);
        $this->assertFalse($result['isError']);
        $this->assertArrayHasKey('structuredContent', $result);
    }

    public function testCallReturnsIdsAsArray(): void
    {
        $this->permissions->expects($this->once())
            ->method('isGranted')
            ->with('lead:leads:viewother')
            ->willReturn(true);

        $mockContact1 = ['id' => 10, 'email' => 'john@example.com', 'firstname' => 'John', 'lastname' => 'Doe', 'company' => '', 'phone' => '', 'points' => 0, 'dateModified' => ''];
        $mockContact2 = ['id' => 20, 'email' => 'jane@example.com', 'firstname' => 'Jane', 'lastname' => 'Doe', 'company' => '', 'phone' => '', 'points' => 0, 'dateModified' => ''];

        $this->leadModel->expects($this->once())
            ->method('getEntities')
            ->willReturn(['count' => 2, 'results' => [$mockContact1, $mockContact2]]);

        $tool = $this->createTool();
        $result = $tool->call(['query' => 'test']);

        $this->assertIsArray($result);
        $this->assertFalse($result['isError']);
        $content = json_decode($result['content'][0]['text'], true);
        $this->assertIsArray($content);
    }

    public function testCallWithEmptyQuery(): void
    {
        $tool = $this->createTool();
        $result = $tool->call(['query' => '']);

        $this->assertIsArray($result);
        $this->assertTrue($result['isError']);
    }

    public function testCallWithUnknownArgumentReturnsError(): void
    {
        $this->permissions->method('isGranted')->willReturn(true);
        $this->leadModel->expects($this->never())->method('getEntities');

        $result = $this->createTool()->call(['query' => 'test', 'foo' => 1]);

        $this->assertTrue($result['isError']);
        $this->assertStringContainsString('foo', $result['content'][0]['text']);
    }

    /**
     * @dataProvider invalidLimitProvider
     */
    public function testCallWithNonIntegerLimitReturnsError(mixed $limit): void
    {
        $this->permissions->method('isGranted')->willReturn(true);
        $this->leadModel->expects($this->never())->method('getEntities');

        $result = $this->createTool()->call(['query' => 'test', 'limit' => $limit]);

        $this->assertTrue($result['isError']);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidLimitProvider(): iterable
    {
        yield 'text' => ['abc'];
        yield 'float' => [1.5];
        yield 'array' => [[5]];
    }

    public function testCallWithOnlyUnknownArgumentReportsTheArgument(): void
    {
        $this->permissions->method('isGranted')->willReturn(true);

        $result = $this->createTool()->call(['emial' => 'x']);

        $this->assertTrue($result['isError']);
        $this->assertStringContainsString('emial', $result['content'][0]['text']);
    }
}
