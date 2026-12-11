<?php

namespace App\Exceptions;

use RuntimeException;

class ChaitDeliveryException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly bool $transient = false, public readonly int $retryAfter = 0)
    {
        parent::__construct('O Chait não confirmou a notificação: '.$reason);
    }
}
