<?php
declare(strict_types=1);

namespace EmailsUnlimited;

class SdkException extends \RuntimeException
{
    public function __construct(string $message, public readonly ?string $idempotencyKey)
    {
        parent::__construct($message);
    }
}
