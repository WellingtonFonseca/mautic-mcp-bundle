<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Form\Extension;

use Mautic\LeadBundle\Entity\LeadField;
use MauticPlugin\MauticMcpBundle\Form\Extension\FieldDescriptionFormExtension;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionPending;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class FieldDescriptionFormExtensionTest extends TestCase
{
    private FieldDescriptionPending $pending;

    /** Submits $payload to a field form (as the fields API does) and returns [valid, error messages of "description"]. */
    private function submit(?string $stored, array $payload, string $method, LeadField $field): array
    {
        $store = $this->createMock(FieldDescriptionStore::class);
        $store->method('get')->willReturn($stored);
        $this->pending = new FieldDescriptionPending();
        $requests      = new RequestStack();
        $requests->push(Request::create('/api/fields/contact/'.($field->getId() ? '5/edit' : 'new'), $method));
        $builder = Forms::createFormFactoryBuilder()->getFormFactory()->createBuilder(FormType::class, $field, ['data_class' => LeadField::class]);
        (new FieldDescriptionFormExtension($store, $this->pending, $requests))->buildForm($builder, ['data' => $field]);
        $form = $builder->getForm();
        $form->submit($payload, 'PATCH' !== $method);

        return [$form->isValid(), array_map(static fn ($e) => $e->getMessage(), iterator_to_array($form->get('description')->getErrors()))];
    }

    private function existingField(): LeadField
    {
        $f = new LeadField();
        $f->setAlias('fdfe_city');
        $f->setObject('lead');
        (new \ReflectionProperty($f, 'id'))->setValue($f, 5);

        return $f;
    }

    /** @return array<string, array{string}> */
    public static function blank(): array
    {
        return ['whitespace only' => ['   '], 'empty' => ['']];
    }

    #[DataProvider('blank')]
    public function testBlankDescriptionIsRejectedAndNothingStaged(string $blank): void
    {
        $f = $this->existingField();
        [$valid, $errors] = $this->submit('Stored text', ['description' => $blank], 'PATCH', $f);

        $this->assertFalse($valid);
        $this->assertSame(['description required'], $errors);
        $this->assertSame('', trim((string) $this->pending->take($f)), 'the stored text stays: a blank is never staged as the new value');
    }

    public function testTooLongDescriptionIsRejected(): void
    {
        [$valid, $errors] = $this->submit(null, ['description' => str_repeat('a', 1001)], 'POST', new LeadField());

        $this->assertFalse($valid);
        $this->assertStringContainsString('too long', $errors[0]);
    }

    public function testNewFieldWithoutDescriptionIsRejected(): void
    {
        [$valid, $errors] = $this->submit(null, [], 'POST', new LeadField());

        $this->assertFalse($valid);
        $this->assertSame(['description required'], $errors);
    }

    public function testPatchWithoutKeyAndNoneStoredIsRejected(): void
    {
        [$valid, $errors] = $this->submit(null, [], 'PATCH', $this->existingField());

        $this->assertFalse($valid);
        $this->assertSame(['description required'], $errors);
    }

    public function testPatchWithoutKeyKeepsTheStoredText(): void
    {
        $f = $this->existingField();
        [$valid] = $this->submit('Stored text', [], 'PATCH', $f);

        $this->assertTrue($valid);
        $this->assertNull($this->pending->take($f), 'nothing staged: the stored text is not rewritten');
    }

    public function testPutWithoutKeyKeepsTheStoredText(): void
    {
        $f = $this->existingField();
        [$valid] = $this->submit('Stored text', [], 'PUT', $f);

        $this->assertTrue($valid);
        $this->assertNull($this->pending->take($f));
    }

    public function testSentDescriptionIsTrimmedAndStagedForPostSave(): void
    {
        $f = $this->existingField();
        [$valid] = $this->submit('Old', ['description' => '  New meaning  '], 'PATCH', $f);

        $this->assertTrue($valid);
        $this->assertSame('New meaning', $this->pending->take($f));
    }
}
