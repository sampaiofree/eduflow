<header class="student-header">
    <div class="mx-auto flex min-h-20 max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-8">
        <div class="student-brand min-w-0 text-lg font-bold">
            @if($school->logo_path)
                <div x-data="{ failed: false }">
                    <img class="h-12 max-w-48 rounded-lg bg-white p-1.5 object-contain object-left" src="{{ route('student.logo', $school->slug) }}" alt="{{ $school->name }}" x-show="!failed" x-on:error="failed = true">
                    <span x-cloak x-show="failed">{{ $school->name }}</span>
                </div>
            @else
                {{ $school->name }}
            @endif
        </div>
        <nav class="flex flex-wrap items-center gap-2" aria-label="{{ $authenticated ? 'Conta do aluno' : 'Ajuda' }}">
            @if($school->whatsapp)
                <a href="https://wa.me/{{ $school->whatsapp }}" class="student-header-action" aria-label="Ajuda pelo WhatsApp da {{ $school->name }}" rel="noopener noreferrer">Ajuda</a>
            @endif
            @if($authenticated)
                <a class="student-header-home" href="{{ route('student.courses', $school->slug) }}"><i data-lucide="book-open" aria-hidden="true"></i><span>Meus Cursos</span></a>
                <details class="relative">
                    <summary class="student-header-action">Conta</summary>
                    <div class="absolute right-0 z-40 mt-2 grid w-48 gap-1 rounded-xl border border-slate-200 bg-white p-2 text-slate-900 shadow-lg">
                        <a class="student-secondary justify-start" href="{{ route('student.change', $school->slug) }}">Alterar senha</a>
                        @if($school->whatsapp)
                            <a class="student-secondary justify-start sm:hidden" href="https://wa.me/{{ $school->whatsapp }}" rel="noopener noreferrer">Ajuda pelo WhatsApp</a>
                        @endif
                    </div>
                </details>
                <form method="POST" action="{{ route('student.logout', $school->slug) }}">
                    @csrf
                    <button type="submit" class="student-header-action"><i data-lucide="log-out" aria-hidden="true"></i> Sair</button>
                </form>
            @endif
        </nav>
    </div>
</header>
