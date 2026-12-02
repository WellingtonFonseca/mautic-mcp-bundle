<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp;

use MauticPlugin\MauticMcpBundle\Mcp\Prompt\MarkdownPrompt;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:INFRA')]
class AccessRecipesTest extends TestCase
{
    private const DIR = __DIR__.'/../../../Mcp/Recipes';

    /** @return array<string, array{string}> */
    public static function recipes(): array
    {
        return [
            'access-clone-roles'        => ['access-clone-roles'],
            'access-clone-users'        => ['access-clone-users'],
            'access-audit-permissions'  => ['access-audit-permissions'],
            'access-edit-role-safely'   => ['access-edit-role-safely'],
        ];
    }

    #[DataProvider('recipes')]
    public function testRecipeLoadsAndNameMatchesFile(string $name): void
    {
        $prompt = new MarkdownPrompt(self::DIR.'/'.$name.'.md');

        $this->assertSame($name, $prompt->name());
        $this->assertNotSame('', $prompt->title());
        $this->assertNotSame('', $prompt->description());
        $this->assertStringContainsString('## Steps', $prompt->text());
        $this->assertStringContainsString('## Verify', $prompt->text());
    }

    #[DataProvider('recipes')]
    public function testRecipeIsRegisteredAsPromptInServices(string $name): void
    {
        $services = (string) file_get_contents(__DIR__.'/../../../Config/services.php');

        $this->assertStringContainsString("'".$name."'", $services);
        $this->assertStringContainsString("tag('mautic_mcp.prompt')", $services);
    }

    public function testCloneRecipesDryRunBeforeApplyAndOnlyCallKnownTools(): void
    {
        $roles = (new MarkdownPrompt(self::DIR.'/access-clone-roles.md'))->text();
        $this->assertNotFalse(strpos($roles, '"dryRun": true'));
        $this->assertSame(1, substr_count($roles, '"dryRun": false'), 'only the "never re-call" warning may mention dryRun false');
        $this->assertLessThan(strpos($roles, 'confirm_action'), strpos($roles, '"dryRun": true'), 'dry run must come before the confirmed apply');

        $known = ['access_permissions_catalog', 'access_roles_export', 'access_diff', 'access_roles_apply_all', 'access_roles_list', 'access_role_get', 'access_role_get_definition', 'access_role_apply_definition', 'access_role_update', 'access_users_export', 'access_users_apply', 'access_users_list', 'access_user_delete', 'access_user_check_permission'];
        foreach (array_keys(self::recipes()) as $name) {
            preg_match_all('/`(access_[a-z_]+)`/', (new MarkdownPrompt(self::DIR.'/'.$name.'.md'))->text(), $m);
            $this->assertSame([], array_values(array_diff($m[1], $known)), $name.' calls an unknown tool');
        }
    }
}
