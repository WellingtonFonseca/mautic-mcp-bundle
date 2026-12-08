<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool;

use MauticPlugin\MauticMcpBundle\Exception\ConfirmationException;
use MauticPlugin\MauticMcpBundle\Mcp\ToolRegistry;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\RestConfirmationRunner;

/**
 * Answers the "confirmation" key that a write tool (or a write REST route) returns with its dryRun report.
 */
class ConfirmActionTool implements AnnotatedToolInterface
{
    /**
     * @param \Closure(): ToolRegistry $registry
     */
    public function __construct(private ConfirmationService $confirmations, private RestConfirmationRunner $restRunner, private \Closure $registry)
    {
    }

    public function name(): string
    {
        return 'confirm_action';
    }

    public function description(): string
    {
        return 'WRITES (on "sim"): answers the confirmation key that a write tool returned in the "confirmation" block of its dryRun report. decision "sim" simulates the same call again: if the data changed since the report, NOTHING is saved and a new report with a NEW key is returned (status "changed"); if it is the same, the call runs for real (status "applied", with the tool\'s result; status "blocked" when its guards refuse, the key stays valid). decision "não" deletes the key and saves nothing (status "discarded"). Only your own keys (same user, from any OAuth client) work; a key is valid for 7 days, then it is deleted; an unknown, expired or foreign key gives the same error. The same permission checks of the original tool run again as you. Calling the original tool with dryRun=false still saves directly, without a key.';
    }

    public function inputSchema(): array
    {
        return [
            'type'                 => 'object',
            'properties'           => [
                'key'      => ['type' => 'string', 'description' => 'The confirmation key (a UUID) from the dryRun report.'],
                'decision' => ['type' => 'string', 'enum' => ['sim', 'não', 'yes', 'no'], 'description' => 'sim/yes applies the simulation; não/no discards it.'],
            ],
            'required'             => ['key', 'decision'],
            'additionalProperties' => false,
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'status'       => ['type' => 'string', 'enum' => ['applied', 'blocked', 'changed', 'discarded']],
                'result'       => ['type' => 'object', 'description' => 'The tool result (applied, blocked).'],
                'report'       => ['type' => 'object', 'description' => 'The new dryRun report (changed).'],
                'confirmation' => ['type' => 'object', 'description' => 'The new key {key, expiresAt} (changed).'],
            ],
            'required'   => ['status'],
        ];
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false];
    }

    public function call(array $args): array
    {
        $unknown = array_diff(array_keys($args), ['key', 'decision']);
        if ([] !== $unknown || !is_string($args['key'] ?? null) || !is_string($args['decision'] ?? null)) {
            return $this->error('"key" and "decision" are required strings.');
        }

        try {
            $row    = $this->confirmations->load($args['key']);
            $runner = ConfirmationService::CHANNEL_MCP === $row['channel'] ? $this->runTool(...) : $this->restRunner->run(...);
            $answer = $this->confirmations->answer($args['key'], $args['decision'], $runner);
        } catch (ConfirmationException $e) {
            return $this->error($e->getMessage());
        }

        return [
            'isError'           => false,
            'structuredContent' => $answer,
            'content'           => [['type' => 'text', 'text' => json_encode($answer, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR)]],
        ];
    }

    /**
     * Runs the stored call again through its tool (same guards as a direct call). A tool error is thrown, so the key stays valid.
     *
     * @param array<string, mixed> $args
     *
     * @return array<string, mixed>
     */
    private function runTool(string $name, array $args, bool $dryRun): array
    {
        $tool = ($this->registry)()->get($name);
        if (null === $tool) {
            throw new ConfirmationException();
        }
        if ('fields_delete' === $name && isset($args['alias'])) {
            $args['confirmAlias'] = $args['alias']; // the reviewed dry run, answered "sim", is the confirmation fields_delete asks for
        }
        $result = $tool->call($args + ['dryRun' => $dryRun]);
        if (!empty($result['isError']) || !is_array($result['structuredContent'] ?? null)) {
            throw new ConfirmationException((string) ($result['content'][0]['text'] ?? 'The tool refused the call.'), 409);
        }

        return $result['structuredContent'];
    }

    /**
     * @return array<string, mixed>
     */
    private function error(string $message): array
    {
        return ['isError' => true, 'content' => [['type' => 'text', 'text' => $message]]];
    }
}
