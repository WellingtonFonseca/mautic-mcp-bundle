<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Field;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Model\AuditLogModel;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\LeadBundle\Entity\LeadField;
use Mautic\LeadBundle\Entity\LeadFieldRepository;
use Mautic\LeadBundle\Model\FieldModel;
use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Field\FieldsApplyDefinitionTool;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\Field\FieldsCreateTool;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldWriter;
use PHPUnit\Framework\Attributes\Group;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionPending;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class FieldWriterTest extends TestCase
{
    /** @var FieldModel&\PHPUnit\Framework\MockObject\MockObject */
    private $model;
    /** @var AuditLogModel&\PHPUnit\Framework\MockObject\MockObject */
    private $audit;
    /** @var EntityManagerInterface&\PHPUnit\Framework\MockObject\MockObject */
    private $em;
    /** @var FieldDescriptionStore&\PHPUnit\Framework\MockObject\MockObject */
    private $store;

    /**
     * @param LeadField[] $existing
     */
    private function writer(bool $granted = true, array $existing = [], bool $emOpen = true): FieldWriter
    {
        $repo = $this->createMock(LeadFieldRepository::class);
        $repo->method('findBy')->willReturn($existing);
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
        $this->model->method('setFieldProperties')->willReturn(true);
        $security = $this->createMock(CorePermissions::class);
        $security->method('isGranted')->with('lead:fields:full')->willReturn($granted);
        $validator = $this->createMock(ValidatorInterface::class);
        $validator->method('validate')->willReturn(new ConstraintViolationList());
        $translator = $this->createMock(TranslatorInterface::class);
        $this->audit = $this->createMock(AuditLogModel::class);
        $this->em    = $this->createMock(EntityManagerInterface::class);
        $this->em->method('isOpen')->willReturn($emOpen);

        return new FieldWriter($this->model, $security, $validator, $translator, $this->audit, $this->em, new FieldDescriptionPending(), $this->store = $this->createMock(FieldDescriptionStore::class));
    }

    private function existing(string $alias, string $type, string $object = 'lead'): LeadField
    {
        $f = new LeadField();
        $f->setAlias($alias);
        $f->setType($type);
        $f->setObject($object);

        return $f;
    }

    /**
     * @param string[] $aliases
     *
     * @return array<string, mixed>
     */
    private function args(array $aliases, string $object = 'contact'): array
    {
        return ['object' => $object, 'definition' => ['fields' => array_map(static fn (string $a) => ['alias' => $a, 'label' => 'L '.$a, 'type' => 'text', 'description' => 'What '.$a.' means'], $aliases)]];
    }

    public function testDryRunReportsCreatedAndSavesNothing(): void
    {
        $writer = $this->writer();
        $this->model->expects($this->never())->method('saveEntity');
        $this->audit->expects($this->never())->method('writeToLog');

        $r = $writer->apply($this->args(['wr_new']), true);

        $this->assertTrue($r['dryRun']);
        $this->assertSame(['wr_new'], array_column($r['created'], 'alias'));
    }

    public function testRealRunSavesAndWritesAudit(): void
    {
        $writer = $this->writer();
        $this->model->expects($this->once())->method('saveEntity');
        $this->audit->expects($this->once())->method('writeToLog');

        $r = $writer->apply($this->args(['wr_new']), false);

        $this->assertSame(['wr_new'], array_column($r['created'], 'alias'));
        $this->assertSame([], $r['notApplied']);
    }

    /** @return array<string, array{mixed}> */
    public static function badDescriptions(): array
    {
        return ['missing' => [null], 'whitespace only' => ['   '], 'over 1000 chars' => [str_repeat('a', 1001)]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badDescriptions')]
    public function testCreateWithoutAValidDescriptionIsNotApplied(mixed $bad): void
    {
        $writer = $this->writer();
        $this->model->expects($this->never())->method('saveEntity');
        $args = $this->args(['wr_new']);
        if (null === $bad) {
            unset($args['definition']['fields'][0]['description']);
        } else {
            $args['definition']['fields'][0]['description'] = $bad;
        }

        if (null === $bad || '' === trim((string) $bad)) {
            // D8: a new field without a description refuses the WHOLE apply
            $this->expectException(FieldQueryException::class);
            $writer->apply($args, false);

            return;
        }

        $r = $writer->apply($args, false);

        $this->assertSame([], $r['created']);
        $this->assertStringContainsString('description', json_encode($r));
    }

    public function testExistingAliasIsNeverChangedAndCollisionsAreRefused(): void
    {
        $writer = $this->writer(true, [$this->existing('same', 'text'), $this->existing('typed', 'number'), $this->existing('other', 'text', 'company')]);
        $this->model->expects($this->once())->method('saveEntity');

        $r = $writer->apply($this->args(['same', 'typed', 'other', 'Bad Alias', 'dup', 'dup']), false);

        $this->assertSame(['same'], $r['unchanged']);
        $this->assertSame('typed', $r['typeMismatches'][0]['alias']);
        $this->assertSame(['other', 'Bad Alias', 'dup'], array_column($r['aliasCollisions'], 'alias'));
        $this->assertSame(['dup'], array_column($r['created'], 'alias'), 'only the first dup is created');
    }

    public function testOverlongDescriptionOnExistingFieldIsInvalidAndNeverStored(): void
    {
        $long = str_repeat('x', 1001);
        $writer = $this->writer(true, [$this->existing('same', 'text')]);
        $this->store->method('get')->willReturn('');
        $this->store->expects($this->never())->method('upsert');

        $args = $this->args(['same']);
        $args['definition']['fields'][0]['description'] = $long;
        $r = $writer->apply($args, false);

        $this->assertSame(['same'], array_column($r['invalid'], 'alias'));
        $this->assertSame([], $r['descriptionCopied']);
    }

    public function testOverlongDescriptionOverrideOnExistingFieldIsInvalidAndNeverStored(): void
    {
        $writer = $this->writer(true, [$this->existing('same', 'text')]);
        $this->store->method('get')->willReturn('');
        $this->store->expects($this->never())->method('upsert');

        $args = $this->args(['same']);
        unset($args['definition']['fields'][0]['description']);
        $args['descriptions'] = ['same' => str_repeat('y', 1001)];
        $r = $writer->apply($args, false);

        $this->assertSame(['same'], array_column($r['invalid'], 'alias'));
        $this->assertSame([], $r['descriptionCopied']);
    }

    public function testDescriptionAtLimitOnExistingFieldIsCopiedWhenEmpty(): void
    {
        $writer = $this->writer(true, [$this->existing('same', 'text')]);
        $this->store->method('get')->willReturn('');
        $this->store->expects($this->once())->method('upsert');

        $args = $this->args(['same']);
        $args['definition']['fields'][0]['description'] = str_repeat('z', 1000);
        $r = $writer->apply($args, false);

        $this->assertSame([], $r['invalid']);
        $this->assertSame(['same'], $r['descriptionCopied']);
    }

    public function testWithoutPermissionNothingHappens(): void
    {
        $writer = $this->writer(false);
        $this->model->expects($this->never())->method('saveEntity');
        try {
            $writer->apply($this->args(['x']), false);
            $this->fail('expected 403');
        } catch (FieldQueryException $e) {
            $this->assertSame(403, $e->getStatus());
        }
    }

    public function testDbFailureMidListClosesEmAndReportsCreatedPlusNotApplied(): void
    {
        $writer = $this->writer(true, [], false);
        $calls  = 0;
        $this->model->method('saveEntity')->willReturnCallback(static function () use (&$calls) {
            if (2 === ++$calls) {
                throw new \RuntimeException('SQLSTATE boom');
            }
        });

        $r = $writer->apply($this->args(['wr_a', 'wr_b', 'wr_c', 'wr_d']), false);

        $this->assertSame(2, $calls, 'nothing is saved after the EntityManager closed');
        $this->assertSame(['wr_a'], array_column($r['created'], 'alias'));
        $this->assertSame(['wr_b', 'wr_c', 'wr_d'], $r['notApplied']);
        $this->assertSame('wr_b', $r['invalid'][0]['alias']);
        $this->assertStringContainsString('SQLSTATE boom', $r['invalid'][0]['error']);
    }

    public function testAuditFailureDoesNotLoseTheReport(): void
    {
        $writer = $this->writer();
        $this->audit->method('writeToLog')->willThrowException(new \RuntimeException('EntityManager is closed'));

        $r = $writer->apply($this->args(['wr_new']), false);

        $this->assertSame(['wr_new'], array_column($r['created'], 'alias'));
    }

    public function testToolsDefaultToDryRunAndRejectNonBoolean(): void
    {
        $writer = $this->writer();
        $this->model->expects($this->never())->method('saveEntity');

        $create = (new FieldsCreateTool($writer))->call(['object' => 'contact', 'alias' => 'wr_one', 'label' => 'One', 'type' => 'text', 'description' => 'One means one']);
        $apply  = (new FieldsApplyDefinitionTool($writer))->call($this->args(['wr_two']));
        $bad    = (new FieldsCreateTool($writer))->call(['object' => 'contact', 'alias' => 'wr_one', 'label' => 'One', 'type' => 'text', 'description' => 'One means one', 'dryRun' => 'no']);

        $this->assertTrue($create['structuredContent']['dryRun']);
        $this->assertSame('wr_one', $create['structuredContent']['created'][0]['alias']);
        $this->assertTrue($apply['structuredContent']['dryRun']);
        $this->assertTrue($bad['isError']);
    }
}
