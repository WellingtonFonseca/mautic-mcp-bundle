<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Controller\Api;

use Mautic\UserBundle\Entity\User;
use MauticPlugin\MauticMcpBundle\Controller\Api\SettingsApiController;
use MauticPlugin\MauticMcpBundle\Exception\SettingsException;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReader;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsReplicator;
use MauticPlugin\MauticMcpBundle\Service\Settings\SettingsWriter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

#[Group('area:mcp')]
#[Group('risk:CRITICO')]
class SettingsApiControllerTest extends TestCase
{
    private function controller(SettingsReader $reader, ?bool $admin): SettingsApiController
    {
        $c = new class($reader, $admin, $this->createMock(SettingsWriter::class), $this->createMock(SettingsReplicator::class), $this->createMock(ConfirmationService::class)) extends SettingsApiController {
            public function __construct(SettingsReader $r, private ?bool $admin, SettingsWriter $w, SettingsReplicator $rep, ConfirmationService $conf)
            {
                parent::__construct($r, $w, $rep, $conf);
            }

            protected function getUser(): ?\Symfony\Component\Security\Core\User\UserInterface
            {
                if (null === $this->admin) {
                    return null;
                }
                $u = new class($this->admin) extends User {
                    public function __construct(private bool $a)
                    {
                    }

                    public function isAdmin(): bool
                    {
                        return $this->a;
                    }
                };

                return $u;
            }
        };

        return $c;
    }

    public function testNonAdminAndAnonymousGet403AndReaderIsNeverCalled(): void
    {
        $reader = $this->createMock(SettingsReader::class);
        $reader->expects($this->never())->method($this->anything());

        foreach ([false, null] as $admin) {
            $c = $this->controller($reader, $admin);
            foreach ([$c->contactColumnsAction(), $c->prefixesAction(new Request()), $c->exportAction(new Request())] as $r) {
                $this->assertSame(403, $r->getStatusCode());
                $this->assertSame(403, json_decode((string) $r->getContent(), true)['errors'][0]['code']);
            }
        }
    }

    public function testAdminGets200WithReaderAnswer(): void
    {
        $reader = $this->createMock(SettingsReader::class);
        $reader->method('contactColumns')->willReturn(['columns' => [], 'available' => []]);
        $reader->method('prefixes')->with('campaign')->willReturn(['campaign' => ['prefixes' => []]]);
        $reader->method('export')->with(['contact_columns', 'prefixes'], $this->anything())->willReturn(['format' => 'mautic.settings.v1']);
        $c = $this->controller($reader, true);

        $this->assertSame(200, $c->contactColumnsAction()->getStatusCode());
        $this->assertSame(['campaign' => ['prefixes' => []]], json_decode((string) $c->prefixesAction(new Request(['kind' => 'campaign']))->getContent(), true));
        $r = $c->exportAction(new Request(['keys' => ' contact_columns, ,prefixes ']));
        $this->assertSame(200, $r->getStatusCode());
        $this->assertSame('mautic.settings.v1', json_decode((string) $r->getContent(), true)['format']);
    }

    public function testEmptyKindAndKeysMeanNone(): void
    {
        $reader = $this->createMock(SettingsReader::class);
        $reader->expects($this->once())->method('prefixes')->with(null)->willReturn([]);
        $reader->expects($this->once())->method('export')->with(null, $this->anything())->willReturn([]);
        $c = $this->controller($reader, true);

        $c->prefixesAction(new Request(['kind' => '']));
        $c->exportAction(new Request());
    }

    public function testSettingsExceptionKeepsItsStatus(): void
    {
        $reader = $this->createMock(SettingsReader::class);
        $reader->method('prefixes')->willThrowException(new SettingsException('kind must be campaign or segment.', 400));
        $reader->method('export')->willThrowException(new SettingsException('Not in the allowlist: x.', 400));

        $c = $this->controller($reader, true);
        $a = $c->prefixesAction(new Request(['kind' => 'bad']));
        $b = $c->exportAction(new Request(['keys' => 'x']));

        $this->assertSame(400, $a->getStatusCode());
        $this->assertSame('kind must be campaign or segment.', json_decode((string) $a->getContent(), true)['errors'][0]['message']);
        $this->assertSame(400, $b->getStatusCode());
    }
}
