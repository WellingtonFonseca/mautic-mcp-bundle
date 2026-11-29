<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Exception;

/**
 * A dynamic client registration the server refuses (RFC 7591, section 3.2.2): the code is the `error` of the 400 response.
 */
class RegistrationException extends \RuntimeException
{
    public function __construct(private string $errorCode, string $description)
    {
        parent::__construct($description);
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}
