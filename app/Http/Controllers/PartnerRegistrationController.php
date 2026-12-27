<?php

namespace App\Http\Controllers;

use App\Filament\Pages\PartnerCatalogPage;
use App\Models\School;
use App\Models\User;
use App\Services\PartnerPlatform;
use App\Services\PartnerRegistration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class PartnerRegistrationController extends Controller
{
    public function __construct(private PartnerRegistration $registration, private PartnerPlatform $platform) {}

    public function create(Request $request): View|RedirectResponse
    {
        abort_unless($this->platform->open(), 404);
        $user = $request->user();
        if ($user && ($user->schools()->exists() || $user->is_superadmin)) {
            return redirect()->route('filament.admin.pages.dashboard');
        }

        $request->session()->put('return_to_credits', $request->query('origem') === 'creditos');

        return view('filament.partner-registration', [
            'autoConfirm' => $this->platform->autoConfirmRegistration(),
            'canSend' => $this->platform->sender() !== null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->platform->open(), 404);
        $data = $request->validate(['school_name' => 'required|string|max:255', ...($request->user() ? [] : [
            'name' => 'required|string|max:255', 'email' => 'required|email:rfc|max:255', 'password' => ['required', 'string', 'max:72', Password::min(12)->letters()->numbers()],
        ])]);
        $activated = $this->registration->start($data, $request->user());
        if ($activated !== null) {
            return $this->enterSchool($request, ...$activated);
        }

        return redirect()->route('partner.check')->with('masked', Str::mask($request->user()?->email ?? $data['email'], '*', 1, -4));
    }

    public function check(): View
    {
        abort_unless(session('partner_request'), 404);
        session()->keep('masked');

        return view('filament.partner-registration', ['sent' => true]);
    }

    public function resend(): RedirectResponse
    {
        $this->registration->resend((string) session('partner_request'));
        session()->keep('masked');

        return redirect()->route('partner.check')->with('resent', true);
    }

    public function show(string $token): View
    {
        $pending = $this->registration->pending($token);
        $expired = now()->gte($pending->expires_at);
        $recipientId = User::where('email', $pending->email)->value('id');
        $existing = $recipientId !== null;
        $wrongAccount = auth()->check() && auth()->id() !== $recipientId;

        if ($existing && ! $expired && ! auth()->check()) {
            session(['url.intended' => route('partner.confirm', $token)]);
        }

        return view('filament.partner-registration', compact('token', 'pending', 'expired', 'existing', 'wrongAccount'));
    }

    public function confirm(Request $request, string $token): RedirectResponse
    {
        $request->validate(['password' => 'nullable|string|max:72']);
        $activated = $this->registration->confirm($token, $request->user(), $request->input('password'));

        return $this->enterSchool($request, ...$activated);
    }

    private function enterSchool(Request $request, User $user, School $school): RedirectResponse
    {
        auth()->login($user);
        $request->session()->regenerate();
        $request->session()->forget('partner_request');
        $request->session()->put('school_context_id', $school->id);

        if ($request->session()->pull('return_to_credits')) {
            return redirect()->to(route('global-credits.show').'#planos');
        }

        return redirect()->to($school->courses()->exists() ? route('filament.admin.pages.dashboard') : PartnerCatalogPage::getUrl(panel: 'admin'));
    }
}
