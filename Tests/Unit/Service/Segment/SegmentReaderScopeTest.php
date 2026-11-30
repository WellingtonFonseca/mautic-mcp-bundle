<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Segment;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Mapping\ClassMetadata;
use Mautic\CampaignBundle\Entity\Campaign;
use Mautic\CampaignBundle\Model\CampaignModel;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\EmailBundle\Entity\Email;
use Mautic\EmailBundle\Model\EmailModel;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Entity\LeadList;
use Mautic\LeadBundle\Entity\ListLead;
use Mautic\LeadBundle\Model\LeadModel;
use Mautic\LeadBundle\Model\ListModel;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Exception\SegmentQueryException;
use MauticPlugin\MauticMcpBundle\Service\Segment\SegmentReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:CRITICO')]
class SegmentReaderScopeTest extends TestCase
{
    private const ME = 7;

    /** @var array<string, bool> */
    private array $grants = [];
    private Connection $conn;
    private ListModel $listModel;
    private LeadModel $leadModel;
    private CampaignModel $campaignModel;
    private EmailModel $emailModel;
    /** @var array<string, list<object>> */
    private array $records = [];
    /** @var list<array{\DateTime, \DateTime}> */
    private array $chartCalls = [];

    protected function setUp(): void
    {
        $this->conn = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->conn->executeStatement('CREATE TABLE leads (id INTEGER PRIMARY KEY, email TEXT, firstname TEXT, lastname TEXT, owner_id TEXT NULL, created_by TEXT NULL)'); // TEXT: SQLite compares COALESCE(...) with the string-bound parameter as text (MySQL coerces)
        $this->conn->executeStatement('CREATE TABLE lead_lists_leads (leadlist_id INTEGER, lead_id INTEGER, manually_added INTEGER DEFAULT 0, manually_removed INTEGER DEFAULT 0)');
        $this->listModel     = $this->createMock(ListModel::class);
        $this->leadModel     = $this->createMock(LeadModel::class);
        $this->campaignModel = $this->createMock(CampaignModel::class);
        $this->emailModel    = $this->createMock(EmailModel::class);
    }

    public function testSegmentContactsViewownFallsBackToCreatorWhenContactHasNoOwner(): void
    {
        $this->grants = ['lead:lists:viewother' => true, 'lead:leads:viewown' => true];
        $this->listModel->method('getEntity')->willReturn($this->segment(5, 99, true));
        $this->contact(1, 'mine-owner@example.test', ownerId: self::ME, createdBy: 99);
        $this->contact(2, 'mine-creator@example.test', ownerId: null, createdBy: self::ME);
        $this->contact(3, 'foreign-owner@example.test', ownerId: 99, createdBy: self::ME);
        $this->contact(4, 'foreign-creator@example.test', ownerId: null, createdBy: 99);
        foreach ([1, 2, 3, 4] as $id) {
            $this->conn->executeStatement('INSERT INTO lead_lists_leads (leadlist_id, lead_id) VALUES (5, ?)', [$id]);
        }

        $out = $this->reader()->contacts(5, []);

        $this->assertSame(2, $out['total']);
        $this->assertSame([1, 2], array_column($out['contacts'], 'id'));
    }

    public function testContactSegmentsViewownFallsBackToCreatorWhenContactHasNoOwner(): void
    {
        $this->grants = ['lead:leads:viewown' => true];
        $repo         = $this->createMock(\Mautic\LeadBundle\Entity\LeadListRepository::class);
        $repo->method('getLeadLists')->willReturn([['id' => 5, 'name' => 'seg', 'alias' => 'seg']]);
        $this->records[LeadList::class] = [];
        $this->repos                    = [LeadList::class => $repo];

        $this->leadModel->method('getEntity')->willReturnCallback(fn (int $id) => match ($id) {
            1       => $this->lead(1, owner: null, createdBy: self::ME),
            2       => $this->lead(2, owner: null, createdBy: 99),
            default => null,
        });

        $this->assertSame(1, $this->reader()->contactSegments(1)['count']);
        try {
            $this->reader()->contactSegments(2);
            $this->fail('A contact created by someone else must be hidden.');
        } catch (SegmentQueryException $e) {
            $this->assertSame(404, $e->getStatus());
        }
    }

