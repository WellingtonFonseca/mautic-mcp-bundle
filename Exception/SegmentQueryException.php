<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Exception;

/**
 * A segment query that cannot be answered: bad argument (400), no permission (403) or no such segment/contact (404). The REST door turns it
 * into the HTTP status, the MCP tools into an isError result.
 */
class SegmentQueryException extends \RuntimeException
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
