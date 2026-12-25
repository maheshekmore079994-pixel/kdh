<?php

namespace App\Services\PrintAgent;

use RuntimeException;

/** Contract error: HTTP status plus the error code vocabulary from docs/print-agent-v1.openapi.json. */
class PrintAgentException extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    public static function invalid(string $message): self
    {
        return new self(400, 'invalid_request', $message);
    }

    public static function validation(string $message): self
    {
        return new self(422, 'validation_failed', $message);
    }

    public static function unauthenticated(string $message = 'missing or invalid device credential'): self
    {
        return new self(401, 'unauthenticated', $message);
    }

    public static function forbidden(string $message): self
    {
        return new self(403, 'forbidden', $message);
    }

    public static function notFound(string $message = 'no such attempt for this device'): self
    {
        return new self(404, 'not_found', $message);
    }

    public static function conflict(string $message, string $code = 'conflict'): self
    {
        return new self(409, $code, $message);
    }

    public static function expired(string $message): self
    {
        return new self(410, 'expired', $message);
    }
}
