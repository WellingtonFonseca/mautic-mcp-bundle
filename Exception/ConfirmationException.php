<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Exception;

use Symfony\Component\HttpFoundation\Response;

/** A confirmation key that is unknown, expired or of another user: one message for all, so a key cannot be probed. */
class ConfirmationException extends \RuntimeException
{
    public function __construct(string $message = 'Confirmation key unknown or expired; simulate again.', private int $status = Response::HTTP_NOT_FOUND)
    {
        parent::__construct($message);
    }

    public function getStatus(): int
    {
        return $this->status;
    }
}
