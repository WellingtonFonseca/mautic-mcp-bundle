<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The smoke script handles a session cookie, access/refresh tokens and a client
 * secret: they must land in a private mktemp dir, never in a fixed shared path.
 */
#[Group('area:mcp')]
#[Group('risk:CRITICO')]
class SmokeUserLoginScriptTest extends TestCase
{
    private const SCRIPT = __DIR__.'/../../docs/smoke-user-login.sh';

    public function testSecretsAreWrittenUnderAPrivateTempDir(): void
    {
        $src = (string) file_get_contents(self::SCRIPT);

        $this->assertStringContainsString('W=$(mktemp -d)', $src);
        $this->assertDoesNotMatchRegularExpression('#(^|[\s>"\'=])/tmp/#m', $src);
        $this->assertStringContainsString('"$W/jar"', $src);
        $this->assertStringContainsString('"$W/tokresp.json"', $src);
        $this->assertStringContainsString('"$W/vars"', $src);
    }

    public function testScriptIsValidBash(): void
    {
        exec('bash -n '.escapeshellarg(self::SCRIPT).' 2>&1', $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));
    }
}
