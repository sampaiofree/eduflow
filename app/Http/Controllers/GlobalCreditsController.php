<?php

namespace App\Http\Controllers;

use App\Filament\Pages\GlobalCreditSales;
use App\Models\LicensingOffer;
use App\Models\School;
use App\Services\GlobalCreditPlans;
use App\Services\LicensingSettings;
use App\Services\PartnerCatalog;
use App\Services\PartnerPlatform;
use App\Services\SchoolCapabilities;
use App\Services\SchoolContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GlobalCreditsController extends Controller
{
    public function show(Request $request, PartnerCatalog $catalog, PartnerPlatform $platform, GlobalCreditPlans $plans): View
    {
        $school = School::findOrFail(app(SchoolCapabilities::class)->officialSchoolId());
        abort_unless(app(LicensingSettings::class)->producerEnabled($school), 404);
        $user = $request->user();
        $partner = $user ? app(SchoolContext::class)->currentPartner() : null;
        $offers = ($partner ? $catalog->offers($partner) : $catalog->catalog())->orderBy('id')->get();
        $canRegister = (! $user || ($user->status === 'active' && ! $user->is_superadmin && ! $user->schools()->exists()))
            && $platform->registrationAvailable();
        $directCheckout = $canRegister && config('eduflow.licensing.pilot_emails') === null;
        $registrationOpen = $canRegister && ($platform->autoConfirmRegistration() || $platform->registrationSender() !== null);
        $canBuy = $directCheckout || $plans->canBuy($user);
        $packages = $plans->storefront($canBuy);
        $hasDemo = $packages->contains('demo', true);
        $preview = $request->boolean('previa');
        if ($preview) {
            abort_unless(GlobalCreditSales::canAccess(), 403);
            foreach ($plans->drafts() as $draft) {
                $packages->push((object) [
                    'label' => $draft['label'], 'quantity' => (int) $draft['quantity'], 'price_cents' => $draft['price_cents'],
                    'description' => $draft['description'] ?? null, 'original_price_cents' => $draft['original_price_cents'] ?? null,
                    'bonus_credits' => (int) ($draft['bonus_credits'] ?? 0), 'sales_badge' => $draft['sales_badge'] ?? null,
                    'validity_days' => (int) ($draft['validity_days'] ?? 0), 'available' => false, 'checkout_url' => null,
                ]);
            }
        }

        return view('public.global-credits', compact('school', 'offers', 'packages', 'canBuy', 'preview', 'hasDemo', 'registrationOpen', 'directCheckout') + [
            'brand' => 'Eduflow',
            'counts' => $catalog->counts($offers->modelKeys()),
            'covers' => $offers->mapWithKeys(fn (LicensingOffer $offer): array => [
                $offer->id => ! empty($offer->commercial_template['cover']) ? route('global-credits.cover', $offer->id) : null,
            ])->all(),
            'policy' => $platform->options()['policy'],
            'registrationPreview' => $user?->is_superadmin && $platform->publicRegistrationAvailable(),
            'loggedIn' => $user !== null,
            'salesOpen' => $packages->contains('available', true),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $destination = route('global-credits.show').'#planos';
        if ($request->user()) {
            return redirect()->to($destination);
        }
        $request->session()->put('url.intended', $destination);

        return redirect()->route('filament.admin.auth.login');
    }
}
