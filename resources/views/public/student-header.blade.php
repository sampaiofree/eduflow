<header @class(['student-header', 'student-header-authenticated' => $authenticated])>
    <div class="mx-auto flex min-h-20 max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-8">
        <div class="student-brand min-w-0 text-lg font-bold">
            @if($school->logo_design)
                @include('public.school-logo-design')
            @elseif($school->logo_path)
                <div x-data="{ failed: false }">
                    <img class="h-12 max-w-48 rounded-lg bg-white p-1.5 object-contain object-left" src="{{ route('student.logo', $school->slug) }}" alt="{{ $school->name }}" fetchpriority="high" x-show="!failed" x-on:error="failed = true">
                    <span x-cloak x-show="failed">
                        @if($iconFallback ?? false)
                            <span class="student-access-symbol" role="img" aria-label="{{ $school->name }}"><i data-lucide="graduation-cap" aria-hidden="true"></i><span class="sr-only">{{ $school->name }}</span></span>
                        @else
                            {{ $school->name }}
                        @endif
                    </span>
                </div>
            @else
                @if($iconFallback ?? false)
                    <span class="student-access-symbol" role="img" aria-label="{{ $school->name }}"><i data-lucide="graduation-cap" aria-hidden="true"></i><span class="sr-only">{{ $school->name }}</span></span>
                @else
                    {{ $school->name }}
                @endif
            @endif
        </div>
        <nav class="flex flex-wrap items-center gap-2" aria-label="{{ $authenticated ? 'Conta do aluno' : 'Ajuda' }}">
            @if($school->supportWhatsapp())
                <a href="https://wa.me/{{ $school->supportWhatsapp() }}" @class(['student-header-action', 'max-sm:hidden' => $authenticated]) aria-label="Ajuda pelo WhatsApp da {{ $school->name }}" rel="noopener noreferrer">Ajuda</a>
            @endif
            @if($authenticated)
                <a class="student-header-home max-sm:hidden" href="{{ route('student.courses', $school->slug) }}"><i data-lucide="book-open" aria-hidden="true"></i><span>Meus Cursos</span></a>
                <details class="relative" x-on:keydown.escape.prevent="$el.open = false; $el.querySelector('summary').focus()" x-on:click.outside="$el.open = false">
                    <summary class="student-header-action list-none [&::-webkit-details-marker]:hidden"><span class="sm:hidden">Menu</span><span class="max-sm:hidden">Conta</span> <i data-lucide="chevron-down" aria-hidden="true"></i></summary>
                    <div class="absolute right-0 z-40 mt-2 grid w-48 gap-1 rounded-xl border border-slate-200 bg-white p-2 text-slate-900 shadow-lg">
                        <a class="student-secondary justify-start sm:hidden" href="{{ route('student.courses', $school->slug) }}"><i data-lucide="book-open" class="size-4" aria-hidden="true"></i> Meus Cursos</a>
                        <a class="student-secondary justify-start" href="{{ route('student.change', $school->slug) }}">Alterar senha</a>
                        @if($school->supportWhatsapp())
                            <a class="student-secondary justify-start sm:hidden" href="https://wa.me/{{ $school->supportWhatsapp() }}" rel="noopener noreferrer">Ajuda pelo WhatsApp</a>
                        @endif
                        <form method="POST" action="{{ route('student.logout', $school->slug) }}" class="sm:hidden">
                            @csrf
                            <button type="submit" class="student-secondary w-full justify-start"><i data-lucide="log-out" class="size-4" aria-hidden="true"></i> Sair</button>
                        </form>
                    </div>
                </details>
                <form method="POST" action="{{ route('student.logout', $school->slug) }}" class="max-sm:hidden">
                    @csrf
                    <button type="submit" class="student-header-action"><i data-lucide="log-out" aria-hidden="true"></i> Sair</button>
                </form>
            @endif
        </nav>
    </div>
</header>
