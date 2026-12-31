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
<main class="partner mx-auto max-w-5xl p-3 sm:p-6">
<div class="panel grid items-center gap-6 md:grid-cols-2">
<section class="space-y-3">
    @if($errors->any())
        <p role="alert" class="text-red-700">{{ $errors->first() }}</p>
    @endif
    @if(isset($viaWhatsApp))
        <p class="text-sm font-semibold text-blue-700">Etapa {{ $viaWhatsApp ? 2 : 1 }} de 2</p>
        <h1>{{ $viaWhatsApp ? 'Confirme seu WhatsApp' : 'Confira seu e-mail' }}</h1>
        @if($viaWhatsApp)
            <p class="flex items-center gap-2"><x-heroicon-o-check-circle class="size-5 text-green-700"/> E-mail confirmado</p>
        @endif
        @if($expired)
            <p>Peça um novo código para {{ $masked }} e continue o cadastro.</p>
        @else
            <p role="status">{{ session('resent') ? 'Reenviamos' : 'Enviamos' }} um código para <strong>{{ $masked }}</strong>. Ele vale por 10 minutos.</p>
            <form method="post" class="space-y-3" action="{{ route('partner.verify') }}">
                @csrf
                <label>Código de 6 dígitos
                    <input name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code"
                        class="text-center font-mono text-2xl tracking-[0.25em]" required autofocus>
                </label>
                <button class="primary w-full">{{ $viaWhatsApp ? 'Confirmar e acessar a escola' : 'Confirmar e-mail e continuar' }}</button>
            </form>
        @endif
        <form method="post" action="{{ route('partner.resend') }}">
            @csrf
            <button class="{{ $expired ? 'primary' : 'secondary' }} w-full">Reenviar código por {{ $viaWhatsApp ? 'WhatsApp' : 'e-mail' }}</button>
        </form>
        <a class="inline-block text-sm" href="{{ route('partner.create', session('return_to_credits') ? ['origem' => 'creditos'] : []) }}">Corrigir dados do cadastro</a>
    @elseif($expired ?? false)
        <h1>Este link venceu</h1>
        <p>Solicite outro link com quem enviou o convite.</p>
    @elseif(isset($token))
        <h1>Confirme seu acesso</h1>
        <p>{{ $pending->school_name }}</p>
        @if($wrongAccount)
            <p>Este link é para outra conta. Saia da conta atual e abra novamente o link do e-mail.</p>
            <form method="post" action="{{ route('filament.admin.auth.logout') }}">
                @csrf
                <button class="primary">Sair da conta atual</button>
            </form>
        @elseif($existing && !auth()->check())
            <p>Entre com a conta que recebeu o e-mail para concluir a confirmação.</p>
            <a class="primary" href="{{ route('filament.admin.auth.login') }}">Entrar para confirmar</a>
        @else
            <form method="post" action="{{ route('partner.activate',$token) }}" class="space-y-4">
                @csrf
                @if(!$existing)
                    <label>Crie uma senha<input type="password" name="password" required minlength="12" maxlength="72"></label>
                    <p>Use 12 ou mais caracteres com letras e números.</p>
                @endif
                <button class="primary">Confirmar e acessar a escola</button>
            </form>
        @endif
    @else
        <h1>{{ auth()->check()?'Qual é o nome da sua escola?':'Crie sua escola grátis' }}</h1>
        @if($autoConfirm)
            <small>Confirmação automática no ambiente local. Você entrará sem receber códigos.</small>
        @elseif(!$canSend)
            <p role="alert" class="attention">O envio de confirmações está temporariamente indisponível. Tente novamente mais tarde.</p>
        @endif
        <form method="post" class="space-y-3" action="{{ route('partner.store') }}">@csrf
            @guest
                <label>Seu nome<input name="name" autocomplete="name" required maxlength="255" value="{{ old('name') }}"></label>
                <label>Seu e-mail<input type="email" name="email" required autocomplete="email" maxlength="255" value="{{ old('email') }}"></label>
                <div>
                    <label for="password">Crie uma senha</label>
                    <div class="relative"><input id="password" type="password" name="password" autocomplete="new-password" required minlength="12" maxlength="72" class="pr-24!" aria-describedby="password-rule">
                        <button type="button" class="absolute right-2 top-0 text-blue-700" onclick="const field=document.getElementById('password');field.type=field.type==='text'?'password':'text';this.textContent=field.type==='text'?'Ocultar':'Mostrar'">Mostrar</button>
                    </div>
                    <small id="password-rule">Use 12 ou mais caracteres com letras e números.</small>
                </div>
            @endguest
            @unless($autoConfirm)
                <label>Seu WhatsApp com DDD<input type="tel" name="whatsapp" autocomplete="tel" placeholder="(11) 99999-9999" required maxlength="40" value="{{ old('whatsapp') }}"></label>
            @endunless
            <label>Nome da escola<input id="school" name="school_name" autocomplete="organization" required maxlength="255" value="{{ old('school_name') }}" oninput="document.getElementById('preview').textContent=this.value||'Sua escola'"></label>
            <p class="text-sm">Escolha cursos sem cartão. Você só precisa de créditos para matricular alunos em cursos licenciados.</p>
            <button class="primary w-full" @disabled(!$autoConfirm && !$canSend)>{{ auth()->check()?'Criar minha escola grátis':'Criar conta e escola grátis' }} →</button>
            @if(!$autoConfirm && $canSend)
                <small>Você receberá um código por e-mail. Depois de confirmá-lo, enviaremos outro pelo WhatsApp.</small>
            @endif
        </form>
    @endif
    @if(!isset($viaWhatsApp))
        @guest<a href="{{ route('filament.admin.auth.password-reset.request') }}">Recuperar senha</a>@endguest
    @endif
</section>
<aside class="space-y-5 rounded-2xl bg-blue-50 p-6 text-slate-900 md:p-10">
    <div class="rounded-xl bg-white p-6 text-center shadow-sm"><x-heroicon-o-academic-cap class="mx-auto size-20 text-blue-700"/><strong class="text-2xl wrap-anywhere" id="preview">{{ $schoolName ?? $pending->school_name ?? old('school_name','Sua escola') }}</strong></div>
    <h2>Depois do cadastro</h2>
    @foreach(['Escolha seus cursos','Personalize sua escola','Prepare suas vendas'] as $step)
        <p class="flex gap-3 text-lg"><x-heroicon-o-check class="size-6 text-blue-700"/>{{ $step }}</p>
    @endforeach
</aside>
</div>
</main>
</body>
</html>
