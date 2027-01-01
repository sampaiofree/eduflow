@php
    $published = $course->status === 'published' && !$course->licensing_import_pending;
    $canOpen = $published && !$missingSupport && !$course->blocked;
    $issue = match (true) {
        $course->licensing_import_pending => null,
        $course->blocked => 'A venda deste curso foi bloqueada. Fale com o suporte da plataforma.',
        !$published => null,
        $missingSupport => 'Confirme o WhatsApp de suporte para liberar a página.',
        !$course->has_checkout && !$course->has_manual => null,
        !$enrollmentsAllowed => 'Matrículas pausadas pela plataforma.',
        !$course->course_licenses_count => 'Este curso está sem licença. Fale com o suporte da plataforma.',
        $course->active_pix && !$school->supportWhatsapp() => 'Confirme o WhatsApp para receber o comprovante do Pix.',
        $course->has_manual && !$school->supportWhatsapp() => 'Confirme o WhatsApp para receber pedidos de matrícula.',
        $balance < $course->course_licenses_count => 'Créditos insuficientes. Cada matrícula usa '.$course->course_licenses_count.($course->course_licenses_count === 1 ? ' crédito.' : ' créditos.'),
        default => null,
    };
@endphp
<li wire:key="dashboard-course-{{ $course->id }}" class="grid gap-3 border-t border-(--admin-border) py-5 last:pb-0">
    <div class="flex items-start gap-3 sm:gap-4">
        <div class="mt-1 w-20 shrink-0 overflow-hidden rounded-lg sm:w-28">
            @if($course->coverDesign())
                @include('public.cover-design', ['design' => $course->coverDesign(), 'coverTitle' => $course->title, 'coverSummary' => \App\Services\CourseCover::summary($course->cover_lessons, $course->cover_modules)])
            @else
                <img class="aspect-video w-full object-cover" alt="" loading="lazy" src="{{ route('preview.asset', [$course, 'cover', 0]) }}">
            @endif
        </div>
        <div class="min-w-0 grow">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-base leading-snug font-bold">{{ $course->title }}</h3>
                <span @class(['badge', 'success' => $canOpen])>
                    @if($canOpen)<x-heroicon-m-check class="size-4" aria-hidden="true" />@endif
                    {{ $course->licensing_import_pending ? ($course->import_failed ? 'Falha na importação' : 'Importando') : ($published ? 'Publicado' : 'Rascunho') }}
                </span>
            </div>
            @if(!$course->blocked || $course->licensing_import_pending)
                <p class="mt-1 text-(--admin-muted)">{{ $course->guidance }}</p>
            @endif
            @if($issue)
                <p class="mt-1 font-medium text-amber-800 dark:text-amber-300">{{ $issue }}</p>
            @endif
        </div>
    </div>
    <div class="flex flex-wrap items-center gap-2 max-sm:flex-col max-sm:items-stretch">
        <a class="secondary" href="{{ $course->setup_url }}" @if(!$published && !$course->licensing_import_pending) title="Continuar configuração de {{ $course->title }}" @endif>
            {{ $course->setup_label }}
            <span class="sr-only"> · {{ $course->title }}</span>
        </a>
        @if($canOpen)
            @include('filament.partner-share-link', [
                'linkUrl' => route('public.course', [$school->slug, $course->slug]), 'linkName' => $course->title,
                'openLabel' => 'Abrir página', 'highlight' => !$issue && ($course->has_checkout || $course->has_manual),
            ])
        @endif
    </div>
</li>
