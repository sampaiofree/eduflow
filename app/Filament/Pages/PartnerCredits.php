<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\PartnerPage;
use App\Filament\Resources\Schools\SchoolResource;
use App\Services\GlobalCreditPlans;
use App\Services\PartnerPlatform;
use App\Services\SchoolWallet;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Livewire\WithPagination;

class PartnerCredits extends PartnerPage
{
    use WithPagination;

    protected static string|\UnitEnum|null $navigationGroup = SchoolResource::FINANCE_NAVIGATION_GROUP;

    protected static ?int $navigationSort = -3;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedWallet;

    protected static ?string $title = 'Créditos';

    protected string $view = 'filament.pages.partner-credits';

    public string $document = '';

    public function redeem(bool $manual): void
    {
        app(SchoolWallet::class)->welcome($this->school(), $this->document, $manual);
        $this->reset('document');
        Notification::make()->title('Créditos adicionados')->success()->send();
    }

    protected function getViewData(): array
    {
        $id = $this->school()->id;
        $wallet = app(SchoolWallet::class);

        $platform = app(PartnerPlatform::class);
        $options = $platform->options();
        $plans = app(GlobalCreditPlans::class);
        $packages = $plans->canBuy(auth()->user()) ? $plans->storefront(true)->where('available', true) : collect();

        return compact('packages', 'options') + ['balance' => $wallet->balance($id), 'expiry' => $wallet->available($id)->whereNotNull('expires_at')->reorder()->selectRaw('expires_at, count(*) as total')->groupBy('expires_at')->orderBy('expires_at')->get(),
            'redeemed' => DB::table('school_credit_lots')->where('school_id', $id)->whereNotNull('document_key')->exists(),
            'entries' => DB::table('school_credit_entries')->where('school_id', $id)->latest('id')->paginate(20, ['created_at', 'kind', 'delta', 'details->bonus_credits as bonus_credits'])];
    }
}
