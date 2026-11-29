<?php

namespace App\Filament\Concerns;

use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;
use Throwable;

trait ReportsDomainErrors
{
    public function exception(Throwable $e, \Closure $stopPropagation): void
    {
        if ($e instanceof ValidationException) {
            Notification::make()->title('Confira os dados antes de continuar')->body(implode(' ', array_unique($e->validator->errors()->all())))->danger()->persistent()->send();
        }
    }
}
