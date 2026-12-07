<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp\Tool;

use MauticPlugin\MauticMcpBundle\Controller\Api\FieldTypesApiController;
use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Field\FieldsGetTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Field\FieldsListTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Field\FieldsTypesTool;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldReader;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;

#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class FieldToolsTest extends TestCase
{
    public function testListAndGetReturnReaderAnswerAsStructuredContent(): void
    {
        $reader = $this->createMock(FieldReader::class);
        $reader->expects($this->once())->method('list')->with(['object' => 'contact'])->willReturn(['count' => 0, 'fields' => []]);
        $reader->expects($this->once())->method('get')->with(['object' => 'company', 'alias' => 'x'])->willReturn(['field' => ['alias' => 'x']]);

        $a = (new FieldsListTool($reader))->call(['object' => 'contact']);
        $b = (new FieldsGetTool($reader))->call(['object' => 'company', 'alias' => 'x']);

        $this->assertFalse($a['isError']);
        $this->assertSame(0, $a['structuredContent']['count']);
        $this->assertSame([], $a['structuredContent']['fields']);
        $this->assertSame('x', $b['structuredContent']['field']['alias']);
        // glossaryHint points the AI to glossary_get, since descriptions are not returned here.
        foreach ([$a, $b] as $r) {
            $this->assertStringContainsString('glossary_get', $r['structuredContent']['glossaryHint']);
            $this->assertStringContainsString('glossaryHint', $r['content'][0]['text']);
        }
    }

    public function testUnknownArgumentIsRejectedWithoutCallingReader(): void
    {
        $reader = $this->createMock(FieldReader::class);
        $reader->expects($this->never())->method($this->anything());

        foreach ([new FieldsListTool($reader), new FieldsGetTool($reader)] as $tool) {
            $r = $tool->call(['object' => 'contact', 'delete' => true]);
            $this->assertTrue($r['isError']);
            $this->assertStringContainsString('Unknown argument: delete.', $r['content'][0]['text']);
        }
    }

    public function testReaderErrorBecomesIsErrorResult(): void
    {
        $reader = $this->createMock(FieldReader::class);
        $reader->method('list')->willThrowException(new FieldQueryException('Permission denied: lead:fields:view is required.', 403));

        $r = (new FieldsListTool($reader))->call(['object' => 'contact']);

        $this->assertTrue($r['isError']);
        $this->assertArrayNotHasKey('structuredContent', $r);
        $this->assertStringContainsString('lead:fields:view', $r['content'][0]['text']);
    }

    public function testTypesToolReturnsRouteBodyAndMapsDenialToError(): void
    {
        $ok = $this->createMock(FieldTypesApiController::class);
        $ok->method('listAction')->willReturn(new JsonResponse(['types' => [['alias' => 'text']], 'listTypes' => ['select']]));
        $denied = $this->createMock(FieldTypesApiController::class);
        $denied->method('listAction')->willReturn(new JsonResponse(['errors' => [['code' => 403]]], 403));

        $r = (new FieldsTypesTool($ok))->call([]);
        $d = (new FieldsTypesTool($denied))->call([]);

        $this->assertFalse($r['isError']);
        $this->assertSame('text', $r['structuredContent']['types'][0]['alias']);
        $this->assertTrue($d['isError']);
        $this->assertArrayNotHasKey('structuredContent', $d);
        $this->assertTrue((new FieldsTypesTool($ok))->call(['x' => 1])['isError']);
    }
}
