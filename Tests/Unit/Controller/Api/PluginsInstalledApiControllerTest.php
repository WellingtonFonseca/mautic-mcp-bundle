<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Controller\Api;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectRepository;
use Mautic\CoreBundle\Helper\AppVersion;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\PluginBundle\Entity\Integration;
use Mautic\PluginBundle\Entity\Plugin;
use MauticPlugin\MauticMcpBundle\Controller\Api\PluginsInstalledApiController;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:plugin-settings')]
#[Group('risk:CRITICO')]
class PluginsInstalledApiControllerTest extends TestCase
{
    private function controller(bool $granted, array $plugins = []): PluginsInstalledApiController
    {
        $repo = $this->createMock(ObjectRepository::class);
        $repo->method('findBy')->willReturn($plugins);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repo);
        $security = $this->createMock(CorePermissions::class);
        $security->method('isGranted')->with('plugin:plugins:manage')->willReturn($granted);
        $version = $this->createMock(AppVersion::class);
        $version->method('getVersion')->willReturn('5.2.0');

        return new PluginsInstalledApiController($em, $security, $version);
    }

    public function testWithoutManagePermissionIs403AndNoQuery(): void
    {
        $response = $this->controller(false)->listAction();

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(403, json_decode((string) $response->getContent(), true)['errors'][0]['code']);
    }

    public function testListsPluginsAndPublishedFlagFromIntegrations(): void
    {
        $on = new Integration();
        $on->setIsPublished(true);
        $off = new Integration();
        $off->setIsPublished(false);

        $withOn = $this->plugin('PluginsInstalledApiControllerTest · on', [$off, $on]);
        $withOff = $this->plugin('PluginsInstalledApiControllerTest · off', [$off]);

        $response = $this->controller(true, [$withOn, $withOff])->listAction();

        $this->assertSame(200, $response->getStatusCode());
        $body = json_decode((string) $response->getContent(), true);
        $this->assertSame('5.2.0', $body['mauticVersion']);
        $this->assertSame(
            [
                ['name' => 'PluginsInstalledApiControllerTest · on', 'bundle' => 'TestBundle', 'version' => '1.0', 'isMissing' => false, 'published' => true],
                ['name' => 'PluginsInstalledApiControllerTest · off', 'bundle' => 'TestBundle', 'version' => '1.0', 'isMissing' => false, 'published' => false],
            ],
            $body['plugins']
        );
    }

    /**
     * @param Integration[] $integrations
     */
    private function plugin(string $name, array $integrations): Plugin
    {
        $plugin = new Plugin();
        $plugin->setName($name);
        $plugin->setBundle('TestBundle');
        $plugin->setVersion('1.0');
        $plugin->setIsMissing(false);
        $property = new \ReflectionProperty(Plugin::class, 'integrations');
        $property->setValue($plugin, new ArrayCollection($integrations));

        return $plugin;
    }
}
