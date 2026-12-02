<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp;

use MauticPlugin\MauticMcpBundle\Mcp\Tool\AnnotatedToolInterface;
use MauticPlugin\MauticMcpBundle\Mcp\Tool\ToolInterface;
use MauticPlugin\MauticMcpBundle\Service\Confirmation\ConfirmationService;

class JsonRpcServer
{
    private const SUPPORTED_VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];
    private const DEFAULT_VERSION    = '2025-06-18';

    public function __construct(private ToolRegistry $registry, private PromptRegistry $prompts, private string $version, private ?ConfirmationService $confirmations = null)
    {
    }

    /**
     * Returns the JSON-RPC response, or null when the message is a notification (HTTP 202, no body).
     *
     * @return array<string, mixed>|null
     */
    public function handle(string $body): ?array
    {
        try {
            $message = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->error(null, -32700, 'Parse error');
        }

        if (!is_array($message) || array_is_list($message)) {
            return $this->error(null, -32600, 'Invalid Request');
        }

        $isNotification = !array_key_exists('id', $message);
        $id             = $message['id'] ?? null;
        $method         = $message['method'] ?? null;

        if ($isNotification) {
            return null;
        }

        if (!is_string($method) || '2.0' !== ($message['jsonrpc'] ?? null)) {
            return $this->error($id, -32600, 'Invalid Request');
        }

        $params = $message['params'] ?? [];
        if (!is_array($params)) {
            return $this->error($id, -32602, 'Invalid params');
        }

        return match ($method) {
            'initialize' => $this->result($id, [
                'protocolVersion' => in_array($params['protocolVersion'] ?? null, self::SUPPORTED_VERSIONS, true)
                    ? $params['protocolVersion'] : self::DEFAULT_VERSION,
                'capabilities' => ['tools' => new \ArrayObject(), 'prompts' => new \ArrayObject()],
                'serverInfo'   => ['name' => 'mautic-mcp', 'version' => $this->version],
            ]),
            'ping'       => $this->result($id, []),
            'tools/list' => $this->result($id, ['tools' => array_map(static function ($tool) {
                $item = [
                    'name'         => $tool->name(),
                    'description'  => $tool->description(),
                    'inputSchema'  => SchemaNormalizer::normalize($tool->inputSchema()),
                    'outputSchema' => $tool->outputSchema(),
                ];
                if ($tool instanceof AnnotatedToolInterface && [] !== $tool->annotations()) {
                    $item['annotations'] = $tool->annotations();
                }

                return $item;
            }, $this->registry->all())]),
            'tools/call'   => $this->callTool($id, $params),
            'prompts/list' => $this->result($id, ['prompts' => array_map(static fn ($prompt) => [
                'name'        => $prompt->name(),
                'title'       => $prompt->title(),
                'description' => $prompt->description(),
                'arguments'   => [],
            ], $this->prompts->all())]),
            'prompts/get' => $this->getPrompt($id, $params),
            default      => $this->error($id, -32601, 'Method not found'),
        };
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function getPrompt(mixed $id, array $params): array
    {
        $name   = $params['name'] ?? null;
        $prompt = is_string($name) ? $this->prompts->get($name) : null;

        if (null === $prompt) {
            return $this->error($id, -32602, 'Invalid params: unknown prompt');
        }

        return $this->result($id, [
            'description' => $prompt->description(),
            'messages'    => [['role' => 'user', 'content' => ['type' => 'text', 'text' => $prompt->text()]]],
        ]);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function callTool(mixed $id, array $params): array
    {
        $name = $params['name'] ?? null;
        $tool = is_string($name) ? $this->registry->get($name) : null;
        $args = $params['arguments'] ?? [];

        if (null === $tool || !is_array($args)) {
            return $this->error($id, -32602, 'Invalid params');
        }

        try {
            $args = SchemaNormalizer::coerceArguments($tool->inputSchema(), $args);
        } catch (\InvalidArgumentException $e) {
            return $this->result($id, ['isError' => true, 'content' => [['type' => 'text', 'text' => $e->getMessage()]]]);
        }

        try {
            return $this->result($id, $this->withConfirmation($tool, $args, $tool->call($args)));
        } catch (\Throwable) {
            return $this->result($id, ['isError' => true, 'content' => [['type' => 'text', 'text' => 'Internal error while running the tool.']]]);
        }
    }

    /**
     * A write tool (not read-only, has a "dryRun" argument) that simulated successfully gets a "confirmation" block (key, expiresAt, howTo) in its
     * result: confirm_action with that key applies the simulation. dryRun=false and errors are returned unchanged.
     *
     * @param array<string, mixed> $args
     * @param array<string, mixed> $result
     *
     * @return array<string, mixed>
     */
    private function withConfirmation(ToolInterface $tool, array $args, array $result): array
    {
        $report = $result['structuredContent'] ?? null;
        if (null === $this->confirmations || !$this->isWriteTool($tool) || false === ($args['dryRun'] ?? true) || !empty($result['isError']) || !is_array($report)) {
            return $result;
        }
        unset($args['dryRun']);
        $issued                = $this->confirmations->issue($tool->name(), $args, $report, ConfirmationService::CHANNEL_MCP);
        $report['confirmation'] = $issued + ['howTo' => 'Call confirm_action with {"key":"'.$issued['key'].'","decision":"sim"} to apply this simulation, or "não" to discard it.'];

        $result['structuredContent'] = $report;
        $result['content']           = [['type' => 'text', 'text' => json_encode($report, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR)]];

        return $result;
    }

    private function isWriteTool(ToolInterface $tool): bool
    {
        return $tool instanceof AnnotatedToolInterface
            && false === ($tool->annotations()['readOnlyHint'] ?? true)
            && isset($tool->inputSchema()['properties']['dryRun']);
    }

    /**
     * @return array<string, mixed>
     */
    private function result(mixed $id, mixed $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    /**
     * @return array<string, mixed>
     */
    private function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
