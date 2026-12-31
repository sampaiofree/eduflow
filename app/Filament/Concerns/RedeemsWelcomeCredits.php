<?php

namespace App\Filament\Concerns;

use App\Services\SchoolWallet;
use Filament\Notifications\Notification;

trait RedeemsWelcomeCredits
{
    public string $document = '';

    public function redeem(bool $manual): void
    {
        app(SchoolWallet::class)->welcome($this->school(), $this->document, $manual);
        $this->reset('document');
        $this->resetValidation('document');
        Notification::make()->title('Créditos adicionados')->success()->send();
    }
}
