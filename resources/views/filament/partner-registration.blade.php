<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Minha escola · EduFlow</title>
    @vite('resources/css/filament/admin/theme.css')
</head>
<body class="fi-body">
<header class="flex items-center justify-between gap-3 bg-[#0f233b] px-5 py-4 text-white sm:px-12">
    <strong class="flex gap-2 text-2xl"><x-heroicon-o-book-open class="size-8"/> EduFlow</strong>
    @guest
        <span><span class="hidden sm:inline">Já tem uma conta?</span> <a class="inline-block rounded-lg border px-5 py-2.5" href="{{ route('filament.admin.auth.login') }}">Entrar</a></span>
    @endguest
</header>
@php($showSteps = !isset($viaWhatsApp) && !isset($token) && !session('return_to_credits'))
<main @class(['partner mx-auto p-3 sm:p-6', 'max-w-5xl' => $showSteps, 'max-w-xl' => !$showSteps])>
<div @class(['panel grid items-center gap-6', 'lg:grid-cols-[3fr_2fr]' => $showSteps])>
<section class="min-w-0 space-y-4">
    @if(isset($viaWhatsApp))
        <header class="space-y-2">
            <p class="font-semibold text-blue-700 dark:text-blue-300">Confirmação {{ $viaWhatsApp ? 2 : 1 }} de 2</p>
            <h1>{{ $viaWhatsApp ? 'Confirme seu WhatsApp' : 'Confira seu e-mail' }}</h1>
            @if($viaWhatsApp)
                <p class="flex items-center gap-2 text-green-800 dark:text-green-300"><x-heroicon-o-check-circle class="size-5"/> E-mail confirmado</p>
            @endif
        </header>
        @error('code')<p role="alert" id="code-error" class="attention">{{ $message }}</p>@enderror
        @if($expired)
            <p>Peça um novo código para <strong>{{ $masked }}</strong> e continue o cadastro de {{ $schoolName }}.</p>
        @else
            <p role="status">{{ session('resent') ? 'Reenviamos' : 'Enviamos' }} um código para <strong>{{ $masked }}</strong>.
                Use o código mais recente em até 10 minutos.
            </p>
            <form method="post" class="space-y-4" action="{{ route('partner.verify') }}">
                @csrf
                <div class="space-y-1">
                    <label for="code">Código de 6 dígitos do {{ $viaWhatsApp ? 'WhatsApp' : 'e-mail' }}</label>
                    <small id="paste-help" hidden>Ao colar os 6 dígitos, você confirma o código automaticamente.</small>
                    <input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code"
                        aria-describedby="paste-help{{ $errors->has('code') ? ' code-error' : '' }}" @if($errors->has('code')) aria-invalid="true" @endif
                        class="text-center font-mono text-2xl tracking-[0.25em]" required autofocus>
                </div>
                @unless($viaWhatsApp)
                    <p>Depois de confirmar o e-mail, você receberá outro código pelo WhatsApp.</p>
                @endunless
                <button id="confirm-code" class="primary w-full" data-pending="Verificando…">
                    {{ !$viaWhatsApp ? 'Confirmar e-mail e continuar' : (session('return_to_credits') ? 'Confirmar e ver pacotes' : 'Confirmar e escolher cursos') }}
                </button>
            </form>
            <details class="rounded-xl bg-(--admin-primary-soft) px-4">
                <summary><x-heroicon-o-question-mark-circle class="size-5"/> Não recebeu o código?</summary>
                <p class="pb-3">{{ $viaWhatsApp ? 'Confira o final do número acima e sua conexão com a internet.' : 'Veja se o e-mail está na pasta de spam ou na lixeira.' }}
                    Se pedir outro código, o anterior deixará de funcionar.
                </p>
            </details>
        @endif
        <form method="post" action="{{ route('partner.resend') }}">
            @csrf
            <button class="{{ $expired ? 'primary' : 'secondary' }} w-full" data-pending="Reenviando…">Reenviar código por {{ $viaWhatsApp ? 'WhatsApp' : 'e-mail' }}</button>
        </form>
        <div class="border-t border-(--admin-border) pt-2 text-center">
            <small>Informou algum dado errado? Preencha o cadastro novamente para receber novos códigos.</small>
            <a href="{{ route('partner.create', session('return_to_credits') ? ['origem' => 'creditos'] : []) }}">Corrigir dados do cadastro</a>
        </div>
    @elseif($expired ?? false)
        <h1>Este link venceu</h1>
        <p>Peça um novo link a quem enviou o convite.</p>
    @elseif(isset($token))
        <h1>Confirme seu acesso</h1>
        <p class="notice">{{ $pending->school_name }}</p>
        @if($wrongAccount)
            <p>Este link é para outra conta. Saia da conta atual e abra novamente o link do e-mail.</p>
            <form method="post" action="{{ route('filament.admin.auth.logout') }}">
                @csrf
                <button class="primary w-full">Sair da conta atual</button>
            </form>
        @elseif($existing && !auth()->check())
            <p>Entre com a conta que recebeu o e-mail para concluir a confirmação.</p>
            <a class="primary w-full" href="{{ route('filament.admin.auth.login') }}">Entrar para confirmar</a>
        @else
            <form method="post" action="{{ route('partner.activate',$token) }}" class="space-y-4">
                @csrf
                @if(!$existing)
                    @include('filament.partner-registration-password')
                @endif
                <button class="primary w-full" data-pending="Confirmando…">Confirmar e acessar a escola</button>
            </form>
        @endif
    @else
        <h1>{{ auth()->check()?'Qual é o nome da sua escola?':'Crie sua escola grátis' }}</h1>
        @if(session('return_to_credits'))
            <p class="notice">Você voltará aos pacotes de créditos após o cadastro.</p>
        @else
            <p>Escolha os cursos sem cartão. Você só precisa de créditos para matricular alunos em cursos licenciados.</p>
        @endif
        @if($autoConfirm)
            <small>Confirmação automática no ambiente local. Você entrará sem receber códigos.</small>
        @elseif(!$canSend)
            <p role="alert" class="attention">O envio de confirmações está temporariamente indisponível. Tente novamente mais tarde.</p>
        @else
            <p class="notice">Confirme seu cadastro com dois códigos. O primeiro chega por e-mail e o segundo pelo WhatsApp.</p>
        @endif
        @error('code')<p role="alert" class="attention">{{ $message }}</p>@enderror
        @auth
            @error('email')<p role="alert" class="attention">{{ $message }}</p>@enderror
        @endauth
        <form method="post" class="space-y-4" action="{{ route('partner.store') }}">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                @guest
                    <div class="space-y-1">
                        <label for="name">Seu nome</label>
                        <input id="name" name="name" autocomplete="name" required maxlength="255" value="{{ old('name') }}" class="text-base"
                            @if($errors->has('name')) aria-invalid="true" aria-describedby="name-error" @endif>
                        @error('name')<p id="name-error" role="alert" class="text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                    </div>
                @endguest
                <div @class(['space-y-1', 'sm:col-span-2' => $autoConfirm && auth()->check()])>
                    <label for="school">Nome da escola</label>
                    <input id="school" name="school_name" autocomplete="organization" required maxlength="255" value="{{ old('school_name') }}" class="text-base"
                        @if($showSteps) oninput="document.getElementById('preview').textContent=this.value||'Sua escola'" @endif
                        @if($errors->has('school_name')) aria-invalid="true" aria-describedby="school-error" @endif>
                    @error('school_name')<p id="school-error" role="alert" class="text-red-700 dark:text-red-300">Informe o nome da escola com até 255 caracteres.</p>@enderror
                </div>
                @guest
                    <div @class(['space-y-1', 'sm:col-span-2' => $autoConfirm])>
                        <label for="email">Seu e-mail</label>
                        <input id="email" type="email" name="email" required autocomplete="email" maxlength="255" value="{{ old('email') }}" class="text-base"
                            @if($errors->has('email')) aria-invalid="true" aria-describedby="email-error" @endif>
                        @error('email')<p id="email-error" role="alert" class="text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                    </div>
                @endguest
                @unless($autoConfirm)
                    <div class="space-y-1">
                        <label for="whatsapp">Seu WhatsApp com DDD</label>
                        <input id="whatsapp" type="tel" name="whatsapp" autocomplete="tel" placeholder="(11) 99999-9999" required maxlength="40" value="{{ old('whatsapp') }}" class="text-base"
                            @if($errors->has('whatsapp')) aria-invalid="true" aria-describedby="whatsapp-error" @endif>
                        @error('whatsapp')<p id="whatsapp-error" role="alert" class="text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                    </div>
                @endunless
            </div>
            @guest
                @include('filament.partner-registration-password')
            @endguest
            <button class="primary w-full" data-pending="Aguarde…" @disabled(!$autoConfirm && !$canSend)>
                {{ $autoConfirm ? 'Criar minha escola grátis' : 'Receber código por e-mail' }}
            </button>
        </form>
    @endif
    @if(!isset($viaWhatsApp))
        @guest<a href="{{ route('filament.admin.auth.password-reset.request') }}">Recuperar senha</a>@endguest
    @endif
