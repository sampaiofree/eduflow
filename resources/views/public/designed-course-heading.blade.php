<div @class(['grid items-center gap-5', 'lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:gap-10' => filled($heroDescription)])>
    <div class="mx-auto w-full max-w-2xl overflow-hidden rounded-2xl">
        @include('public.cover-design', [
            'design' => $course->coverDesign(),
            'coverTitle' => $course->title,
            'coverHeading' => true,
            'coverSummary' => \App\Services\CourseCover::contentSummary($contents),
        ])
    </div>
    @if(filled($heroDescription) || ($showSupport && $school->supportWhatsapp()))
        <div class="grid justify-items-start gap-3">
            @if(filled($heroDescription))
                @if($showSupport)
                    <div x-data="courseDescription(false)" class="text-sm leading-relaxed text-slate-600 md:text-base">
                        <p id="course-description" x-ref="description" :class="{ 'line-clamp-2': !expanded }" class="whitespace-pre-line">{{ $heroDescription }}</p>
                        <button type="button" x-cloak x-show="hasOverflow" @click="toggle" :aria-expanded="expanded" aria-controls="course-description" class="min-h-8 font-semibold text-brand-ink underline underline-offset-4" x-text="expanded ? 'Ler menos' : 'Ler mais'">Ler mais</button>
                    </div>
                @else
                    <p class="whitespace-pre-line text-slate-700">{{ $heroDescription }}</p>
                @endif
            @endif
            @if($showSupport)
                @include('public.support-link')
            @endif
        </div>
    @endif
</div>
