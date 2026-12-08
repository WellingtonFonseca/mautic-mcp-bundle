<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Field;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Model\AuditLogModel;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\LeadBundle\Model\FieldModel;
use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldEditor;
use MauticPlugin\MauticMcpBundle\Service\Glossary\CustomObjectDescriptionWriter;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionPending;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class FieldEditorCustomObjectDescriptionTest extends TestCase
{
    /** @var CustomObjectDescriptionWriter&MockObject */
    private $writer;
    /** @var CorePermissions&MockObject */
    private $security;
    /** @var array<string, bool> permission => granted */
    private array $grants = [];

    private function editor(?CustomObjectDescriptionWriter $writer, bool $entityAccess = true): FieldEditor
    {
        $this->security = $this->createMock(CorePermissions::class);
        $this->security->method('isGranted')->willReturnCallback(fn (string $p): bool => $this->grants[$p] ?? false);
        $this->security->method('hasEntityAccess')->willReturn($entityAccess);

        return new FieldEditor(
            $this->createMock(FieldModel::class),
            $this->security,
            $this->createMock(ValidatorInterface::class),
            $this->createMock(AuditLogModel::class),
            $this->createMock(EntityManagerInterface::class),
            $this->createMock(FieldDescriptionStore::class),
            new FieldDescriptionPending(),
            $writer,
        );
    }

    private function writer(?array $object = ['id' => 3, 'createdBy' => 9], bool $fieldExists = true, string $current = 'old text'): CustomObjectDescriptionWriter
    {
        $this->writer = $this->createMock(CustomObjectDescriptionWriter::class);
        $this->writer->method('findObject')->willReturn($object);
        $this->writer->method('fieldExists')->willReturn($fieldExists);
        $this->writer->method('read')->willReturn($current);

        return $this->writer;
    }

    /** @return array<string, mixed> */
    private function args(array $over = []): array
    {
        return $over + ['object' => 'custom_object', 'customObject' => 'fecodescription_co', 'alias' => 'fecodescription_f', 'description' => 'FieldEditorCustomObjectDescriptionTest · new text'];
    }

    private function assertRefused(int $status, callable $run): void
    {
        try {
            $run();
            $this->fail('expected FieldQueryException '.$status);
        } catch (FieldQueryException $e) {
            $this->assertSame($status, $e->getStatus(), $e->getMessage());
        }
    }

    public function testPluginAbsentIs409EvenForUserWithoutAnyPermission(): void
    {
        $editor = $this->editor(null);
        $this->assertRefused(409, fn () => $editor->setDescription($this->args(), false));
    }

    public function testPluginAbsentIs409BeforeAnyPermissionIsAsked(): void
    {
        $editor = $this->editor(null);
        $this->security->expects($this->never())->method('isGranted');
        $this->security->expects($this->never())->method('hasEntityAccess');
        $this->assertRefused(409, fn () => $editor->setDescription($this->args(), true));
    }

    public function testNonAdminWithoutViewPermissionIs403(): void
    {
        $writer = $this->writer();
        $writer->expects($this->never())->method('write');
        $editor = $this->editor($writer);
        $this->assertRefused(403, fn () => $editor->setDescription($this->args(), false));
    }

    public function testViewButNoEditOnThatObjectIs403AndNothingIsWritten(): void
    {
        $this->grants = ['custom_objects:custom_objects:view' => true];
        $writer       = $this->writer();
        $writer->expects($this->never())->method('write');
        $editor = $this->editor($writer, false);
        $this->assertRefused(403, fn () => $editor->setDescription($this->args(), false));
    }

    public function testUnknownObjectIs404(): void
    {
        $this->grants = ['custom_objects:custom_objects:view' => true];
        $editor       = $this->editor($this->writer(null));
        $this->assertRefused(404, fn () => $editor->setDescription($this->args(), false));
    }

    public function testUnknownFieldIs404(): void
    {
        $this->grants = ['custom_objects:custom_objects:view' => true];
        $editor       = $this->editor($this->writer(['id' => 3, 'createdBy' => 9], false));
        $this->assertRefused(404, fn () => $editor->setDescription($this->args(), false));
    }

    #[DataProvider('badInput')]
    public function testBadInputIsRefused(array $over, int $status): void
    {
        $this->grants = ['custom_objects:custom_objects:view' => true];
        $writer       = $this->writer();
        $writer->expects($this->never())->method('write');
        $editor = $this->editor($writer);
        $this->assertRefused($status, fn () => $editor->setDescription($this->args($over), false));
    }

    /** @return iterable<string, array{array<string, mixed>, int}> */
    public static function badInput(): iterable
    {
        yield 'no customObject' => [['customObject' => ''], 400];
        yield 'no field alias' => [['alias' => ''], 400];
        yield 'empty description' => [['description' => '   '], 422];
        yield 'too long' => [['description' => str_repeat('x', 1001)], 422];
        yield 'not a string' => [['description' => 5], 422];
    }

    public function testDryRunReportsFromToAndWritesNothing(): void
    {
        $this->grants = ['custom_objects:custom_objects:view' => true];
        $writer       = $this->writer();
        $writer->expects($this->never())->method('write');
        $r = $this->editor($writer)->setDescription($this->args(['description' => '  trimmed  ']), true);

        $this->assertSame(['object' => 'custom_object', 'customObject' => 'fecodescription_co', 'alias' => 'fecodescription_f', 'dryRun' => true, 'applied' => false, 'from' => 'old text', 'to' => 'trimmed', 'unchanged' => false], $r);
    }

    public function testApplyWritesTrimmedTextForThatObjectAndField(): void
    {
        $this->grants = ['custom_objects:custom_objects:view' => true];
        $writer       = $this->writer();
        $writer->expects($this->once())->method('write')->with('fecodescription_co', 'fecodescription_f', 'trimmed');
        $r = $this->editor($writer)->setDescription($this->args(['description' => '  trimmed  ']), false);

        $this->assertTrue($r['applied']);
        $this->assertSame('trimmed', $r['to']);
    }

    public function testSameTextIsUnchangedAndNotWritten(): void
    {
        $this->grants = ['custom_objects:custom_objects:view' => true];
        $writer       = $this->writer(current: 'same');
        $writer->expects($this->never())->method('write');
        $r = $this->editor($writer)->setDescription($this->args(['description' => 'same']), false);

        $this->assertTrue($r['unchanged']);
        $this->assertFalse($r['applied']);
    }

    public function testAuditFailureDoesNotHideTheSavedDescription(): void
    {
        $this->grants = ['custom_objects:custom_objects:view' => true];
        $writer       = $this->writer();
        $writer->expects($this->once())->method('write');
        $audit = $this->createMock(AuditLogModel::class);
        $audit->method('writeToLog')->willThrowException(new \RuntimeException('audit down'));
        $editor = new FieldEditor($this->createMock(FieldModel::class), $this->security = $this->editorSecurity(), $this->createMock(ValidatorInterface::class), $audit, $this->createMock(EntityManagerInterface::class), $this->createMock(FieldDescriptionStore::class), new FieldDescriptionPending(), $writer);

        $this->assertTrue($editor->setDescription($this->args(), false)['applied']);
    }

    private function editorSecurity(): CorePermissions
    {
        $s = $this->createMock(CorePermissions::class);
        $s->method('isGranted')->willReturn(true);
        $s->method('hasEntityAccess')->willReturn(true);

        return $s;
    }
}
