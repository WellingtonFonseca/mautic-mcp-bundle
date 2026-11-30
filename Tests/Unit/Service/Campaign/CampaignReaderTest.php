<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Service\Campaign;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Mautic\CampaignBundle\Entity\Campaign;
use Mautic\CampaignBundle\Entity\Event;
use Mautic\CampaignBundle\Entity\FailedLeadEventLog;
use Mautic\CampaignBundle\Entity\Lead as CampaignLead;
use Mautic\CampaignBundle\Entity\LeadEventLog;
use Mautic\CategoryBundle\Entity\Category;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\FormBundle\Entity\Form;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Entity\LeadList;
use Mautic\LeadBundle\Model\LeadModel;
use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Exception\SegmentQueryException;
use MauticPlugin\MauticMcpBundle\Service\Campaign\CampaignReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:CRITICO')]
class CampaignReaderTest extends TestCase
{
    private const ME = 7;

    /** @var array<string, bool> */
    private array $grants = [];
    private Connection $conn;
    /** @var array<int, Lead> */
    private array $leads = [];

    protected function setUp(): void
    {
        $this->conn = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        foreach ([
            'CREATE TABLE campaigns (id INTEGER PRIMARY KEY, name TEXT, description TEXT NULL, is_published INTEGER DEFAULT 1, publish_up TEXT NULL, publish_down TEXT NULL, date_added TEXT NULL, date_modified TEXT NULL, created_by TEXT NULL, deleted TEXT NULL, category_id INTEGER NULL, allow_restart INTEGER DEFAULT 0)',
            'CREATE TABLE categories (id INTEGER PRIMARY KEY, title TEXT)',
            'CREATE TABLE campaign_events (id INTEGER PRIMARY KEY, campaign_id INTEGER, name TEXT, type TEXT, event_type TEXT, parent_id INTEGER NULL, decision_path TEXT NULL, deleted TEXT NULL, trigger_mode TEXT NULL, trigger_date TEXT NULL, trigger_interval INTEGER NULL, trigger_interval_unit TEXT NULL)',
            'CREATE TABLE campaign_leads (campaign_id INTEGER, lead_id INTEGER, manually_removed INTEGER DEFAULT 0, manually_added INTEGER DEFAULT 0, date_added TEXT NULL)',
            'CREATE TABLE campaign_lead_event_log (id INTEGER PRIMARY KEY, event_id INTEGER, lead_id INTEGER, campaign_id INTEGER, is_scheduled INTEGER DEFAULT 0, date_triggered TEXT NULL, trigger_date TEXT NULL, non_action_path_taken INTEGER DEFAULT 0)',
            'CREATE TABLE campaign_lead_event_failed_log (log_id INTEGER, date_added TEXT)',
            'CREATE TABLE leads (id INTEGER PRIMARY KEY, email TEXT, firstname TEXT, lastname TEXT, owner_id TEXT NULL, created_by TEXT NULL)',
            'CREATE TABLE lead_lists (id INTEGER PRIMARY KEY, name TEXT)',
            'CREATE TABLE forms (id INTEGER PRIMARY KEY, name TEXT)',
            'CREATE TABLE campaign_leadlist_xref (campaign_id INTEGER, leadlist_id INTEGER)',
            'CREATE TABLE campaign_form_xref (campaign_id INTEGER, form_id INTEGER)',
        ] as $sql) {
            $this->conn->executeStatement($sql);
        }
    }

    public function testOverviewListsCampaignsWithCountsAndHidesDeleted(): void
    {
        $this->grants = ['campaign:campaigns:viewother' => true];
        $this->campaign(1, 'campaign-reader · alpha', 99);
        $this->campaign(2, 'campaign-reader · beta', 99, published: 0);
        $this->campaign(3, 'campaign-reader · gone', 99, deleted: '2026-01-01 00:00:00');
        $this->conn->executeStatement('INSERT INTO campaign_leads (campaign_id, lead_id, manually_removed) VALUES (1,10,0),(1,11,0),(1,12,1)');

        $out = $this->reader()->overview([]);

        $this->assertSame(2, $out['total']);
        $this->assertSame(['campaign-reader · alpha', 'campaign-reader · beta'], array_column($out['campaigns'], 'name'));
        $this->assertSame(2, $out['campaigns'][0]['contactCount'], 'removed members are not counted');
        $this->assertSame([1], array_column($this->reader()->overview(['publishedOnly' => 'true'])['campaigns'], 'id'));
        $this->assertSame([2], array_column($this->reader()->overview(['search' => 'bet'])['campaigns'], 'id'));
    }

