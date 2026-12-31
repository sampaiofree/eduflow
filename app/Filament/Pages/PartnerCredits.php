<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\PartnerPage;
use App\Filament\Concerns\RedeemsWelcomeCredits;
use App\Filament\Resources\Schools\SchoolResource;
use App\Services\GlobalCreditPlans;
use App\Services\SchoolWallet;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Livewire\WithPagination;

class PartnerCredits extends PartnerPage
{
    use RedeemsWelcomeCredits;
    use WithPagination;

    protected static string|\UnitEnum|null $navigationGroup = SchoolResource::FINANCE_NAVIGATION_GROUP;

    protected static ?int $navigationSort = -3;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedWallet;

    protected static ?string $title = 'Créditos';

    protected string $view = 'filament.pages.partner-credits';

    protected function getViewData(): array
    {
        $school = $this->school();
        $id = $school->id;
        $wallet = app(SchoolWallet::class);

        $welcome = $wallet->welcomeOffer($school);
        $plans = app(GlobalCreditPlans::class);
        $packages = $plans->canBuy(auth()->user()) ? $plans->storefront(true)->where('available', true) : collect();

        return compact('packages', 'welcome') + ['balance' => $wallet->balance($id), 'expiry' => $wallet->available($id)->whereNotNull('expires_at')->reorder()->selectRaw('expires_at, count(*) as total')->groupBy('expires_at')->orderBy('expires_at')->get(),
            'entries' => DB::table('school_credit_entries')->where('school_id', $id)->latest('id')->paginate(20, ['created_at', 'kind', 'delta', 'details->bonus_credits as bonus_credits'])];
    }
}
