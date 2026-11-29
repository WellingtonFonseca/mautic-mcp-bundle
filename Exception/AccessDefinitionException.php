<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Exception;

/**
 * A role definition cannot be exported or applied; the code is the HTTP status the API answers with.
 */
class AccessDefinitionException extends \RuntimeException
{
    public function __construct(string $message, private int $status)
    {
        parent::__construct($message, $status);
    }

    public function getStatus(): int
    {
        return $this->status;
    }
}
