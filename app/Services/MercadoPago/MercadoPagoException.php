<?php

namespace App\Services\MercadoPago;

use RuntimeException;
use Throwable;

/**
 * Failure talking to Mercado Pago. The message is safe to log: it never
 * contains the access token.
 */
class MercadoPagoException extends RuntimeException
{
    public static function fromResponse(string $operation, int $status, string $body): self
    {
        // MP error bodies are small JSON documents. Truncate defensively so a
        // proxy HTML page never floods the log.
        return new self(sprintf(
            'Mercado Pago %s failed with HTTP %d: %s',
            $operation,
            $status,
            mb_substr($body, 0, 500)
        ));
    }

    public static function unreachable(string $operation, Throwable $previous): self
    {
        return new self(
            "Mercado Pago {$operation} could not be reached: {$previous->getMessage()}",
            0,
            $previous
        );
    }
}
