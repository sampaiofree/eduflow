<?php

namespace App\Services;

use RuntimeException;

class MediaUnavailable extends RuntimeException
{
    public const string MESSAGE = 'O armazenamento da escola está indisponível. Tente novamente ou confira a configuração no painel.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }
}
