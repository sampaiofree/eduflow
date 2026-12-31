<?php

namespace App\Http\Controllers;

use App\Filament\Pages\PartnerCredits;
use App\Models\LicensingOffer;
use App\Models\School;
use App\Models\User;
use App\Services\LicenseActivation;
use App\Services\LicensingOfferWriter;
use App\Services\PartnerRegistration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LicensingClaimController extends Controller
{
    private function offer(string $publicKey, LicensingOfferWriter $writer): LicensingOffer
    {
        $offer = LicensingOffer::where('public_key', $publicKey)->with(['producer', 'sourceCourse'])->firstOrFail();

        return $writer->publicOffer($offer->producer->slug, $offer->sourceCourse->slug);
    }

    public function freeForm(string $publicKey, int $package, LicensingOfferWriter $writer): View
    {
        $offer = $this->offer($publicKey, $writer);
        $selected = $offer->packages()->where('enabled', true)->whereNotNull('published_at')->where('is_free', true)->findOrFail($package);

        return view('public.licensing-claim', ['mode' => 'free', 'school' => $offer->producer, 'offer' => $offer, 'package' => $selected]);
    }

    public function requestFree(Request $request, string $publicKey, int $package, LicensingOfferWriter $writer, LicenseActivation $activation): RedirectResponse
    {
        $activation->requestFree($this->offer($publicKey, $writer), $package, $request->only(['name', 'email', 'phone', 'document']));

        return back()->with('licensing_message', 'Confira seu e-mail para ativar. Se o benefício estiver disponível, você receberá o convite.');
    }

    public function claim(string $token, LicenseActivation $activation): View
    {
        $order = $activation->pending($token);
        $buyer = $order ? $activation->buyer($order) : [];
        $user = $order && isset($buyer['email']) ? User::where('email', $buyer['email'])->first() : null;
        $authenticated = auth()->user();
        $needsLogin = $user && $user->id !== $authenticated?->id;
        $wrongAccount = $authenticated && (! $user || $user->id !== $authenticated->id);
        $school = $order ? School::find($order->producer_school_id) : null;
        if ($needsLogin) {
            session(['url.intended' => route('licensing.claim.show', $token)]);
        }

        $summary = $order ? $activation->globalCreditSummary($order->id) : null;
        $globalCredits = $summary['credits'] ?? 0;
        $schools = $user && $user->id === $authenticated?->id && (! $globalCredits || ! $user->is_superadmin)
            ? $activation->eligibleSchools($user, $order->producer_school_id, $globalCredits > 0)
            : collect();

        return view('public.licensing-claim', [
            'mode' => 'activation', 'token' => $token, 'order' => $order, 'needsLogin' => $needsLogin,
            'wrongAccount' => $wrongAccount, 'school' => $school, 'existing' => $user !== null,
            'schools' => $schools, 'globalCredits' => $globalCredits, 'bonusCredits' => $summary['bonus_credits'] ?? 0,
            'canRegister' => $globalCredits && ! $needsLogin && ! $wrongAccount && $schools->isEmpty() && isset($buyer['email'])
                && app(PartnerRegistration::class)->canRegisterFromPurchase($order, $buyer['email'], $user),
        ]);
    }

    public function activate(Request $request, string $token, LicenseActivation $activation): RedirectResponse
    {
        [$user, $school] = $activation->activate($token, $request->user(), $request->only(['school_id', 'school_name', 'password', 'password_confirmation']));
        if (! $request->user()) {
            Auth::login($user);
            $request->session()->regenerate();
        }
        $request->session()->put('school_context_id', $school->id);

        if ($school->fresh()->partner_since) {
            return redirect()->to(PartnerCredits::getUrl(panel: 'admin'));
        }

        return redirect()->route('filament.admin.pages.my-licenses');
    }

    public function resend(string $token, LicenseActivation $activation): RedirectResponse
    {
        $activation->resend($token);

        return back()->with('licensing_message', 'Se houver um pedido elegível, enviaremos outro convite.');
    }
}