    public function testUsageAsViewownHidesForeignRecordsButCanDeleteStillCountsAll(): void
    {
        $this->grants = [
            'lead:lists:viewother' => false, 'lead:lists:viewown' => true,
            'campaign:campaigns:viewown' => true, 'email:emails:viewown' => true,
        ];
        $this->listModel->method('getEntity')->willReturn($this->segment(5, self::ME, false));
        $this->campaignModel->method('getCampaignIdsWithDependenciesOnSegment')->willReturn([10, 11]);
        $this->emailModel->method('getEmailsIdsWithDependenciesOnSegment')->willReturn([20, 21]);
        $this->listModel->method('getSegmentsWithDependenciesOnSegment')->willReturn([
            $this->segment(30, self::ME, false), // own
            $this->segment(31, 99, true),        // global
            $this->segment(32, 99, false),       // private, foreign
        ]);
        $this->repos = [
            Campaign::class => $this->repoFinding([$this->named(Campaign::class, 10, 'own campaign', self::ME), $this->named(Campaign::class, 11, 'foreign campaign', 99)]),
            Email::class    => $this->repoFinding([$this->named(Email::class, 20, 'own email', self::ME), $this->named(Email::class, 21, 'foreign email', 99)]),
        ];

        $out = $this->reader()->usage(5);

        $this->assertSame([['id' => 10, 'name' => 'own campaign']], $out['campaigns']);
        $this->assertSame([['id' => 20, 'name' => 'own email']], $out['emails']);
        $this->assertSame([30, 31], array_column($out['segments'], 'id'));
        $this->assertFalse($out['canDelete'], 'dependent segments, including hidden ones, still block deletion');
    }

    public function testUsageWithoutCampaignPermissionListsNoCampaigns(): void
    {
        $this->grants = ['lead:lists:viewother' => true, 'email:emails:viewother' => true];
        $this->listModel->method('getEntity')->willReturn($this->segment(5, 1, true));
        $this->campaignModel->method('getCampaignIdsWithDependenciesOnSegment')->willReturn([10]);
        $this->emailModel->method('getEmailsIdsWithDependenciesOnSegment')->willReturn([20]);
        $this->listModel->method('getSegmentsWithDependenciesOnSegment')->willReturn([]);
        $this->repos = [Email::class => $this->repoFinding([$this->named(Email::class, 20, 'mail', 99)])];

        $out = $this->reader()->usage(5);

        $this->assertSame([], $out['campaigns']);
        $this->assertSame([['id' => 20, 'name' => 'mail']], $out['emails']);
        $this->assertTrue($out['canDelete']);
    }

    public function testStatsDefaultsToThirtyOneInclusiveDaysEndingToday(): void
    {
        $this->statsSetup();
        $out = $this->reader()->stats(5, []);

        $today = (new \DateTime('today', new \DateTimeZone('UTC')))->format('Y-m-d');
        $this->assertSame($today, $out['dateTo']);
        $this->assertSame((new \DateTime($today))->modify('-30 days')->format('Y-m-d'), $out['dateFrom']);
        $this->assertCount(31, $out['days']);
        $this->assertSame($out['dateFrom'], $out['days'][0]['date']);
        $this->assertSame($today, $out['days'][30]['date']);
    }

    public function testStatsAcceptsTheMaximumPeriodOf366Days(): void
    {
        $this->statsSetup();
        $out = $this->reader()->stats(5, ['dateFrom' => '2024-01-01', 'dateTo' => '2024-12-31']); // leap year: 366 days

        $this->assertCount(366, $out['days']);
    }

    public function testStatsRejectsA367DayPeriod(): void
    {
        $this->statsSetup();
        try {
            $this->reader()->stats(5, ['dateFrom' => '2024-01-01', 'dateTo' => '2025-01-01']);
            $this->fail('367 days must be rejected');
        } catch (SegmentQueryException $e) {
            $this->assertSame(400, $e->getStatus());
        }
    }

