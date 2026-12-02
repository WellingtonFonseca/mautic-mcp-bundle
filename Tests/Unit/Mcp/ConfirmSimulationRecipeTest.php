<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Tests\Unit\Mcp;

use MauticPlugin\MauticMcpBundle\Mcp\Prompt\MarkdownPrompt;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:mcp')]
#[Group('risk:INFRA')]
class ConfirmSimulationRecipeTest extends TestCase
{
    private const DIR = __DIR__.'/../../../Mcp/Recipes';

    /** @return array<string, array{string}> */
    public static function applyRecipes(): array
    {
        return [
            'access-clone-roles'      => ['access-clone-roles'],
            'access-clone-users'      => ['access-clone-users'],
            'access-edit-role-safely' => ['access-edit-role-safely'],
            'settings-replicate'      => ['settings-replicate'],
        ];
    }

    public function testConfirmSimulationRecipeLoadsAndIsRegistered(): void
    {
        $prompt = new MarkdownPrompt(self::DIR.'/confirm-simulation.md');
        $this->assertSame('confirm-simulation', $prompt->name());
        $this->assertStringContainsString('## Steps', $prompt->text());
        $this->assertStringContainsString('## Verify', $prompt->text());

        $services = (string) file_get_contents(__DIR__.'/../../../Config/services.php');
        $this->assertStringContainsString("'confirm-simulation'", $services);
    }

    public function testConfirmSimulationCoversEveryConfirmActionOutcome(): void
    {
        $text = (new MarkdownPrompt(self::DIR.'/confirm-simulation.md'))->text();
        foreach (['`applied`', '`changed`', '`blocked`', '`discarded`', 'confirm_action', 'confirmation.key', 'LATER message'] as $needle) {
            $this->assertStringContainsString($needle, $text);
        }
        $this->assertStringContainsString('Never call the write tool again with `"dryRun": false`', $text);
    }

    #[DataProvider('applyRecipes')]
    public function testApplyStepUsesConfirmActionNotSecondDryRunFalse(string $name): void
    {
        $text = (new MarkdownPrompt(self::DIR.'/'.$name.'.md'))->text();

        $this->assertStringContainsString('confirm-simulation', $text);
        $this->assertStringContainsString('`confirm_action` `{"key": "<key>", "decision": "sim"}`', $text);
        $this->assertStringContainsString('never re-call the tool with `"dryRun": false`', $text);
        $this->assertStringNotContainsString('"dryRun": false}', $text);
        $this->assertStringNotContainsString('with the same body and `"dryRun": false`', $text);
    }

    public function testCloneRolesStrictIsSetAtDryRunStep(): void
    {
        $text = (new MarkdownPrompt(self::DIR.'/access-clone-roles.md'))->text();
        $dry = strpos($text, '"dryRun": true, "source"');
        $this->assertNotFalse($dry);
        $this->assertLessThan(strpos($text, 'confirm_action'), strpos($text, '"strict": true'));
        $this->assertStringContainsString('`strict` cannot be added at the apply step', $text);
    }
}
