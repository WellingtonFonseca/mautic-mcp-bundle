<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Field;

use Mautic\LeadBundle\Entity\LeadFieldRepository;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\LeadBundle\Entity\LeadField;
use Mautic\LeadBundle\Model\FieldModel;
use MauticPlugin\MauticMcpBundle\Exception\FieldQueryException;
use MauticPlugin\MauticMcpBundle\Service\Field\FieldReader;
use PHPUnit\Framework\Attributes\Group;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionPending;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:FLUXO')]
class FieldReaderTest extends TestCase
{
    private function field(int $id, string $label, string $alias, bool $published = true, bool $pending = false): LeadField
    {
        $f = new LeadField();
        $f->setLabel($label);
        $f->setAlias($alias);
        $f->setType('select');
        $f->setIsPublished($published);
        $f->setOrder($id);
        $f->setProperties(['list' => [['label' => 'A', 'value' => 'a']]]);
        if ($pending) {
            $f->setColumnIsNotCreated();
        }
        (new \ReflectionProperty(LeadField::class, 'id'))->setValue($f, $id);

        return $f;
    }

    /**
     * @param LeadField[] $fields
     */
    private function reader(bool $granted, array $fields = [], bool $used = false, ?LeadFieldRepository &$repo = null): FieldReader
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
        $model->method('isUsedField')->willReturn($used);
        $security = $this->createMock(CorePermissions::class);
        $security->method('isGranted')->with('lead:fields:view')->willReturn($granted);

        return new FieldReader($model, $security, $this->createMock(FieldDescriptionStore::class));
    }

    public function testWithoutPermissionNothingIsLookedUp(): void
    {
        $model = $this->createMock(FieldModel::class);
        $model->expects($this->never())->method('getRepository');
        $security = $this->createMock(CorePermissions::class);
        $security->method('isGranted')->willReturn(false);
        $reader = new FieldReader($model, $security, $this->createMock(FieldDescriptionStore::class));

        foreach ([fn () => $reader->list(['object' => 'contact']), fn () => $reader->get(['object' => 'contact', 'alias' => 'x'])] as $call) {
            try {
                $call();
                $this->fail('expected 403');
            } catch (FieldQueryException $e) {
                $this->assertSame(403, $e->getStatus());
            }
        }
    }

    public function testListFiltersBySearchAndPublishedAndReportsColumnPending(): void
    {
        $reader = $this->reader(true, [
            $this->field(1, 'Birth Date', 'birth_date'),
            $this->field(2, 'Old thing', 'old_thing', false, true),
            $this->field(3, 'City', 'city'),
        ]);

        $all = $reader->list(['object' => 'contact']);
        $this->assertSame(3, $all['count']);
        $this->assertTrue($all['fields'][1]['columnPending']);
        $this->assertFalse($all['fields'][0]['columnPending']);

        $this->assertSame(2, $reader->list(['object' => 'contact', 'publishedOnly' => true])['count']);
        $found = $reader->list(['object' => 'contact', 'search' => ' BIRTH ']);
        $this->assertSame(['birth_date'], array_column($found['fields'], 'alias'));
        $this->assertSame(0, $reader->list(['object' => 'company', 'search' => 'zzz'])['count']);
    }

    public function testListQueriesTheObjectOfTheArgument(): void
    {
        $repo = null;
        $reader = $this->reader(true, [], false, $repo);
        $repo->expects($this->exactly(2))->method('findBy')->willReturnCallback(function (array $c) {
            static $seen = [];
            $seen[] = $c['object'];
            $this->assertContains($c['object'], ['lead', 'company']);

            return [];
        });
        $reader->list(['object' => 'contact']);
        $reader->list(['object' => 'company']);
    }

    public function testGetReturnsDetailAndUsedInSegment(): void
    {
        $reader = $this->reader(true, [$this->field(1, 'Plan', 'plan')], true);

        $r = $reader->get(['object' => 'contact', 'alias' => 'plan']);

        $this->assertSame('plan', $r['field']['alias']);
        $this->assertTrue($r['field']['usedInSegment']);
        $this->assertSame('a', $r['field']['properties']['list'][0]['value']);
        $this->assertArrayHasKey('defaultValue', $r['field']);
    }

    public function testGetUnknownAliasIs404AndBadArgsAre400(): void
    {
        $reader = $this->reader(true, [$this->field(1, 'Plan', 'plan')]);
        $cases  = [
            [['object' => 'contact', 'alias' => 'nope'], 404],
            [['object' => 'contact', 'alias' => '  '], 400],
            [['object' => 'contact'], 400],
            [['object' => 'lead', 'alias' => 'plan'], 400],
            [['alias' => 'plan'], 400],
        ];
        foreach ($cases as [$args, $code]) {
            try {
                $reader->get($args);
                $this->fail('expected '.$code);
            } catch (FieldQueryException $e) {
                $this->assertSame($code, $e->getStatus());
            }
        }
        $this->expectException(FieldQueryException::class);
        $reader->list(['object' => 'contact', 'search' => 5]);
    }
}
