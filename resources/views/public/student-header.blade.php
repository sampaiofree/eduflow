<header class="border-b border-slate-200 bg-white">
    <div class="mx-auto flex min-h-20 max-w-5xl items-center justify-between gap-4 px-4 py-3">
        <div class="min-w-0 flex-1 text-lg font-bold text-brand-ink">
            @if($school->logo_path)
                <div x-data="{ failed: false }">
                    <img class="h-11 max-w-full object-contain object-left" src="{{ route('student.logo', $school->slug) }}" alt="{{ $school->name }}" x-show="!failed" x-on:error="failed = true">
                    <span x-cloak x-show="failed">{{ $school->name }}</span>
                </div>
            @else
                {{ $school->name }}
            @endif
        </div>
        <nav class="flex shrink-0 items-center gap-2" aria-label="{{ $authenticated ? 'Conta do aluno' : 'Ajuda' }}">
            @if($school->whatsapp)
                <a href="https://wa.me/{{ $school->whatsapp }}" class="student-secondary" aria-label="Ajuda pelo WhatsApp da {{ $school->name }}" rel="noopener noreferrer">Ajuda</a>
            @endif
            @if($authenticated)
                <details class="relative">
                    <summary class="student-secondary">Conta</summary>
                    <div class="absolute right-0 z-20 mt-2 grid w-48 gap-1 rounded-xl border border-slate-200 bg-white p-2 shadow-sm">
                        <a class="student-secondary justify-start" href="{{ route('student.courses', $school->slug) }}">Meus Cursos</a>
                        <a class="student-secondary justify-start" href="{{ route('student.change', $school->slug) }}">Alterar senha</a>
                        <form method="POST" action="{{ route('student.logout', $school->slug) }}">
                            @csrf
                            <button type="submit" class="student-secondary w-full justify-start">Sair</button>
                        </form>
                    </div>
                </details>
            @endif
        </nav>
    </div>
</header>
