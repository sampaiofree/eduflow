<li class="min-w-0">
    <a href="{{ $course->action_url }}" @class([
        'group flex h-full flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white transition hover:border-brand/40 hover:shadow-lg',
        'lg:grid lg:grid-cols-[46%_1fr] lg:items-center lg:gap-9 lg:p-7' => $single,
    ])>
        <div @class(['overflow-hidden', 'lg:rounded-xl' => $single])>
            @if($course->coverDesign())
                @include('public.cover-design', ['design' => $course->coverDesign(), 'coverTitle' => $course->title, 'coverSummary' => ''])
            @else
                <div class="relative aspect-video bg-brand/10" x-data="{ failed: false }">
                    <div class="grid size-full place-items-center text-brand-ink" aria-hidden="true">
                        <x-heroicon-o-book-open class="size-14" />
                    </div>
                    <img class="absolute inset-0 size-full object-cover" src="{{ route('public.asset', [$school->slug, $course->slug, 'cover', 0]) }}"
                        alt="" loading="lazy" x-show="!failed" x-on:error="failed = true">
                </div>
            @endif
        </div>
        <div @class(['flex min-w-0 grow flex-col gap-4 p-5 sm:p-6', 'lg:p-0' => $single])>
            @if($course->featured || $course->is_free_sample)
                <div class="flex flex-wrap gap-2 text-xs font-semibold">
                    @if($course->featured)
                        <span class="rounded-full bg-brand/7 px-3 py-1.5 text-brand-ink">Em destaque</span>
                    @endif
                    @if($course->is_free_sample)
                        <span class="rounded-full bg-emerald-50 px-3 py-1.5 text-emerald-800">Aula grátis</span>
                    @endif
                </div>
            @endif
            <div class="grow">
                <h3 @class(['text-xl leading-tight font-bold tracking-tight', 'lg:text-3xl' => $single])>{{ $course->title }}</h3>
                @if($course->card_description)
                    <p class="mt-2 leading-relaxed text-slate-600">{{ \Illuminate\Support\Str::limit($course->card_description, $single ? 250 : 145) }}</p>
                @endif
            </div>
            @if($course->cover_lessons || $course->cover_materials || $course->cover_modules || $course->certificate_hours)
                <div class="flex flex-wrap gap-x-4 gap-y-2 text-sm font-medium text-slate-700">
                    @if($course->cover_lessons)
                        <span class="inline-flex items-center gap-1.5"><x-heroicon-o-play-circle class="size-5 text-brand-ink" />{{ $course->cover_lessons }} {{ $course->cover_lessons === 1 ? 'aula' : 'aulas' }}</span>
                    @endif
                    @if($course->cover_modules)
                        <span class="inline-flex items-center gap-1.5"><x-heroicon-o-squares-2x2 class="size-5 text-brand-ink" />{{ $course->cover_modules }} {{ $course->cover_modules === 1 ? 'módulo' : 'módulos' }}</span>
                    @endif
                    @if($course->cover_materials)
                        <span class="inline-flex items-center gap-1.5"><x-heroicon-o-document-text class="size-5 text-brand-ink" />{{ $course->cover_materials }} {{ $course->cover_materials === 1 ? 'apostila' : 'apostilas' }}</span>
                    @endif
                    @if($course->certificate_hours)
                        <span class="inline-flex items-center gap-1.5"><x-heroicon-o-academic-cap class="size-5 text-brand-ink" />Opção com certificado</span>
                    @endif
                </div>
            @endif
            <div @class(['mt-1 flex flex-col gap-3 border-t border-slate-200 pt-5', 'lg:flex-row lg:flex-wrap lg:items-center lg:justify-between' => $single])>
                @if($course->price_label)
                    <strong class="text-lg tracking-tight">{{ $course->price_label }}</strong>
                @endif
                <span class="button-primary group-hover:brightness-90">{{ $course->action_label }} <x-heroicon-m-arrow-right class="size-5" aria-hidden="true" /></span>
            </div>
        </div>
    </a>
</li>
