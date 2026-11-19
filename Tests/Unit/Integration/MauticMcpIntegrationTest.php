<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Integration;

use Mautic\PluginBundle\Entity\Integration;
use MauticPlugin\MauticMcpBundle\Integration\MauticMcpIntegration;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:plugin-settings')]
#[Group('risk:INFRA')]
class MauticMcpIntegrationTest extends TestCase
{
    private function integration(): MauticMcpIntegration
    {
        // the constructor takes a fixed list of core services, not needed here
        return (new \ReflectionClass(MauticMcpIntegration::class))->newInstanceWithoutConstructor();
    }

    public function testItIsTheTileOfThePlugin(): void
    {
        $integration = $this->integration();

        $this->assertSame('MauticMcp', $integration->getName());
        $this->assertSame('Mautic MCP', $integration->getDisplayName());
        $this->assertSame('none', $integration->getAuthenticationType());
        $this->assertSame([], $integration->getRequiredKeyFields(), 'no keys: the modal only shows the About block and the change log');
    }

    public function testTheTabsAreTheCustomNoteOfTheFirstTab(): void
    {
        $note = $this->integration()->getFormNotes('custom');

        $this->assertSame('@MauticMcp/Integration/_settings_tabs.html.twig', $note['template']);
        $this->assertTrue($note['custom'], 'core only draws the note when custom is set');
        $this->assertNotEmpty($note['parameters']['days']);
        $this->assertSame(MauticMcpIntegration::ICON, $note['parameters']['icon']);
    }

    public function testTheIconIsTheFileOfTheTile(): void
    {
        $this->assertSame('plugins/MauticMcpBundle/Assets/img/'.strtolower(MauticMcpIntegration::NAME).'.png', MauticMcpIntegration::ICON);
    }

    public function testTheOtherSectionsKeepCoresNotes(): void
    {
        $this->assertSame(['', 'info'], $this->integration()->getFormNotes('authorization'));
    }

    /** The integration without core's services: reading its keys (what core does next) is cut out. */
    private function integrationWithoutKeys(): MauticMcpIntegration
    {
        return new class() extends MauticMcpIntegration {
            public function __construct()
            {
            }

            public function getDecryptedApiKeys($entity = false)
            {
                return [];
            }
        };
    }

    public function testANewIntegrationIsBornPublishedButASavedOneKeepsItsState(): void
    {
        $new         = new Integration();
        $integration = $this->integrationWithoutKeys();
        $integration->setIntegrationSettings($new);
        $this->assertTrue($new->getIsPublished(), 'a new row is turned on');
        $this->assertSame($new, $integration->getIntegrationSettings(), 'the row is handed on to core, which keeps it');

        $saved = new class() extends Integration {
            public function getId(): int
            {
                return 25;
            }
        };
        $saved->setIsPublished(false);
        $this->integrationWithoutKeys()->setIntegrationSettings($saved);
        $this->assertFalse($saved->getIsPublished(), 'a saved row is left as it is');
    }

    public function testItIsRegisteredWithCoresServicesInTheConfig(): void
    {
        $config = require __DIR__.'/../../../Config/config.php';
        $entry  = $config['services']['integrations']['mautic.integration.mauticmcp'];

        $this->assertSame(MauticMcpIntegration::class, $entry['class']);
        $this->assertCount(16, $entry['arguments'], 'AbstractIntegration takes 16 services');
    }
}