    public function testOverviewViewownOnlyShowsCampaignsCreatedByTheUser(): void
    {
        $this->grants = ['campaign:campaigns:viewown' => true];
        $this->campaign(1, 'campaign-reader · mine', self::ME);
        $this->campaign(2, 'campaign-reader · theirs', 99);

        $this->assertSame([1], array_column($this->reader()->overview([])['campaigns'], 'id'));
        $this->assertSame(1, $this->reader()->overview([])['total']);
    }

    public function testNoViewPermissionIs403(): void
    {
        $this->grants = [];
        $this->campaign(1, 'campaign-reader · x', 99);

        foreach ([
            fn () => $this->reader()->overview([]),
            fn () => $this->reader()->get(1),
            fn () => $this->reader()->stats(1, []),
            fn () => $this->reader()->contacts(1, []),
            fn () => $this->reader()->contactEvents(1, []),
        ] as $call) {
            $this->assertError(403, $call);
        }
    }

    public function testGetOfOthersCampaignWithViewownIs404AndUnknownIs404(): void
    {
        $this->grants = ['campaign:campaigns:viewown' => true];
        $this->campaign(2, 'campaign-reader · theirs', 99);

        $this->assertError(404, fn () => $this->reader()->get(2));
        $this->assertError(404, fn () => $this->reader()->get(12345));
    }

    public function testGetReturnsEventsSegmentsAndForms(): void
    {
        $this->grants = ['campaign:campaigns:viewother' => true];
        $this->campaign(1, 'campaign-reader · full', 99);
        $this->conn->executeStatement("INSERT INTO categories VALUES (1, 'campaign-reader cat')");
        $this->conn->executeStatement('UPDATE campaigns SET category_id = 1 WHERE id = 1');
        $this->event(1, 1, 'e-start', 'form.submit', 'decision', null);
        $this->event(2, 1, 'e-mail', 'email.send', 'action', 1, trigger: ['interval', null, 3, 'd']);
        $this->event(3, 1, 'e-gone', 'email.send', 'action', 1, deleted: '2026-01-01');
        $this->conn->executeStatement("INSERT INTO lead_lists VALUES (4, 'campaign-reader seg')");
        $this->conn->executeStatement('INSERT INTO campaign_leadlist_xref VALUES (1, 4)');
        $this->conn->executeStatement("INSERT INTO forms VALUES (6, 'campaign-reader form')");
        $this->conn->executeStatement('INSERT INTO campaign_form_xref VALUES (1, 6)');

        $c = $this->reader()->get(1)['campaign'];

        $this->assertSame('campaign-reader cat', $c['category']);
        $this->assertSame([['id' => 4, 'name' => 'campaign-reader seg']], $c['segments']);
        $this->assertSame([['id' => 6, 'name' => 'campaign-reader form']], $c['forms']);
        $this->assertSame([1, 2], array_column($c['events'], 'id'), 'deleted events are hidden');
        $this->assertSame(['mode' => 'interval', 'interval' => 3, 'unit' => 'd'], $c['events'][1]['trigger']);
        $this->assertSame(1, $c['events'][1]['parent']);
        $this->assertNull($c['events'][0]['parent']);
    }

