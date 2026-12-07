<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Exception;

/**
 * A custom-field query that cannot be answered: bad argument (400), no permission (403) or no such field (404). The MCP tools turn it into
 * an isError result.
 */
class FieldQueryException extends \RuntimeException
{
    public function __construct(string $message, private int $status)
    {
        parent::__construct($message);
    }

    public function getStatus(): int
    {
        return $this->status;
    }
}
