@extends('public.student-layout', ['authenticated' => $screen === 'change'])

@section('content')
    <div class="mx-auto grid max-w-md gap-6">
        <header class="grid gap-2">
            <h1 class="text-2xl font-extrabold">{{ $screen === 'login' ? 'Acesse sua área do aluno' : $title }}</h1>
            <p class="text-slate-600">{{ [
                'login' => 'Entre com seu e-mail ou WhatsApp e sua senha.',
                'recover' => 'Informe seu e-mail ou WhatsApp cadastrado para solicitar um código.',
                'reset' => 'Informe o código recebido e escolha sua nova senha.',
                'change' => ($initialPassword ?? false) ? 'Escolha uma senha pessoal para continuar.' : 'Confirme sua senha atual e escolha uma nova senha.',
            ][$screen] }}</p>
        </header>
        <div class="student-panel grid gap-5 sm:p-6">
            <form method="POST" action="{{ route('student.'.$screen, $school->slug) }}" class="space-y-4" x-data="{ sending: false }" x-on:submit="if (sending) { $event.preventDefault() } else { sending = true }" x-on:pageshow.window="sending = false">
                @csrf
                @if(in_array($screen, ['login', 'recover', 'reset'], true))
                    <label class="block space-y-1 text-sm font-medium">
                        <span>E-mail ou WhatsApp</span>
                        <input name="identifier" value="{{ old('identifier') }}" autocomplete="username" required maxlength="255" class="block w-full rounded-lg border border-slate-300 px-3 py-2" @if($errors->has('identifier')) aria-invalid="true" aria-describedby="identifier-error" @endif>
                        @error('identifier')<span id="identifier-error" class="block text-sm text-red-700">{{ $message }}</span>@enderror
                    </label>
                @endif
                @if($screen === 'reset')
                    <label class="block space-y-1 text-sm font-medium">
                        <span>Código de recuperação</span>
                        <input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required class="block w-full rounded-lg border border-slate-300 px-3 py-2" @if($errors->has('code')) aria-invalid="true" aria-describedby="code-error" @endif>
                        @error('code')<span id="code-error" class="block text-sm text-red-700">{{ $message }}</span>@enderror
                    </label>
                @endif
                @if($screen === 'change' && ! ($initialPassword ?? false))
                    <label class="block space-y-1 text-sm font-medium">
                        <span>Senha atual</span>
                        <input type="password" name="current_password" autocomplete="current-password" maxlength="72" required class="block w-full rounded-lg border border-slate-300 px-3 py-2" @if($errors->has('current_password')) aria-invalid="true" aria-describedby="current_password-error" @endif>
                        @error('current_password')<span id="current_password-error" class="block text-sm text-red-700">{{ $message }}</span>@enderror
                    </label>
                @endif
                @if(in_array($screen, ['login', 'change', 'reset'], true))
                    <label class="block space-y-1 text-sm font-medium">
                        <span>{{ $screen === 'login' ? 'Senha' : 'Nova senha' }}</span>
                        <input type="password" name="password" autocomplete="{{ $screen === 'login' ? 'current-password' : 'new-password' }}" required class="block w-full rounded-lg border border-slate-300 px-3 py-2" @if($errors->has('password')) aria-invalid="true" aria-describedby="password-error" @endif>
                        @error('password')<span id="password-error" class="block text-sm text-red-700">{{ $message }}</span>@enderror
                    </label>
                @endif
                @if(in_array($screen, ['change', 'reset'], true))
                    <label class="block space-y-1 text-sm font-medium">
                        <span>Confirme a nova senha</span>
                        <input type="password" name="password_confirmation" autocomplete="new-password" required class="block w-full rounded-lg border border-slate-300 px-3 py-2" @if($errors->has('password_confirmation')) aria-invalid="true" aria-describedby="password_confirmation-error" @endif>
                        @error('password_confirmation')<span id="password_confirmation-error" class="block text-sm text-red-700">{{ $message }}</span>@enderror
                    </label>
                    <p class="text-sm text-slate-600">Use ao menos 6 caracteres. Não é obrigatório combinar letras, números ou símbolos.</p>
                @endif
                <button class="student-primary w-full" type="submit" :disabled="sending" :aria-busy="sending">
                    {{ ['login' => 'Entrar', 'recover' => 'Enviar código', 'reset' => 'Redefinir senha', 'change' => 'Salvar nova senha'][$screen] }}
                </button>
            </form>
            @if($screen === 'login')
                <a class="text-sm font-semibold text-brand-ink underline" href="{{ route('student.recover', $school->slug) }}">Esqueci minha senha</a>
            @elseif($screen === 'reset')
                <a class="text-sm font-semibold text-brand-ink underline" href="{{ route('student.recover', $school->slug) }}">Solicitar outro código</a>
            @elseif($screen === 'recover')
                <a class="text-sm font-semibold text-brand-ink underline" href="{{ route('student.login', $school->slug) }}">Voltar para o login</a>
            @elseif($screen === 'change' && ($initialPassword ?? false))
                <a class="text-sm font-semibold text-brand-ink underline" href="{{ route('student.recover', $school->slug) }}">Recuperar acesso</a>
            @elseif($screen === 'change')
                <a class="text-sm font-semibold text-brand-ink underline" href="{{ route('student.courses', $school->slug) }}">Voltar para Meus Cursos</a>
            @endif
        </div>
    </div>
@endsection
