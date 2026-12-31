<!DOCTYPE html>
<html lang="pt-BR" @if(isset($school)) style="--school-primary: {{ $school->primary_color }}; --school-cta: {{ $school->cta_color }}; --cta-foreground: {{ app(\App\Services\BrandColor::class)->foreground($school->cta_color) }};" @endif><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer"><title>{{ ($globalCredits ?? 0) ? 'Créditos globais' : 'Ativação de licença' }} · EduFlow</title>@vite('resources/css/app.css')</head>
<body class="bg-slate-50 text-slate-900 antialiased"><main class="mx-auto max-w-lg px-5 py-10"><section class="grid gap-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
    @if(session('licensing_message'))<p role="status" class="rounded-lg bg-green-50 p-3 text-green-900">{{ session('licensing_message') }}</p>@endif
    @if($errors->any())<ul role="alert" class="rounded-lg bg-red-50 p-3 text-red-800">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
    @if($mode === 'free')
        <p class="font-semibold">{{ $school->name }}</p><h1 class="text-2xl font-bold">Resgatar {{ $package->quantity }} créditos</h1><p>Informe seus dados para receber o convite de ativação por e-mail.</p>
        <form method="POST" action="{{ route('licensing.free.request', [$offer->public_key, $package->id]) }}" class="grid gap-4">@csrf
            @foreach(['name' => 'Nome', 'email' => 'E-mail', 'phone' => 'WhatsApp', 'document' => 'CPF ou CNPJ'] as $field => $label)
                <label class="grid gap-1 text-sm font-semibold">{{ $label }}<input class="rounded-lg border border-slate-300 p-3 text-base" type="{{ $field === 'email' ? 'email' : 'text' }}" name="{{ $field }}" required value="{{ $field === 'document' ? '' : old($field) }}"></label>
            @endforeach
            <button class="button-primary w-full" type="submit">Receber convite</button>
        </form>
    @else
        <h1 class="text-2xl font-bold">{{ $globalCredits ? 'Receber créditos globais' : 'Ativar minha licença' }}</h1>
        @if(!$order)<p>Este convite expirou ou já foi utilizado.</p><form method="POST" action="{{ route('licensing.claim.resend', $token) }}">@csrf<button class="rounded-lg bg-blue-700 p-3 text-white" type="submit">Reenviar convite</button></form>
        @elseif($wrongAccount)<p>Saia da conta atual para continuar a ativação com a conta correspondente ao convite.</p><form method="POST" action="{{ route('filament.admin.auth.logout') }}">@csrf<button type="submit" class="button-primary w-full">Sair da conta atual</button></form>
        @elseif($needsLogin)<p>Entre com sua conta EduFlow para continuar a ativação.</p><a class="rounded-lg bg-blue-700 p-3 text-center text-white" href="{{ route('filament.admin.auth.login') }}">Entrar</a>
        @elseif($globalCredits && $schools->isEmpty() && !$canRegister)
            <p>Para receber os créditos, o e-mail da compra precisa estar vinculado a uma escola parceira ativa. Peça à equipe do EduFlow que confira seu cadastro e depois reabra o convite.</p>
        @else
            <form method="POST" action="{{ route('licensing.claim.activate', $token) }}" class="grid gap-4">@csrf
                @if($globalCredits)
                    <p>Ao confirmar, você adiciona <strong>{{ $globalCredits }} {{ $globalCredits === 1 ? 'crédito global' : 'créditos globais' }}</strong> ao saldo da {{ $canRegister ? 'sua nova escola' : 'escola escolhida' }}.</p>
                    @if($bonusCredits)
                        <p>Desse total, {{ $bonusCredits }} {{ $bonusCredits === 1 ? 'crédito é' : 'créditos são' }} de bônus.</p>
                    @endif
                    @if($canRegister)
                        <p>O e-mail da compra será usado para acessar sua escola.</p>
                        <label class="grid gap-1">Nome da escola
                            <input class="rounded-lg border border-slate-300 p-3" name="school_name" autocomplete="organization" value="{{ old('school_name') }}" maxlength="255" required>
                        </label>
                        @unless($existing)
                            <p class="text-sm text-slate-600">Use uma senha de 12 a 72 caracteres com letras e números.</p>
                        @endunless
                    @elseif($schools->count() === 1)
                        <p class="rounded-lg bg-slate-50 p-3">Escola de destino<br><strong>{{ $schools->first()->name }}</strong> ({{ $schools->first()->slug }})</p>
                        <input type="hidden" name="school_id" value="{{ $schools->first()->id }}">
                    @endif
                @endif
                @if(!$existing)<label class="grid gap-1">Crie sua senha<input class="rounded-lg border border-slate-300 p-3" type="password" autocomplete="new-password" name="password" required></label><label class="grid gap-1">Confirme sua senha<input class="rounded-lg border border-slate-300 p-3" type="password" autocomplete="new-password" name="password_confirmation" required></label>@endif
                @if($schools->count() > 1)<label class="grid gap-1">Em qual escola você quer usar estes créditos?<select name="school_id" class="rounded-lg border border-slate-300 p-3" required><option value="">Selecione</option>@foreach($schools as $school)<option value="{{ $school->id }}">{{ $school->name }} ({{ $school->slug }})</option>@endforeach</select></label>@endif
                <button type="submit" class="button-primary w-full">{{ $canRegister ? 'Criar escola e receber créditos' : ($globalCredits ? 'Confirmar e receber créditos' : 'Ativar licença') }}</button>
            </form>
        @endif
    @endif
</section></main></body></html>
