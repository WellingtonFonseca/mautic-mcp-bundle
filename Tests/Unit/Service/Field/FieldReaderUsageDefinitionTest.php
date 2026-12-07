<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Field;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\LeadBundle\Entity\LeadField;
use Mautic\LeadBundle\Entity\LeadFieldRepository;
use Mautic\LeadBundle\Entity\LeadList;
use Mautic\LeadBundle\Model\FieldModel;
use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldReader;
use PHPUnit\Framework\Attributes\Group;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionPending;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class FieldReaderUsageDefinitionTest extends TestCase
{
    private function field(int $id, string $alias, bool $fixed = false, int $order = 0): LeadField
    {
        $f = new LeadField();
        $f->setLabel(ucfirst($alias));
        $f->setAlias($alias);
        $f->setType('text');
        $f->setOrder($order ?: $id);
        $f->setIsFixed($fixed);
        (new \ReflectionProperty(LeadField::class, 'id'))->setValue($f, $id);

        return $f;
    }

    private function segment(int $id, string $name): LeadList
    {
        $s = new LeadList();
        $s->setName($name);
        (new \ReflectionProperty(LeadList::class, 'id'))->setValue($s, $id);

        return $s;
    }

    /**
     * @param LeadField[] $fields
     * @param LeadList[]  $segments
     * @param string[]    $granted
     */
    private function reader(array $fields, array $segments = [], array $granted = ['lead:fields:view', 'lead:lists:viewother']): FieldReader
    {
        $repo = $this->createMock(LeadFieldRepository::class);
        $repo->method('findBy')->willReturn($fields);
        $repo->method('findOneBy')->willReturnCallback(static function (array $c) use ($fields) {
            foreach ($fields as $f) {
                if ($f->getAlias() === $c['alias']) {
                    return $f;
                }
            }

            return null;
        });
        $model = $this->createMock(FieldModel::class);
        $model->method('getRepository')->willReturn($repo);
        $model->method('getFieldSegments')->willReturn($segments);
        $security = $this->createMock(CorePermissions::class);
        $security->method('isGranted')->willReturnCallback(static fn (string $p): bool => in_array($p, $granted, true));

        return new FieldReader($model, $security, $this->createMock(FieldDescriptionStore::class));
    }

    public function testUsageListsSegmentsThatUseTheField(): void
    {
        $r = $this->reader([$this->field(1, 'city')], [$this->segment(7, 'fields-usage · seg A'), $this->segment(9, 'fields-usage · seg B')])
            ->usage(['object' => 'contact', 'alias' => 'city']);

        $this->assertTrue($r['usedInSegment']);
        $this->assertSame(2, $r['segmentCount']);
        $this->assertSame([['id' => 7, 'name' => 'fields-usage · seg A'], ['id' => 9, 'name' => 'fields-usage · seg B']], $r['segments']);
        $this->assertFalse($r['segmentsHidden']);
    }

    public function testUsageOfUnusedFieldIsEmpty(): void
    {
        $r = $this->reader([$this->field(1, 'city')])->usage(['object' => 'contact', 'alias' => 'city']);

        $this->assertFalse($r['usedInSegment']);
        $this->assertSame(0, $r['segmentCount']);
        $this->assertSame([], $r['segments']);
    }

    public function testUsageHidesSegmentNamesWithoutViewOther(): void
    {
        $r = $this->reader([$this->field(1, 'city')], [$this->segment(7, 'secret segment')], ['lead:fields:view'])
            ->usage(['object' => 'contact', 'alias' => 'city']);

        $this->assertTrue($r['usedInSegment']);
        $this->assertSame(1, $r['segmentCount']);
        $this->assertSame([], $r['segments']);
        $this->assertTrue($r['segmentsHidden']);
        $this->assertStringNotContainsString('secret', (string) json_encode($r));
    }

    public function testUsageAndDefinitionNeedFieldsViewBeforeAnyLookup(): void
    {
        $model = $this->createMock(FieldModel::class);
        $model->expects($this->never())->method('getRepository');
        $model->expects($this->never())->method('getFieldSegments');
        $security = $this->createMock(CorePermissions::class);
        $security->method('isGranted')->willReturn(false);
        $reader = new FieldReader($model, $security, $this->createMock(FieldDescriptionStore::class));

        foreach ([fn () => $reader->usage(['object' => 'contact', 'alias' => 'city']), fn () => $reader->definition(['object' => 'contact'])] as $call) {
            try {
                $call();
                $this->fail('expected 403');
            } catch (FieldQueryException $e) {
                $this->assertSame(403, $e->getStatus());
            }
        }
    }

    public function testUsageUnknownAliasIs404AndBadArgsAre400(): void
    {
        $reader = $this->reader([$this->field(1, 'city')]);
        foreach ([[['object' => 'contact', 'alias' => 'nope'], 404], [['object' => 'contact', 'alias' => ' '], 400], [['object' => 'x', 'alias' => 'city'], 400]] as [$args, $code]) {
            try {
                $reader->usage($args);
                $this->fail('expected '.$code);
            } catch (FieldQueryException $e) {
                $this->assertSame($code, $e->getStatus());
            }
        }
    }

    public function testDefinitionVersionIsTheSameForAliasesInDifferentOrder(): void
    {
        $reader = $this->reader([$this->field(1, 'city'), $this->field(2, 'state')]);

        $a = $reader->definition(['object' => 'contact', 'aliases' => ['city', 'state']]);
        $b = $reader->definition(['object' => 'contact', 'aliases' => ['state', 'city']]);
        $dup = $reader->definition(['object' => 'contact', 'aliases' => ['state', 'city', 'state', ' city ']]);

        $this->assertSame($a['definitionVersion'], $b['definitionVersion']);
        $this->assertSame($a['fields'], $b['fields']);
        $this->assertSame($a['definitionVersion'], $dup['definitionVersion']);
        $this->assertSame(['city', 'state'], array_column($b['fields'], 'alias'));
    }

    public function testDefinitionVersionChangesWhenAFieldChanges(): void
    {
        $city = $this->field(1, 'city');
        $v1   = $this->reader([$city])->definition(['object' => 'contact'])['definitionVersion'];
        $other = $this->reader([$this->field(99, 'city', false, 1)])->definition(['object' => 'contact'])['definitionVersion'];
        $city->setLabel('Town');
        $v2 = $this->reader([$city])->definition(['object' => 'contact'])['definitionVersion'];

        $this->assertNotSame($v1, $v2);
        $this->assertSame($v1, $other, 'ids are excluded: same content gives the same version on another instance');
    }

    public function testDefinitionExportsOnlyNonFixedFieldsButExplicitAliasKeepsFixed(): void
    {
        $reader = $this->reader([$this->field(1, 'email', true), $this->field(2, 'city')]);

        $all = $reader->definition(['object' => 'contact']);
        $this->assertSame(['city'], array_column($all['fields'], 'alias'));
        $this->assertFalse($all['fields'][0]['isFixed']);

        $one = $reader->definition(['object' => 'contact', 'aliases' => ['email']]);
        $this->assertSame(1, $one['count']);
        $this->assertTrue($one['fields'][0]['isFixed']);
    }

    public function testDefinitionBadAliasesAre400AndUnknownIs404(): void
    {
        $reader = $this->reader([$this->field(1, 'city')]);
        foreach ([[['object' => 'contact', 'aliases' => 'city'], 400], [['object' => 'contact', 'aliases' => ['city', '']], 400], [['object' => 'contact', 'aliases' => [5]], 400], [['object' => 'contact', 'aliases' => ['city', 'nope']], 404]] as [$args, $code]) {
            try {
                $reader->definition($args);
                $this->fail('expected '.$code);
            } catch (FieldQueryException $e) {
                $this->assertSame($code, $e->getStatus());
            }
        }
    }
}
