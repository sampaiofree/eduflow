<figure class="flex h-full flex-col gap-5 rounded-2xl border border-slate-200 bg-white p-5 sm:p-6">
    <blockquote class="grow text-base leading-relaxed whitespace-pre-line text-slate-700">“{{ $testimonial['text'] }}”</blockquote>
    <figcaption class="flex items-center gap-3">
        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-brand/10 text-brand-ink" aria-hidden="true">
            <x-heroicon-s-user class="size-6" />
        </span>
        <div class="min-w-0">
            <strong class="text-sm font-semibold">{{ $testimonial['name'] }}</strong>
            @isset($testimonial['course_title'])
                <p class="text-sm text-slate-600">{{ $testimonial['course_title'] }}</p>
            @endisset
        </div>
    </figcaption>
</figure>
