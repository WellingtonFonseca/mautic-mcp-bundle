<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Controller\Api;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use MauticPlugin\MauticMcpBundle\Controller\Api\FieldTypesApiController;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class FieldTypesApiControllerTest extends TestCase
{
    private function controller(bool $granted, bool $translate = true): FieldTypesApiController
    {
        $security = $this->createMock(CorePermissions::class);
        $security->method('isGranted')->with('lead:fields:view')->willReturn($granted);
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $key): string => $translate ? 'T['.$key.']' : $key);

        return new FieldTypesApiController($security, $translator);
    }

    public function testWithoutLeadFieldsViewIs403AndNothingLeaks(): void
    {
        $response = $this->controller(false)->listAction();

        $this->assertSame(403, $response->getStatusCode());
        $body = json_decode((string) $response->getContent(), true);
        $this->assertSame(403, $body['errors'][0]['code']);
        $this->assertArrayNotHasKey('types', $body);
    }

    public function testReturnsCoreTypesWithTranslatedLabelsAndPropertyKeys(): void
    {
        $response = $this->controller(true)->listAction();

        $this->assertSame(200, $response->getStatusCode());
        $body    = json_decode((string) $response->getContent(), true);
        $byAlias = array_column($body['types'], null, 'alias');
        foreach (['text', 'select', 'multiselect', 'boolean', 'lookup'] as $core) {
            $this->assertArrayHasKey($core, $byAlias, "core type $core missing");
        }
        foreach ($body['types'] as $type) {
            $this->assertStringStartsWith('T[', $type['label'], $type['alias'].' label not translated');
            $this->assertIsArray($type['properties']);
            $this->assertSame(array_values($type['properties']), $type['properties']);
        }
        $this->assertNotSame([], $byAlias['select']['properties'], 'select must expose its list property');
        $this->assertNotSame([], $body['listTypes']);
        foreach ($body['listTypes'] as $listType) {
            $this->assertNotSame('', $listType['alias']);
            $this->assertNotSame('', $listType['label']);
        }
    }

    public function testUntranslatedLabelFallsBackToAliasNeverEmpty(): void
    {
        $body = json_decode((string) $this->controller(true, false)->listAction()->getContent(), true);

        foreach ($body['types'] as $type) {
            $this->assertNotSame('', $type['label']);
        }
    }

    public function testCoreTypesUseTheCoreTranslationKeysNotTheAlias(): void
    {
        // Real catalogue of the host (pt_BR): text/select/boolean/... live under mautic.core.type.*, textarea/datetime/... under mautic.lead.field.type.*.
        $known = ['mautic.core.type.text' => 'Texto: Resposta Curta', 'mautic.core.type.select' => 'Selecionar: Escolha Única', 'mautic.core.type.boolean' => 'Operador Lógico'];
        $security = $this->createMock(CorePermissions::class);
        $security->method('isGranted')->willReturn(true);
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $key): string => $known[$key] ?? $key);

        $byAlias = array_column(json_decode((string) (new FieldTypesApiController($security, $translator))->listAction()->getContent(), true)['types'], 'label', 'alias');

        $this->assertSame('Texto: Resposta Curta', $byAlias['text']);
        $this->assertSame('Selecionar: Escolha Única', $byAlias['select']);
        $this->assertSame('Operador Lógico', $byAlias['boolean']);
    }
}
