<!DOCTYPE html>
<html lang="pt-BR" style="--school-primary: {{ $school->primary_color }}; --school-primary-ink: {{ $brandInk }};">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · {{ $school->name }}</title>
    @vite('resources/css/app.css')
</head>
<body class="bg-slate-50 text-slate-900 antialiased">
    <main class="mx-auto max-w-md px-5 py-10 sm:py-16">
        <div class="space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            @if($school->logo_path)
                <img class="h-12 max-w-full object-contain object-left" src="{{ route('student.logo', $school->slug) }}" alt="{{ $school->name }}">
            @else
                <p class="font-bold text-brand-ink">{{ $school->name }}</p>
            @endif
            <h1 class="text-2xl font-bold">{{ $title }}</h1>
            @if(session('status'))
                <p role="status" class="rounded-lg bg-blue-50 p-3 text-sm text-blue-900">{{ session('status') }}</p>
            @endif
            @if($errors->any())
                <ul role="alert" class="space-y-1 rounded-lg bg-red-50 p-3 text-sm text-red-900">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif

            @if($screen === 'courses')
                <ul class="space-y-3">
                    @forelse($courses as $course)
                        <li>
                            <a class="block rounded-lg border border-slate-200 p-4 font-semibold text-brand-ink hover:underline" href="{{ route('student.study.course', ['studentSchool' => $school->slug, 'course' => $course->slug]) }}">
                                {{ $course->title }}
                            </a>
                        </li>
                    @empty
                        <li class="text-sm text-slate-600">Você ainda não tem cursos disponíveis nesta escola.</li>
                    @endforelse
                </ul>
                @if($issuedCertificates->isNotEmpty())
                    <section class="space-y-3" aria-labelledby="issued-title">
                        <h2 id="issued-title" class="text-lg font-bold">Certificados emitidos</h2>
                        <ul class="space-y-3">
                            @foreach($issuedCertificates as $issuedCertificate)
                                <li>
                                    <a class="block rounded-lg border border-slate-200 p-4 text-brand-ink hover:underline" href="{{ route('student.certificates.show', ['studentSchool' => $school->slug, 'issuedCertificate' => $issuedCertificate->id]) }}">
                                        <span class="block font-semibold">{{ $issuedCertificate->certificate_title_snapshot }}</span>
                                        <span class="text-sm">{{ $issuedCertificate->course_title_snapshot }}</span>
                                        @if($issuedCertificate->status === 'disabled')
                                            <span class="block text-sm">Desativado — imagens e downloads indisponíveis.</span>
                                        @endif
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            @endif
            <form method="POST" action="{{ route('student.'.($screen === 'courses' ? 'logout' : $screen), $school->slug) }}" class="space-y-4">
                @csrf
                @if(in_array($screen, ['login', 'recover', 'reset'], true))
                    <label class="block space-y-1 text-sm font-medium">
                        <span>E-mail ou WhatsApp</span>
                        <input name="identifier" value="{{ old('identifier') }}" autocomplete="username" required maxlength="255" class="block w-full rounded-lg border border-slate-300 px-3 py-2">
                    </label>
                @endif
                @if($screen === 'reset')
                    <label class="block space-y-1 text-sm font-medium">
                        <span>Código de recuperação</span>
                        <input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required class="block w-full rounded-lg border border-slate-300 px-3 py-2">
                    </label>
                @endif
                @if($screen === 'change')
                    <label class="block space-y-1 text-sm font-medium">
                        <span>Senha atual</span>
                        <input type="password" name="current_password" autocomplete="current-password" maxlength="72" required class="block w-full rounded-lg border border-slate-300 px-3 py-2">
                    </label>
                @endif
                @if(in_array($screen, ['login', 'change', 'reset'], true))
                    <label class="block space-y-1 text-sm font-medium">
                        <span>{{ $screen === 'login' ? 'Senha' : 'Nova senha' }}</span>
                        <input type="password" name="password" autocomplete="{{ $screen === 'login' ? 'current-password' : 'new-password' }}" required class="block w-full rounded-lg border border-slate-300 px-3 py-2">
                    </label>
                @endif
                @if(in_array($screen, ['change', 'reset'], true))
                    <label class="block space-y-1 text-sm font-medium">
                        <span>Confirme a nova senha</span>
                        <input type="password" name="password_confirmation" autocomplete="new-password" required class="block w-full rounded-lg border border-slate-300 px-3 py-2">
                    </label>
                    <p class="text-sm text-slate-600">Use ao menos 12 caracteres, com letras e números.</p>
                @endif
                <button class="w-full rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-700" type="submit">
                    {{ ['login' => 'Entrar', 'recover' => 'Enviar código', 'reset' => 'Redefinir senha', 'change' => 'Salvar nova senha', 'courses' => 'Sair'][$screen] }}
                </button>
            </form>
            @if($screen === 'login')
                <a class="text-sm font-semibold text-brand-ink underline" href="{{ route('student.recover', $school->slug) }}">Esqueci minha senha</a>
            @elseif($screen === 'reset')
                <a class="text-sm font-semibold text-brand-ink underline" href="{{ route('student.recover', $school->slug) }}">Solicitar outro código</a>
            @elseif($screen === 'recover')
                <a class="text-sm font-semibold text-brand-ink underline" href="{{ route('student.login', $school->slug) }}">Voltar para o login</a>
            @elseif($screen === 'courses')
                <a class="text-sm font-semibold text-brand-ink underline" href="{{ route('student.change', $school->slug) }}">Alterar senha</a>
            @elseif($screen === 'change')
                <a class="text-sm font-semibold text-brand-ink underline" href="{{ route('student.courses', $school->slug) }}">Voltar para Meus Cursos</a>
            @endif
        </div>
    </main>
</body>
</html>