    public function testStatsRejectsFromAfterTo(): void
    {
        $this->statsSetup();
        try {
            $this->reader()->stats(5, ['dateFrom' => '2024-02-02', 'dateTo' => '2024-02-01']);
            $this->fail('from after to must be rejected');
        } catch (SegmentQueryException $e) {
            $this->assertSame(400, $e->getStatus());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badDates(): iterable
    {
        yield 'impossible day rolls over' => ['2025-02-31'];
        yield 'wrong format' => ['31/01/2025'];
        yield 'text' => ['yesterday'];
    }

    #[DataProvider('badDates')]
    public function testStatsRejectsInvalidDates(string $date): void
    {
        $this->statsSetup();
        foreach (['dateFrom', 'dateTo'] as $key) {
            try {
                $this->reader()->stats(5, [$key => $date]);
                $this->fail("{$key}={$date} must be rejected");
            } catch (SegmentQueryException $e) {
                $this->assertSame(400, $e->getStatus());
            }
        }
    }

    private function statsSetup(): void
    {
        $this->grants = ['lead:lists:viewother' => true];
        $this->listModel->method('getEntity')->willReturn($this->segment(5, 1, true));
        $this->listModel->method('getSegmentContactCountFromCache')->willReturn([5 => 3]);
        $this->listModel->method('getSegmentContactsLineChartData')->willReturnCallback(function ($unit, \DateTime $from, \DateTime $to): array {
            $labels = [];
            for ($d = (clone $from); $d->format('Y-m-d') <= $to->format('Y-m-d'); $d->modify('+1 day')) {
                $labels[] = $d->format('Y-m-d');
            }

            return ['labels' => $labels, 'datasets' => [['data' => array_fill(0, count($labels), 1)], ['data' => array_fill(0, count($labels), 0)], ['data' => array_fill(0, count($labels), 3)]]];
        });
    }

    /** @var array<class-string, EntityRepository> */
    private array $repos = [];

    private function reader(): SegmentReader
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($this->conn);
        $em->method('getRepository')->willReturnCallback(fn (string $c) => $this->repos[$c] ?? $this->createMock(EntityRepository::class));
        $em->method('getClassMetadata')->willReturnCallback(function (string $c): ClassMetadata {
            $meta = $this->createMock(ClassMetadata::class);
            $meta->method('getTableName')->willReturn(Lead::class === $c ? 'leads' : 'lead_lists_leads');

            return $meta;
        });

        $security = $this->createMock(CorePermissions::class);
        $security->method('isGranted')->willReturnCallback(fn ($p) => $this->grants[$p] ?? false);
        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn(self::ME);
        $helper = $this->createMock(UserHelper::class);
        $helper->method('getUser')->willReturn($user);

        return new SegmentReader($em, $this->listModel, $this->leadModel, $this->campaignModel, $this->emailModel, $security, $helper);
    }

    private function segment(int $id, int $createdBy, bool $global): LeadList
    {
        $s = new LeadList();
        (new \ReflectionProperty(LeadList::class, 'id'))->setValue($s, $id);
        $s->setName("segment {$id}");
        $s->setCreatedBy($createdBy);
        $s->setIsGlobal($global);

        return $s;
    }

    private function contact(int $id, string $email, ?int $ownerId, ?int $createdBy): void
    {
        $this->conn->executeStatement('INSERT INTO leads (id, email, firstname, lastname, owner_id, created_by) VALUES (?, ?, ?, ?, ?, ?)', [$id, $email, 'F', 'L', $ownerId, $createdBy]);
    }

    private function lead(int $id, ?int $owner, int $createdBy): Lead
    {
        $lead = $this->createMock(Lead::class);
        $lead->method('getOwner')->willReturn(null === $owner ? null : $this->createConfiguredMock(User::class, ['getId' => $owner]));
        $lead->method('getCreatedBy')->willReturn($createdBy);

        return $lead;
    }

    private function named(string $class, int $id, string $name, int $createdBy): object
    {
        $m = $this->createMock($class);
        $m->method('getId')->willReturn($id);
        $m->method('getName')->willReturn($name);
        $m->method('getCreatedBy')->willReturn($createdBy);

        return $m;
    }

    /**
     * @param list<object> $found
     */
    private function repoFinding(array $found): EntityRepository
    {
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('findBy')->willReturn($found);

        return $repo;
    }
}
