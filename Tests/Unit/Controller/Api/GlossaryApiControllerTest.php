<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Controller\Api;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use MauticPlugin\MauticMcpBundle\Controller\Api\GlossaryApiController;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryBuilder;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryReader;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

#[Group('area:mcp')]
#[Group('risk:CRITICO')]
class GlossaryApiControllerTest extends TestCase
{
    private function controller(?string $granted, GlossaryReader $reader, GlossaryBuilder $builder): GlossaryApiController
    {
        $security = $this->createMock(CorePermissions::class);
        $security->method('isGranted')->willReturnCallback(static fn (string $p): bool => $p === $granted);

        return new GlossaryApiController($security, $reader, $builder);
    }

    public function testGetWithoutViewPermissionIs403AndReadsNothing(): void
    {
        $reader = $this->createMock(GlossaryReader::class);
        $reader->expects(self::never())->method('search');
        $res = $this->controller(null, $reader, $this->createMock(GlossaryBuilder::class))->listAction(new Request());

        self::assertSame(403, $res->getStatusCode());
        self::assertStringContainsString('lead:fields:view', (string) $res->getContent());
    }

    public function testGetPassesFiltersAndNeverBuilds(): void
    {
        $reader = $this->createMock(GlossaryReader::class);
        $reader->expects(self::once())->method('search')
            ->with(self::callback(static fn (array $q): bool => 'status' === $q['search'] && true === $q['missingOnly'] && 'contact' === $q['object']))
            ->willReturn(['total' => 0, 'entries' => []]);
        $builder = $this->createMock(GlossaryBuilder::class);
        $builder->expects(self::never())->method('build');

        $res = $this->controller('lead:fields:view', $reader, $builder)->listAction(new Request(['search' => 'status', 'missingOnly' => 'true', 'object' => 'contact']));

        self::assertSame(200, $res->getStatusCode());
        self::assertSame(0, json_decode((string) $res->getContent(), true)['total']);
    }

    public function testPostBuildNeedsFullPermission(): void
    {
        $builder = $this->createMock(GlossaryBuilder::class);
        $builder->expects(self::never())->method('build');
        $res = $this->controller('lead:fields:view', $this->createMock(GlossaryReader::class), $builder)->buildAction();

        self::assertSame(403, $res->getStatusCode());
        self::assertStringContainsString('lead:fields:full', (string) $res->getContent());
    }

    public function testPostBuildRunsBuilderAsApi(): void
    {
        $builder = $this->createMock(GlossaryBuilder::class);
        $builder->expects(self::once())->method('build')->with('api')
            ->willReturn(['entryCount' => 4, 'missingCount' => 1, 'fieldCount' => 3, 'termCount' => 0, 'sourceHash' => 'h']);
        $res = $this->controller('lead:fields:full', $this->createMock(GlossaryReader::class), $builder)->buildAction();

        self::assertSame(200, $res->getStatusCode());
        self::assertSame(4, json_decode((string) $res->getContent(), true)['entryCount']);
    }
}
