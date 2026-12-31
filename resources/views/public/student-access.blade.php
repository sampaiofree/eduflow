@extends('public.student-layout', ['authenticated' => $screen === 'change'])

@section('content')
    <div class="student-access-shell">
        <aside class="student-access-aside">
            @include('public.student-header', ['authenticated' => $screen === 'change', 'iconFallback' => $screen === 'login'])
            <div class="student-access-intro">
                @unless($screen === 'login')
                    <span class="student-access-symbol" aria-hidden="true"><i data-lucide="key-round"></i></span>
                @endunless
                <h2 class="text-3xl font-extrabold leading-tight">{{ $screen === 'login' ? 'Sua área de estudos' : (($initialPassword ?? false) ? 'Primeiro acesso?' : 'Seu acesso, com segurança') }}</h2>
                <p class="mt-3 leading-relaxed">{{ $screen === 'login' ? 'Um espaço para aprender e dar o próximo passo na sua formação.' : 'Cuide do seu acesso para continuar seus estudos com tranquilidade.' }}</p>
                <ul class="mt-8 hidden gap-4 text-sm font-medium lg:grid">
                    @foreach(['Acesse seus cursos adquiridos', 'Encontre seus materiais de estudo', 'Consulte seus certificados'] as $benefit)
                        <li class="flex items-center gap-3"><i data-lucide="circle-check" class="size-5 shrink-0" aria-hidden="true"></i>{{ $benefit }}</li>
                    @endforeach
                </ul>
            </div>
        </aside>
        <div class="student-access-content">
            <header class="grid gap-3 text-center">
                <h1 class="text-3xl font-extrabold tracking-tight">{{ $screen === 'login' ? 'Acesse sua conta' : $title }}</h1>
                <p class="text-slate-600">{{ [
                    'login' => 'Entre com seu e-mail ou WhatsApp e sua senha.',
                    'recover' => $usesSupport ? 'Para criar ou recuperar sua senha, peça um código ao suporte da escola pelo WhatsApp.' : 'Informe seu e-mail ou WhatsApp cadastrado para solicitar um código.',
                    'reset' => 'Informe o código recebido e escolha sua nova senha.',
                    'change' => ($initialPassword ?? false) ? 'Escolha uma senha pessoal para continuar.' : 'Confirme sua senha atual e escolha uma nova senha.',
                ][$screen] }}</p>
            </header>
            <div class="grid gap-5">
                @if($usesSupport && in_array($screen, ['login', 'recover'], true))
                    <div class="grid gap-3 rounded-xl bg-brand/7 p-4 text-sm text-brand-ink">
                        @if($screen === 'login')
                            <p><strong>Primeiro acesso ou esqueceu a senha?</strong> Fale com o suporte da escola pelo WhatsApp. O acesso não é enviado automaticamente.</p>
                        @endif
                        @if($school->supportWhatsapp())
                            <a class="student-primary w-full" href="https://wa.me/{{ $school->supportWhatsapp() }}?text={{ rawurlencode('Olá! Preciso de ajuda para acessar minha conta na escola '.$school->name.'.') }}" target="_blank" rel="noopener noreferrer">
                                <i data-lucide="message-circle" class="size-5"></i>Falar com o suporte pelo WhatsApp
                            </a>
                        @else
                            <p>A escola ainda não informou um número de suporte. Entre em contato com o responsável pela matrícula.</p>
                        @endif
                        <a class="text-center font-semibold underline underline-offset-4" href="{{ route('student.reset', $school->slug) }}">Já tenho um código</a>
                    </div>
                @endif
                @unless($usesSupport && $screen === 'recover')
                <form method="POST" action="{{ route('student.'.$screen, $school->slug) }}" class="space-y-4" x-data="{ sending: false }" x-on:submit="if (sending) { $event.preventDefault() } else { sending = true }" x-on:pageshow.window="sending = false">
                    @csrf
                    @if(in_array($screen, ['login', 'recover', 'reset'], true))
                        <div class="grid gap-1.5 text-sm font-medium">
                            <label for="student-identifier">E-mail ou WhatsApp</label>
                            <div class="student-input-wrap">
                                <i data-lucide="mail" aria-hidden="true"></i>
                                <input id="student-identifier" name="identifier" value="{{ old('identifier') }}" autocomplete="username" required maxlength="255" class="student-input" @if($errors->has('identifier')) aria-invalid="true" aria-describedby="identifier-error" @endif>
                            </div>
                            @error('identifier')<span id="identifier-error" class="block text-sm text-red-700">{{ $message }}</span>@enderror
                        </div>
                    @endif
                    @if($screen === 'reset')
                        <div class="grid gap-1.5 text-sm font-medium">
                            <label for="student-code">Código de recuperação</label>
                            <input id="student-code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required class="student-input pr-12" @if($errors->has('code')) aria-invalid="true" aria-describedby="code-error" @endif>
                            @error('code')<span id="code-error" class="block text-sm text-red-700">{{ $message }}</span>@enderror
                        </div>
                    @endif
                    @if($screen === 'change' && ! ($initialPassword ?? false))
                        <div class="grid gap-1.5 text-sm font-medium">
                            <label for="student-current_password">Senha atual</label>
                            <div class="student-input-wrap" x-data="{ visible: false }">
                                <i data-lucide="lock-keyhole" aria-hidden="true"></i>
                                <input id="student-current_password" type="password" :type="visible ? 'text' : 'password'" name="current_password" autocomplete="current-password" maxlength="72" required class="student-input pr-12" @if($errors->has('current_password')) aria-invalid="true" aria-describedby="current_password-error" @endif>
                                <button x-cloak type="button" class="student-password-toggle" x-on:click="visible = !visible" :aria-label="visible ? 'Ocultar senha' : 'Mostrar senha'" :aria-pressed="visible"><i data-lucide="eye" x-show="!visible" aria-hidden="true"></i><i data-lucide="eye-off" x-show="visible" aria-hidden="true"></i></button>
                            </div>
                            @error('current_password')<span id="current_password-error" class="block text-sm text-red-700">{{ $message }}</span>@enderror
                        </div>
                    @endif
                    @if(in_array($screen, ['login', 'change', 'reset'], true))
                        <div class="grid gap-1.5 text-sm font-medium">
                            <label for="student-password">{{ $screen === 'login' ? 'Senha' : 'Nova senha' }}</label>
                            <div class="student-input-wrap" x-data="{ visible: false }">
                                <i data-lucide="lock-keyhole" aria-hidden="true"></i>
                                <input id="student-password" type="password" :type="visible ? 'text' : 'password'" name="password" autocomplete="{{ $screen === 'login' ? 'current-password' : 'new-password' }}" required class="student-input pr-12" @if($errors->has('password')) aria-invalid="true" aria-describedby="password-error" @endif>
                                <button x-cloak type="button" class="student-password-toggle" x-on:click="visible = !visible" :aria-label="visible ? 'Ocultar senha' : 'Mostrar senha'" :aria-pressed="visible"><i data-lucide="eye" x-show="!visible" aria-hidden="true"></i><i data-lucide="eye-off" x-show="visible" aria-hidden="true"></i></button>
                            </div>
                            @error('password')<span id="password-error" class="block text-sm text-red-700">{{ $message }}</span>@enderror
                        </div>
                    @endif
                    @if(in_array($screen, ['change', 'reset'], true))
                        <div class="grid gap-1.5 text-sm font-medium">
                            <label for="student-password_confirmation">Confirme a nova senha</label>
                            <div class="student-input-wrap" x-data="{ visible: false }">
                                <i data-lucide="lock-keyhole" aria-hidden="true"></i>
                                <input id="student-password_confirmation" type="password" :type="visible ? 'text' : 'password'" name="password_confirmation" autocomplete="new-password" required class="student-input pr-12" @if($errors->has('password_confirmation')) aria-invalid="true" aria-describedby="password_confirmation-error" @endif>
                                <button x-cloak type="button" class="student-password-toggle" x-on:click="visible = !visible" :aria-label="visible ? 'Ocultar senha' : 'Mostrar senha'" :aria-pressed="visible"><i data-lucide="eye" x-show="!visible" aria-hidden="true"></i><i data-lucide="eye-off" x-show="visible" aria-hidden="true"></i></button>
                            </div>
                            @error('password_confirmation')<span id="password_confirmation-error" class="block text-sm text-red-700">{{ $message }}</span>@enderror
                        </div>
                        <div class="student-password-tip"><i data-lucide="shield-check" class="size-5 shrink-0" aria-hidden="true"></i><div><p class="font-bold">Dicas para sua senha</p><p class="mt-1">Use ao menos 6 caracteres. Não é obrigatório combinar letras, números ou símbolos.</p></div></div>
                    @endif
                    <button class="student-primary w-full" type="submit" :disabled="sending" :aria-busy="sending">
                        <i data-lucide="{{ $screen === 'login' ? 'log-out' : 'circle-check' }}" class="size-5" aria-hidden="true"></i>
                        <span x-show="!sending">{{ ['login' => 'Entrar', 'recover' => 'Enviar código', 'reset' => 'Redefinir senha', 'change' => ($initialPassword ?? false) ? 'Cadastrar senha e acessar' : 'Salvar nova senha'][$screen] }}</span><span x-cloak x-show="sending">Aguarde…</span>
                    </button>
                </form>
                @endunless
                @if($screen === 'login' && !$usesSupport)
                    <a class="min-h-11 content-center text-center text-sm font-semibold text-brand-ink underline underline-offset-4" href="{{ route('student.recover', $school->slug) }}">Esqueci minha senha</a>
                @elseif($screen === 'reset')
                    <a class="min-h-11 content-center text-center text-sm font-semibold text-brand-ink underline underline-offset-4" href="{{ route('student.recover', $school->slug) }}">Solicitar outro código</a>
                @elseif($screen === 'recover')
                    <a class="min-h-11 content-center text-center text-sm font-semibold text-brand-ink underline underline-offset-4" href="{{ route('student.login', $school->slug) }}">Voltar para o login</a>
                @elseif($screen === 'change' && ($initialPassword ?? false))
                    <a class="min-h-11 content-center text-center text-sm font-semibold text-brand-ink underline underline-offset-4" href="{{ route('student.recover', $school->slug) }}">Recuperar acesso</a>
                @elseif($screen === 'change')
                    <a class="min-h-11 content-center text-center text-sm font-semibold text-brand-ink underline underline-offset-4" href="{{ route('student.courses', $school->slug) }}">Voltar para Meus Cursos</a>
                @endif
            </div>
        </div>
    </div>
@endsection
