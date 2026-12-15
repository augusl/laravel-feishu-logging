<?php

namespace Nilsir\LaravelFeishuLogging;

use RuntimeException;

/** @internal Only include numeric response codes in failure diagnostics. */
final class FeishuResponseException extends RuntimeException
{
    public function __construct(int $status, ?int $code)
    {
        parent::__construct("HTTP {$status}, Feishu code ".($code ?? 'unknown'));
    }
}
