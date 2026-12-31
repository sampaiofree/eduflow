<?php

namespace App\Http\Controllers;

use App\Filament\Pages\PartnerCatalogPage;
use App\Models\School;
use App\Models\User;
use App\Services\PartnerPlatform;
use App\Services\PartnerRegistration;
use App\Services\PartnerRegistrationCodes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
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
            'canSend' => $this->platform->registrationSender() !== null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->platform->open(), 404);
        $autoConfirm = $this->platform->autoConfirmRegistration();
        if (! $autoConfirm && ! $this->platform->registrationSender()) {
            throw ValidationException::withMessages(['email' => 'O envio de confirmações está temporariamente indisponível. Tente novamente mais tarde.']);
        }
        $data = $request->validate([
            'whatsapp' => $autoConfirm ? 'exclude' : 'required|string|max:40',
            'school_name' => 'required|string|max:255',
            ...($request->user() ? [] : [
                'name' => 'required|string|max:255',
                'email' => 'required|email:rfc|max:255',
                'password' => ['required', 'string', 'max:72', Password::min(12)->letters()->numbers()],
            ]),
        ], ['whatsapp.required' => 'Informe seu WhatsApp com DDD.']);
        $activated = $this->registration->start($data, $request->user());
        if ($activated !== null) {
            return $this->enterSchool($request, ...$activated);
        }

        return redirect()->route('partner.check');
    }

    public function check(PartnerRegistrationCodes $codes): View
    {
        $row = $codes->current();
        $viaWhatsApp = $row->email_verified_at !== null;

        return view('filament.partner-registration', [
            'viaWhatsApp' => $viaWhatsApp,
            'masked' => $viaWhatsApp ? Str::mask($row->whatsapp, '*', 0, -4) : Str::mask($row->email, '*', 1, -4),
            'schoolName' => $row->school_name,
            'expired' => $codes->expired($row),
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $input = $request->validate(['code' => ['required', 'string', 'regex:/\A[0-9]{6}\z/']], [
            'code.*' => 'Digite os seis dígitos do código.',
        ]);
        $activated = $this->registration->verifyCode($input['code'], $request->user());

        return $activated ? $this->enterSchool($request, ...$activated) : redirect()->route('partner.check');
    }

    public function resend(PartnerRegistrationCodes $codes): RedirectResponse
    {
        $codes->send($codes->current());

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
