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
use Mautic\LeadBundle\Model\FieldModel;
use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldEditor;
use PHPUnit\Framework\Attributes\Group;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionPending;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class FieldEditorTest extends TestCase
{
    /** @var FieldModel&\PHPUnit\Framework\MockObject\MockObject */
    private $model;
    /** @var EntityManagerInterface&\PHPUnit\Framework\MockObject\MockObject */
    private $em;
    /** @var Connection&\PHPUnit\Framework\MockObject\MockObject */
    private $conn;
    /** Stored description every field has unless a test sets another (null/'' = none stored). */
    private ?string $stored = 'Stored meaning';
    private FieldDescriptionPending $pending;

    /**
     * @param LeadField[] $existing
     */
    private function editor(array $existing): FieldEditor
    {
        $repo = $this->createMock(LeadFieldRepository::class);
        $repo->method('findOneBy')->willReturnCallback(static function (array $c) use ($existing) {
            foreach ($existing as $f) {
                if ($f->getAlias() === $c['alias']) {
                    return $f;
                }
            }

            return null;
        });
        $this->model = $this->createMock(FieldModel::class);
        $this->model->method('getRepository')->willReturn($repo);
        $security = $this->createMock(CorePermissions::class);
        $security->method('isGranted')->willReturn(true);
        $validator = $this->createMock(ValidatorInterface::class);
        $validator->method('validate')->willReturn(new ConstraintViolationList());
        $this->conn = $this->createMock(Connection::class);
        $this->conn->method('quoteIdentifier')->willReturnCallback(static fn (string $s): string => '`'.$s.'`');
        $meta = $this->createMock(ClassMetadata::class);
        $meta->method('getTableName')->willReturn('leads');
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->em->method('getConnection')->willReturn($this->conn);
        $this->em->method('getClassMetadata')->willReturn($meta);

        $descriptions = $this->createMock(FieldDescriptionStore::class);
        $descriptions->method('get')->willReturnCallback(fn (): ?string => $this->stored);
        $this->pending = new FieldDescriptionPending();

        return new FieldEditor($this->model, $security, $validator, $this->createMock(AuditLogModel::class), $this->em, $descriptions, $this->pending);
    }

    private function field(string $alias, string $type, int $order = 0, int $id = 0, array $props = []): LeadField
    {
        $f = new LeadField();
        $f->setAlias($alias);
        $f->setType($type);
        $f->setObject('lead');
        $f->setOrder($order);
        $f->setProperties($props);
        if ($id) {
            (new \ReflectionProperty(LeadField::class, 'id'))->setValue($f, $id);
        }

        return $f;
    }

    public function testLegacyPipeOptionStillHeldByContactsCannotBeRemoved(): void
    {
        // legacy storage 'a|b|c': removing "c" must be seen as a removal and refused because a contact holds it
        $f = $this->field('fieldeditor_legacy', 'select', 1, 1, ['list' => 'a|b|c']);
        $editor = $this->editor([$f]);
        $this->conn->method('fetchOne')->willReturn(1);
        $this->model->expects($this->never())->method('saveEntity');

        try {
            $editor->edit(['object' => 'contact', 'alias' => 'fieldeditor_legacy', 'changes' => ['options' => ['a', 'b']]], false);
            $this->fail('removal of an option in use must be refused');
        } catch (FieldQueryException $e) {
            $this->assertSame(422, $e->getStatus());
            $this->assertStringContainsString('"c"', $e->getMessage());
        }
    }

    public function testLegacyPipeOptionUnusedCanBeRemoved(): void
    {
        $f = $this->field('fieldeditor_legacy', 'select', 1, 1, ['list' => 'a|b|c']);
        $editor = $this->editor([$f]);
        $this->conn->method('fetchOne')->willReturn(false);
        $this->model->expects($this->once())->method('saveEntity');

        $r = $editor->edit(['object' => 'contact', 'alias' => 'fieldeditor_legacy', 'changes' => ['options' => ['a', 'b']]], false);
        $this->assertTrue($r['applied']);
        $this->assertSame([['label' => 'a', 'value' => 'a'], ['label' => 'b', 'value' => 'b']], $f->getProperties()['list']);
    }

    public function testRaisedCharLengthLimitDoesNotScanRows(): void
    {
        $f = $this->field('fieldeditor_len', 'text', 1, 1);
        $f->setCharLengthLimit(50);
        $editor = $this->editor([$f]);
        $this->conn->expects($this->never())->method('fetchAssociative');
        $this->conn->method('fetchOne')->willReturn(7);

        $r = $editor->edit(['object' => 'contact', 'alias' => 'fieldeditor_len', 'changes' => ['charLengthLimit' => 100]], true);
        $this->assertSame(100, $r['changes']['charLengthLimit']['to']);
    }

    public function testLoweredCharLengthLimitBelowLongestValueIsRefused(): void
    {
        $f = $this->field('fieldeditor_len', 'text', 1, 1);
        $f->setCharLengthLimit(100);
        $editor = $this->editor([$f]);
        $this->conn->method('fetchAssociative')->willReturn(['m' => 80, 'n' => 3]);

        try {
            $editor->edit(['object' => 'contact', 'alias' => 'fieldeditor_len', 'changes' => ['charLengthLimit' => 50]], false);
            $this->fail('a limit below the longest stored value must be refused');
        } catch (FieldQueryException $e) {
            $this->assertSame(422, $e->getStatus());
        }
    }

    public function testAffectedRowsIsNullWhenNoChangeNeedsACount(): void
    {
        $f = $this->field('fieldeditor_lbl', 'text', 1, 1);
        $editor = $this->editor([$f]);
        $this->conn->expects($this->never())->method('fetchOne');

        $r = $editor->edit(['object' => 'contact', 'alias' => 'fieldeditor_lbl', 'changes' => ['label' => 'New label']], true);
        $this->assertNull($r['affectedRows']);
    }

    public function testAffectedRowsIsCountedWhenAConstraintChanges(): void
    {
        $f = $this->field('fieldeditor_lbl', 'text', 1, 1);
        $editor = $this->editor([$f]);
        $this->conn->method('fetchOne')->willReturn('12');

        $r = $editor->edit(['object' => 'contact', 'alias' => 'fieldeditor_lbl', 'changes' => ['required' => true]], true);
        $this->assertSame(12, $r['affectedRows']);
    }

    /** @return array<string, array{mixed}> */
    public static function badDescriptions(): array
    {
        return ['whitespace only' => ['   '], 'empty' => [''], 'over 1000 chars' => [str_repeat('a', 1001)], 'not a string' => [42]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badDescriptions')]
    public function testInvalidDescriptionIsRefusedAndStoredOneKept(mixed $bad): void
    {
        $f      = $this->field('fieldeditor_desc', 'text', 1, 1);
        $editor = $this->editor([$f]);
        $this->model->expects($this->never())->method('saveEntity');

        try {
            $editor->edit(['object' => 'contact', 'alias' => 'fieldeditor_desc', 'changes' => ['description' => $bad]], false);
            $this->fail('an invalid description must be refused');
        } catch (FieldQueryException $e) {
            $this->assertSame(422, $e->getStatus());
        }
        $this->assertNull($this->pending->take($f));
    }

    public function testEditWithoutDescriptionKeyAndNoneStoredIsRefused(): void
    {
        $this->stored = null;
        $f            = $this->field('fieldeditor_desc', 'text', 1, 1);
        $editor       = $this->editor([$f]);
        $this->model->expects($this->never())->method('saveEntity');

        try {
            $editor->edit(['object' => 'contact', 'alias' => 'fieldeditor_desc', 'changes' => ['label' => 'New label']], false);
            $this->fail('no stored description and none sent must be refused');
        } catch (FieldQueryException $e) {
            $this->assertSame(422, $e->getStatus());
        }
    }

    public function testEditWithoutDescriptionKeyKeepsTheStoredOne(): void
    {
        $f      = $this->field('fieldeditor_desc', 'text', 1, 1);
        $editor = $this->editor([$f]);

        $editor->edit(['object' => 'contact', 'alias' => 'fieldeditor_desc', 'changes' => ['label' => 'New label']], false);

        $this->assertSame('New label', $f->getLabel());
        $this->assertNull($this->pending->take($f), 'nothing is staged, so the stored description stays');
    }

    public function testValidDescriptionIsTrimmedAndStaged(): void
    {
        $f      = $this->field('fieldeditor_desc', 'text', 1, 1);
        $editor = $this->editor([$f]);

        $editor->edit(['object' => 'contact', 'alias' => 'fieldeditor_desc', 'changes' => ['description' => '  Customer tier  ']], false);

        $this->assertSame('Customer tier', $this->pending->take($f));
    }

    public function testReorderRefusesFieldsSharingAnOrderSlot(): void
    {
        $a = $this->field('fieldeditor_a', 'text', 5, 1);
        $b = $this->field('fieldeditor_b', 'text', 5, 2);
        $editor = $this->editor([$a, $b]);
        $this->em->expects($this->never())->method('flush');

        try {
            $editor->reorder(['object' => 'contact', 'aliases' => ['fieldeditor_b', 'fieldeditor_a']], false);
            $this->fail('ambiguous order must be refused');
        } catch (FieldQueryException $e) {
            $this->assertSame(422, $e->getStatus());
        }
        $this->assertSame(5, $a->getOrder());
        $this->assertSame(5, $b->getOrder());
    }

    public function testReorderSwapsSlotsAndKeepsThemUnique(): void
    {
        $a = $this->field('fieldeditor_a', 'text', 3, 1);
        $b = $this->field('fieldeditor_b', 'text', 9, 2);
        $editor = $this->editor([$a, $b]);
        $this->em->expects($this->once())->method('flush');

        $r = $editor->reorder(['object' => 'contact', 'aliases' => ['fieldeditor_b', 'fieldeditor_a']], false);
        $this->assertTrue($r['applied']);
        $this->assertSame(3, $b->getOrder());
        $this->assertSame(9, $a->getOrder());
    }
}