    public function testStatsCountsTriggeredNonActionFailedScheduledAndOverdue(): void
    {
        $this->grants = ['campaign:campaigns:viewother' => true];
        $this->campaign(1, 'campaign-reader · stats', 99);
        $this->event(1, 1, 'e-mail', 'email.send', 'action', null);
        $this->conn->executeStatement('INSERT INTO campaign_leads (campaign_id, lead_id, manually_removed) VALUES (1,10,0),(1,11,0),(1,12,1)');
        $past  = (new \DateTime('-1 day', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $next  = (new \DateTime('+5 days', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $old   = (new \DateTime('-200 days', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        // 1: ran in period, 2: ran in period on the "no" path and failed, 3: ran long ago (outside), 4: scheduled overdue, 5: scheduled future
        $this->log(1, 1, 10, 0, $past, null, 0);
        $this->log(2, 1, 11, 0, $past, null, 1);
        $this->log(3, 1, 12, 0, $old, null, 0);
        $this->log(4, 1, 13, 1, null, $past, 0);
        $this->log(5, 1, 14, 1, null, $next, 0);
        $this->conn->executeStatement('INSERT INTO campaign_lead_event_failed_log VALUES (2, ?)', [$past]);

        $out = $this->reader()->stats(1, []);
        $e   = $out['events'][0];

        $this->assertSame(['active' => 2, 'removed' => 1], $out['contacts']);
        $this->assertSame(2, $e['triggered']);
        $this->assertSame(1, $e['nonActionPath']);
        $this->assertSame(1, $e['failed']);
        $this->assertSame(2, $e['scheduled']);
        $this->assertSame(1, $e['overdue']);
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function badPeriods(): array
    {
        return [
            'from after to'  => [['dateFrom' => '2026-05-02', 'dateTo' => '2026-05-01']],
            'too long'       => [['dateFrom' => '2024-01-01', 'dateTo' => '2026-01-01']],
            'bad format'     => [['dateFrom' => '01/05/2026']],
            'impossible day' => [['dateTo' => '2026-02-31']],
        ];
    }

    /**
     * @param array<string, string> $args
     */
    #[DataProvider('badPeriods')]
    public function testStatsRejectsBadPeriodWith400(array $args): void
    {
        $this->grants = ['campaign:campaigns:viewother' => true];
        $this->campaign(1, 'campaign-reader · period', 99);

        $this->assertError(400, fn () => $this->reader()->stats(1, $args));
    }

    public function testContactsReturnsOnlyActiveMembersWithIdEmailName(): void
    {
        $this->grants = ['campaign:campaigns:viewother' => true, 'lead:leads:viewother' => true];
        $this->campaign(1, 'campaign-reader · members', 99);
        $this->lead(10, 'a@example.test', 'Ana', 'Silva', 99, 99);
        $this->lead(11, 'b@example.test', 'Bia', '', 99, 99);
        $this->lead(12, 'removed@example.test', 'X', 'Y', 99, 99);
        $this->conn->executeStatement('INSERT INTO campaign_leads (campaign_id, lead_id, manually_removed) VALUES (1,10,0),(1,11,0),(1,12,1)');

        $out = $this->reader()->contacts(1, []);

        $this->assertSame(2, $out['total']);
        $this->assertSame([['id' => 10, 'email' => 'a@example.test', 'name' => 'Ana Silva'], ['id' => 11, 'email' => 'b@example.test', 'name' => 'Bia']], $out['contacts']);
        $this->assertSame(1, $this->reader()->contacts(1, ['start' => 1, 'limit' => 1])['count']);
        $this->assertError(400, fn () => $this->reader()->contacts(1, ['limit' => 0]));
        $this->assertError(400, fn () => $this->reader()->contacts(1, ['limit' => 'abc']));
    }

    public function testContactsLeadViewownHidesForeignContactsAndNoLeadPermissionIs403(): void
    {
        $this->grants = ['campaign:campaigns:viewother' => true, 'lead:leads:viewown' => true];
        $this->campaign(1, 'campaign-reader · own contacts', 99);
        $this->lead(10, 'mine@example.test', 'M', 'M', self::ME, 99);
        $this->lead(11, 'creator@example.test', 'C', 'C', null, self::ME);
        $this->lead(12, 'foreign@example.test', 'F', 'F', 99, self::ME);
        $this->conn->executeStatement('INSERT INTO campaign_leads (campaign_id, lead_id) VALUES (1,10),(1,11),(1,12)');

        $this->assertSame([10, 11], array_column($this->reader()->contacts(1, [])['contacts'], 'id'));

        $this->grants = ['campaign:campaigns:viewother' => true];
        $this->assertError(403, fn () => $this->reader()->contacts(1, []));
    }

    public function testContactCampaignsListsMembershipFlagsAndHidesDeleted(): void
    {
        $this->grants = ['lead:leads:viewother' => true];
        $this->campaign(1, 'campaign-reader · in', 99);
        $this->campaign(2, 'campaign-reader · removed', 99);
        $this->campaign(3, 'campaign-reader · deleted', 99, deleted: '2026-01-01');
        $this->lead(10, 'c@example.test', 'C', 'C', 99, 99);
        $this->conn->executeStatement('INSERT INTO campaign_leads (campaign_id, lead_id, manually_added, manually_removed) VALUES (1,10,1,0),(2,10,0,1),(3,10,0,0)');

        $out = $this->reader()->contactCampaigns(10);

        $this->assertSame(2, $out['count']);
        $this->assertTrue($out['campaigns'][0]['manuallyAdded']);
        $this->assertTrue($out['campaigns'][1]['manuallyRemoved']);
        $this->assertError(404, fn () => $this->reader()->contactCampaigns(999));
    }

    public function testContactCampaignsOfForeignContactWithViewownIs404(): void
    {
        $this->grants = ['lead:leads:viewown' => true];
        $this->lead(10, 'foreign@example.test', 'F', 'F', 99, 99);

        $this->assertError(404, fn () => $this->reader()->contactCampaigns(10));
    }

    public function testContactEventsNewestFirstWithFailedAndScheduledFlags(): void
    {
        $this->grants = ['campaign:campaigns:viewother' => true, 'lead:leads:viewother' => true];
        $this->campaign(1, 'campaign-reader · journey', 99);
        $this->event(1, 1, 'e-mail', 'email.send', 'action', null);
        $this->lead(10, 'j@example.test', 'J', 'J', 99, 99);
        $this->log(1, 1, 10, 0, '2026-05-01 10:00:00', null, 0);
        $this->log(2, 1, 10, 0, '2026-05-02 10:00:00', null, 0);
        $this->log(3, 1, 10, 1, null, '2026-06-01 10:00:00', 0);
        $this->conn->executeStatement("INSERT INTO campaign_lead_event_failed_log VALUES (2, '2026-05-02 10:00:00')");

        $out = $this->reader()->contactEvents(10, []);

        $this->assertSame(3, $out['total']);
        $this->assertTrue($out['events'][0]['scheduled']);
        $this->assertTrue($out['events'][1]['failed']);
        $this->assertFalse($out['events'][2]['failed']);
        $this->assertSame(1, $this->reader()->contactEvents(10, ['limit' => 1])['count']);
        $this->assertError(404, fn () => $this->reader()->contactEvents(10, ['campaignId' => 999]));
        $this->assertSame(3, $this->reader()->contactEvents(10, ['campaignId' => 1])['total']);
    }

    public function testContactEventsViewownHidesEventsOfForeignCampaigns(): void
    {
        $this->grants = ['campaign:campaigns:viewown' => true, 'lead:leads:viewother' => true];
        $this->campaign(1, 'campaign-reader · mine', self::ME);
        $this->campaign(2, 'campaign-reader · theirs', 99);
        $this->event(1, 1, 'e1', 'email.send', 'action', null);
        $this->event(2, 2, 'e2', 'email.send', 'action', null);
        $this->lead(10, 'k@example.test', 'K', 'K', 99, 99);
        $this->log(1, 1, 10, 0, '2026-05-01 10:00:00', null, 0);
        $this->log(2, 2, 10, 0, '2026-05-01 10:00:00', null, 0);

        $out = $this->reader()->contactEvents(10, []);

        $this->assertSame(1, $out['total']);
        $this->assertSame(1, $out['events'][0]['campaignId']);
        $this->assertError(404, fn () => $this->reader()->contactEvents(10, ['campaignId' => 2]));
    }

    private function assertError(int $code, callable $call): void
    {
        try {
            $call();
        } catch (SegmentQueryException $e) {
            $this->assertSame($code, $e->getStatus());

            return;
        }
        $this->fail("Expected SegmentQueryException {$code}.");
    }

    private function reader(): CampaignReader
    {
        $tables = [
            Campaign::class => 'campaigns', Category::class => 'categories', Event::class => 'campaign_events', CampaignLead::class => 'campaign_leads',
            LeadEventLog::class => 'campaign_lead_event_log', FailedLeadEventLog::class => 'campaign_lead_event_failed_log',
            Lead::class => 'leads', LeadList::class => 'lead_lists', Form::class => 'forms',
        ];
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($this->conn);
        $em->method('getClassMetadata')->willReturnCallback(function (string $c) use ($tables): ClassMetadata {
            $meta = $this->createMock(ClassMetadata::class);
            $meta->method('getTableName')->willReturn($tables[$c]);

            return $meta;
        });
        $leadModel = $this->createMock(LeadModel::class);
        $leadModel->method('getEntity')->willReturnCallback(fn ($id) => $this->leads[$id] ?? null);
        $security = $this->createMock(CorePermissions::class);
        $security->method('isGranted')->willReturnCallback(fn ($p) => $this->grants[$p] ?? false);
        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn(self::ME);
        $helper = $this->createMock(UserHelper::class);
        $helper->method('getUser')->willReturn($user);

        return new CampaignReader($em, $leadModel, $security, $helper);
    }

    private function campaign(int $id, string $name, int $createdBy, int $published = 1, ?string $deleted = null): void
    {
        $this->conn->executeStatement('INSERT INTO campaigns (id, name, is_published, created_by, deleted, date_added) VALUES (?, ?, ?, ?, ?, ?)', [$id, $name, $published, $createdBy, $deleted, '2026-01-01 00:00:00']);
    }

    /**
     * @param array{0: string, 1: ?string, 2: ?int, 3: ?string}|null $trigger mode, date, interval, unit
     */
    private function event(int $id, int $campaignId, string $name, string $type, string $kind, ?int $parent, ?string $deleted = null, ?array $trigger = null): void
    {
        $this->conn->executeStatement(
            'INSERT INTO campaign_events (id, campaign_id, name, type, event_type, parent_id, deleted, trigger_mode, trigger_date, trigger_interval, trigger_interval_unit) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
            [$id, $campaignId, $name, $type, $kind, $parent, $deleted, $trigger[0] ?? 'immediate', $trigger[1] ?? null, $trigger[2] ?? null, $trigger[3] ?? null]
        );
    }

    private function log(int $id, int $eventId, int $leadId, int $scheduled, ?string $triggered, ?string $triggerDate, int $nonAction): void
    {
        $campaignId = (int) $this->conn->fetchOne('SELECT campaign_id FROM campaign_events WHERE id = ?', [$eventId]);
        $this->conn->executeStatement(
            'INSERT INTO campaign_lead_event_log (id, event_id, lead_id, campaign_id, is_scheduled, date_triggered, trigger_date, non_action_path_taken) VALUES (?,?,?,?,?,?,?,?)',
            [$id, $eventId, $leadId, $campaignId, $scheduled, $triggered, $triggerDate, $nonAction]
        );
    }

    private function lead(int $id, string $email, string $first, string $last, ?int $ownerId, ?int $createdBy): void
    {
        $this->conn->executeStatement('INSERT INTO leads (id, email, firstname, lastname, owner_id, created_by) VALUES (?,?,?,?,?,?)', [$id, $email, $first, $last, $ownerId, $createdBy]);
        $lead = $this->createMock(Lead::class);
        $lead->method('getOwner')->willReturn(null === $ownerId ? null : $this->createConfiguredMock(User::class, ['getId' => $ownerId]));
        $lead->method('getCreatedBy')->willReturn($createdBy);
        $this->leads[$id] = $lead;
    }
}