</section>
@if($showSteps)
    <aside class="grid min-w-0 gap-5 rounded-2xl bg-(--admin-primary-soft) p-5 sm:p-7">
        <div class="flex items-center gap-3 border-b border-(--admin-primary-border) pb-5">
            <x-heroicon-o-academic-cap class="size-10 shrink-0 text-(--admin-primary)"/>
            <strong class="text-xl" id="preview">{{ old('school_name') ?: 'Sua escola' }}</strong>
        </div>
        <h2>Depois do cadastro</h2>
        <ol class="grid gap-4">
            @foreach(['Escolha os cursos que quer vender.', 'Cole o link do checkout, informe o código Pix ou escolha a matrícula manual.', 'Publique e compartilhe a página do curso.'] as $step)
                <li class="flex items-start gap-3 text-base">
                    <span class="grid size-7 shrink-0 place-items-center rounded-full bg-blue-700 text-sm font-semibold text-white">{{ $loop->iteration }}</span>
                    {{ $step }}
                </li>
            @endforeach
        </ol>
    </aside>
@endif
</div>
</main>
<script>
    let sending = false;
    const code = document.getElementById('code');
    if (code?.form.requestSubmit) {
        document.getElementById('paste-help').hidden = false;
        code.addEventListener('paste', event => {
            if (sending) return event.preventDefault();
            const pasted = event.clipboardData?.getData('text');
            if (!/^[0-9]{6}$/.test(pasted) || code.selectionStart !== 0 || code.selectionEnd !== code.value.length) return;
            event.preventDefault();
            code.value = pasted;
            code.form.requestSubmit(document.getElementById('confirm-code'));
        });
    }

    const buttons = document.querySelectorAll('button[data-pending]:enabled');
    document.addEventListener('submit', event => {
        if (sending) return event.preventDefault();
        sending = true;
        buttons.forEach(button => button.disabled = true);
        if (event.submitter?.dataset.pending) {
            event.submitter.dataset.label = event.submitter.textContent;
            event.submitter.textContent = event.submitter.dataset.pending;
        }
    });
    window.addEventListener('pageshow', () => {
        sending = false;
        buttons.forEach(button => {
            button.disabled = false;
            if (button.dataset.label) button.textContent = button.dataset.label;
        });
    });
</script>
</body>
</html>
