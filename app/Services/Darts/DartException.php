<?php

namespace App\Services\Darts;

use RuntimeException;

/** A refused dart action. `payload` (often the current match state) is merged into the JSON error body. */
class DartException extends RuntimeException
{
    /** @param  array<string, mixed>  $payload */
    public function __construct(string $message, public readonly int $status = 422, public readonly array $payload = [])
    {
        parent::__construct($message);
    }
}
