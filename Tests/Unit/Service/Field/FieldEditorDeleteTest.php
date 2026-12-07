<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Field;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Mautic\CoreBundle\Model\AuditLogModel;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\LeadBundle\Entity\LeadField;
use Mautic\LeadBundle\Entity\LeadFieldRepository;
use Mautic\LeadBundle\Entity\LeadList;
use Mautic\LeadBundle\Model\FieldModel;
use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Field\FieldsDeleteTool;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldEditor;
use PHPUnit\Framework\Attributes\Group;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionPending;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class FieldEditorDeleteTest extends TestCase
{
    /** @var FieldModel&\PHPUnit\Framework\MockObject\MockObject */
    private $model;
    /** @var Connection&\PHPUnit\Framework\MockObject\MockObject */
    private $conn;
    /** @var LeadList[] */
    private array $segments = [];

    private function editor(LeadField $field, bool $canNameSegments = true): FieldEditor
    {
        $repo = $this->createMock(LeadFieldRepository::class);
        $repo->method('findOneBy')->willReturnCallback(static fn (array $c) => $c['alias'] === $field->getAlias() ? $field : null);
        $this->model = $this->createMock(FieldModel::class);
        $this->model->method('getRepository')->willReturn($repo);
        $this->model->method('getFieldSegments')->willReturnCallback(fn (): array => $this->segments);
        $security = $this->createMock(CorePermissions::class);
        $security->method('isGranted')->willReturnCallback(static fn ($p): bool => 'lead:lists:viewother' === $p ? $canNameSegments : true);
        $this->conn = $this->createMock(Connection::class);
        $this->conn->method('quoteIdentifier')->willReturnCallback(static fn (string $s): string => '`'.$s.'`');
        $meta = $this->createMock(ClassMetadata::class);
        $meta->method('getTableName')->willReturn('leads');
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($this->conn);
        $em->method('getClassMetadata')->willReturn($meta);

        return new FieldEditor($this->model, $security, $this->createMock(ValidatorInterface::class), $this->createMock(AuditLogModel::class), $em, $this->createMock(FieldDescriptionStore::class), new FieldDescriptionPending());
    }

    private function field(string $alias = 'fieldeditordelete_f'): LeadField
    {
        $f = new LeadField();
        $f->setAlias($alias);
        $f->setLabel('Field delete');
        $f->setType('text');
        $f->setObject('lead');
        (new \ReflectionProperty(LeadField::class, 'id'))->setValue($f, 9);

        return $f;
    }

    private function segment(int $id, string $name): LeadList
    {
        $s = new LeadList();
        $s->setName($name);
        (new \ReflectionProperty(LeadList::class, 'id'))->setValue($s, $id);

        return $s;
    }

    public function testDryRunReportsRowsAndDeletesNothing(): void
    {
        $editor = $this->editor($this->field());
        $this->conn->method('fetchOne')->willReturn(4);
        $this->model->expects($this->never())->method('deleteEntity');

        $r = $editor->delete(['object' => 'contact', 'alias' => 'fieldeditordelete_f'], true);
        $this->assertTrue($r['deletable']);
        $this->assertFalse($r['applied']);
        $this->assertSame(4, $r['rowsWithValue']);
    }

    public function testRealDeleteWithConfirmAliasDeletesTheField(): void
    {
        $f      = $this->field();
        $editor = $this->editor($f);
        $this->conn->method('fetchOne')->willReturn(0);
        $this->model->expects($this->once())->method('deleteEntity')->with($f);

        $r = $editor->delete(['object' => 'contact', 'alias' => 'fieldeditordelete_f', 'confirmAlias' => 'fieldeditordelete_f'], false);
        $this->assertTrue($r['applied']);
    }

    public function testRealDeleteWithoutMatchingConfirmAliasIsRefused(): void
    {
        $editor = $this->editor($this->field());
        $this->conn->method('fetchOne')->willReturn(0);
        $this->model->expects($this->never())->method('deleteEntity');

        try {
            $editor->delete(['object' => 'contact', 'alias' => 'fieldeditordelete_f', 'confirmAlias' => 'other'], false);
            $this->fail('a wrong confirmAlias must refuse the delete');
        } catch (FieldQueryException $e) {
            $this->assertSame(422, $e->getStatus());
        }
    }

    public function testFieldUsedInSegmentIsNeverDeletable(): void
    {
        $editor = $this->editor($this->field());
        $this->conn->method('fetchOne')->willReturn(0);
        $this->segments = [$this->segment(3, 'Seg A')];
        $this->model->expects($this->never())->method('deleteEntity');

        $r = $editor->delete(['object' => 'contact', 'alias' => 'fieldeditordelete_f'], true);
        $this->assertFalse($r['deletable']);
        $this->assertSame('used_in_segment', $r['blockedBy'][0]['code']);
        $this->assertSame([['id' => 3, 'name' => 'Seg A']], $r['blockedBy'][0]['segments']);

        try {
            $editor->delete(['object' => 'contact', 'alias' => 'fieldeditordelete_f', 'confirmAlias' => 'fieldeditordelete_f'], false);
            $this->fail('a field used by a segment must be refused even with confirmAlias');
        } catch (FieldQueryException $e) {
            $this->assertSame(422, $e->getStatus());
        }
    }

    public function testSegmentNamesHiddenWithoutViewOtherPermission(): void
    {
        $editor = $this->editor($this->field(), false);
        $this->conn->method('fetchOne')->willReturn(0);
        $this->segments = [$this->segment(3, 'Seg A')];

        $r = $editor->delete(['object' => 'contact', 'alias' => 'fieldeditordelete_f'], true);
        $this->assertSame('used_in_segment', $r['blockedBy'][0]['code']);
        $this->assertSame(1, $r['blockedBy'][0]['segmentCount']);
        $this->assertSame([], $r['blockedBy'][0]['segments']);
    }

    public function testFixedUniqueAndPendingColumnAreBlocked(): void
    {
        $f = $this->field();
        $f->setIsFixed(true);
        $f->setIsUniqueIdentifer(true);
        $f->setColumnIsNotCreated();
        $editor = $this->editor($f);
        $this->conn->expects($this->never())->method('fetchOne');
        $this->model->expects($this->never())->method('deleteEntity');

        $r = $editor->delete(['object' => 'contact', 'alias' => 'fieldeditordelete_f'], true);
        $codes = array_column($r['blockedBy'], 'code');
        $this->assertContains('fixed', $codes);
        $this->assertContains('unique_identifier', $codes);
        $this->assertContains('column_pending', $codes);
        $this->assertNull($r['rowsWithValue']);
        $this->assertFalse($r['deletable']);
    }

    public function testFieldLockedByAnotherUserIsBlocked(): void
    {
        $editor = $this->editor($this->field());
        $this->conn->method('fetchOne')->willReturn(0);
        $this->model->method('isLocked')->willReturn(true);
        $this->model->expects($this->never())->method('deleteEntity');

        $r = $editor->delete(['object' => 'contact', 'alias' => 'fieldeditordelete_f'], true);
        $this->assertSame('locked', $r['blockedBy'][0]['code']);
    }

    public function testRowCountThatFailsReportsUnknown(): void
    {
        $editor = $this->editor($this->field());
        $this->conn->method('fetchOne')->willThrowException(new \RuntimeException('timeout'));

        $r = $editor->delete(['object' => 'contact', 'alias' => 'fieldeditordelete_f'], true);
        $this->assertSame('unknown', $r['rowsWithValue']);
        $this->assertTrue($r['deletable']);
    }

    public function testUnknownAliasIs404(): void
    {
        $editor = $this->editor($this->field());
        try {
            $editor->delete(['object' => 'contact', 'alias' => 'nope'], true);
            $this->fail('unknown alias must 404');
        } catch (FieldQueryException $e) {
            $this->assertSame(404, $e->getStatus());
        }
    }

    public function testToolDefaultsToDryRunAndRejectsNonBooleanDryRun(): void
    {
        $f      = $this->field();
        $editor = $this->editor($f);
        $this->conn->method('fetchOne')->willReturn(0);
        $this->model->expects($this->never())->method('deleteEntity');
        $tool = new FieldsDeleteTool($editor);

        $r = $tool->call(['object' => 'contact', 'alias' => 'fieldeditordelete_f']);
        $this->assertFalse($r['isError']);
        $this->assertFalse($r['structuredContent']['applied']);
        $this->assertTrue($tool->call(['object' => 'contact', 'alias' => 'fieldeditordelete_f', 'dryRun' => 'no'])['isError']);
        $this->assertTrue($tool->call(['object' => 'contact', 'alias' => 'x', 'dryRun' => false])['isError']);
    }
}
