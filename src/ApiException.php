<?php
declare(strict_types=1);

namespace EmailsUnlimited;

final class ApiException extends SdkException
{
    public function __construct(
        public readonly int $status,
        public readonly string $problemCode,
        public readonly ?string $detail,
        public readonly ?int $retryAfter,
        ?string $key
    ) {
        parent::__construct("HTTP $status ($problemCode)", $key);
    }
}
