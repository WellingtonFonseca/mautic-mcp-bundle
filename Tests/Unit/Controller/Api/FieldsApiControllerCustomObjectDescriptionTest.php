<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Controller\Api;

use MauticPlugin\MauticMcpBundle\Controller\Api\FieldsApiController;
use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldEditor;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldReader;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldWriter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class FieldsApiControllerCustomObjectDescriptionTest extends TestCase
{
    private function controller(FieldEditor $editor): FieldsApiController
    {
        $confirmations = $this->createMock(ConfirmationService::class);
        $confirmations->method('withKey')->willReturnArgument(0);

        return new FieldsApiController($this->createMock(FieldReader::class), $this->createMock(FieldWriter::class), $editor, $confirmations);
    }

    private function request(array $body): Request
    {
        return new Request([], [], [], [], [], [], json_encode($body));
    }

    public function testPluginAbsentAnswers409WithErrorBody(): void
    {
        $editor = $this->createMock(FieldEditor::class);
        $editor->method('setDescription')->willThrowException(new FieldQueryException('plugin absent', 409));

        $response = $this->controller($editor)->customObjectDescriptionAction($this->request(['description' => 'x']), 'co', 'f');

        $this->assertSame(409, $response->getStatusCode());
        $this->assertSame(409, json_decode((string) $response->getContent(), true)['errors'][0]['code']);
    }

    public function testRouteArgsReachTheEditorAsCustomObjectAndDryRunDefaultsToTrue(): void
    {
        $editor = $this->createMock(FieldEditor::class);
        $editor->expects($this->once())->method('setDescription')
            ->with(['object' => 'custom_object', 'customObject' => 'fieldsapi_co', 'alias' => 'fieldsapi_f', 'description' => 'FieldsApiControllerCustomObjectDescriptionTest · text'], true)
            ->willReturn(['applied' => false]);

        $response = $this->controller($editor)->customObjectDescriptionAction($this->request(['description' => 'FieldsApiControllerCustomObjectDescriptionTest · text']), 'fieldsapi_co', 'fieldsapi_f');

        $this->assertSame(200, $response->getStatusCode());
    }

    public function testExplicitDryRunFalseIsPassedAndNonBooleanIs400(): void
    {
        $editor = $this->createMock(FieldEditor::class);
        $editor->expects($this->once())->method('setDescription')->with($this->anything(), false)->willReturn(['applied' => true]);
        $c = $this->controller($editor);

        $this->assertSame(200, $c->customObjectDescriptionAction($this->request(['description' => 'x', 'dryRun' => false]), 'co', 'f')->getStatusCode());
        $this->assertSame(400, $c->customObjectDescriptionAction($this->request(['description' => 'x', 'dryRun' => 'no']), 'co', 'f')->getStatusCode());
    }

    public function testUnknownBodyKeyIs400AndEditorNotCalled(): void
    {
        $editor = $this->createMock(FieldEditor::class);
        $editor->expects($this->never())->method('setDescription');

        $this->assertSame(400, $this->controller($editor)->customObjectDescriptionAction($this->request(['description' => 'x', 'label' => 'y']), 'co', 'f')->getStatusCode());
    }
}
