<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Form\Extension;

use MauticPlugin\MauticMcpBundle\Form\Extension\CustomFieldDescriptionFormExtension;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionPending;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Forms;

#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class CustomFieldDescriptionFormExtensionTest extends TestCase
{
    private FieldDescriptionPending $pending;

    /** A stand-in for the Custom Objects plugin's field entity (the plugin is not loaded in unit tests). */
    private function field(?int $id): object
    {
        return new class($id) {
            public function __construct(private ?int $id)
            {
            }

            public function getId(): ?int
            {
                return $this->id;
            }

            public function getAlias(): ?string
            {
                return null;
            }

            public function getCustomObject(): ?object
            {
                return null;
            }
        };
    }

    /** Submits $payload to the field form (modal, or the object form's panel) and returns [valid, error messages (the hidden panel input bubbles its error to the form)]. */
    private function submit(object $field, array $payload, bool $panel): array
    {
        $this->pending = new FieldDescriptionPending();
        $builder       = Forms::createFormFactoryBuilder()->getFormFactory()->createBuilder(FormType::class, $field, ['data_class' => null]);
        (new CustomFieldDescriptionFormExtension($this->createMock(FieldDescriptionStore::class), $this->pending))
            ->buildForm($builder, ['custom_object_form' => $panel]);
        $form = $builder->getForm();
        $form->submit($payload);

        return [$form->isValid(), array_map(static fn ($e) => $e->getMessage(), iterator_to_array($form->getErrors(true)))];
    }

    /** @return array<string, array{?int}> */
    public static function newAndExisting(): array
    {
        return ['new field' => [null], 'existing field' => [7]];
    }

    #[DataProvider('newAndExisting')]
    public function testModalRejectsBlankDescription(?int $id): void
    {
        $f = $this->field($id);
        [$valid, $errors] = $this->submit($f, ['description' => '   '], false);

        $this->assertFalse($valid);
        $this->assertSame(['Descrição é obrigatória.'], $errors);
        $this->assertNull($this->pending->take($f), 'a blank is never staged');
    }

    public function testModalAcceptsAndStagesDescriptionOnExistingField(): void
    {
        $f = $this->field(7);
        [$valid] = $this->submit($f, ['description' => '  Customer tier  '], false);

        $this->assertTrue($valid);
        $this->assertSame('Customer tier', $this->pending->take($f));
    }

    public function testPanelBlankDoesNotBlockExistingField(): void
    {
        [$valid] = $this->submit($this->field(7), ['description' => ''], true);

        $this->assertTrue($valid, 'the panel hidden input has no error spot: an existing field only fails in the modal');
    }

    public function testPanelBlankStillBlocksNewField(): void
    {
        [$valid, $errors] = $this->submit($this->field(null), ['description' => ''], true);

        $this->assertFalse($valid);
        $this->assertSame(['Descrição é obrigatória.'], $errors);
    }
}
