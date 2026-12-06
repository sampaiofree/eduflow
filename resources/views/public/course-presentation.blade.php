@php
    $video = app(\App\Services\VideoUrl::class)->embed($course->presentation_video_url);
    $description = $course->presentation_description ?: $course->description;
    $hasLearningSection = filled($course->learning_description) || ! empty($course->presentation_benefits);
    $testimonials = collect($course->presentation_testimonials)->where('authorized', true);
@endphp
<main id="main-content" data-presentation="vitrine" class="grid grid-cols-1 gap-6 pb-6 sm:pb-10">
    <section @if(!$hasLearningSection) id="sobre" @endif class="relative isolate scroll-mt-6">
        <div>
            @if($video)
                <div class="page-width pt-6 sm:pt-10">
                    <div class="aspect-video overflow-hidden rounded-2xl bg-slate-950">
                        <iframe src="{{ $video }}" title="Apresentação de {{ $course->title }}" class="size-full" allow="fullscreen; picture-in-picture; encrypted-media" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                    </div>
                    <div class="grid gap-3 py-5">
                        <h1 class="text-3xl font-extrabold tracking-tight sm:text-5xl">{{ $course->title }}</h1>
                        @if(filled($description))<p class="whitespace-pre-line text-slate-600">{{ $description }}</p>@endif
                    </div>
                </div>
            @else
                <div class="presentation-hero" x-data="courseImage">
                    @if($hasCourseCover)
                        <picture class="absolute inset-0">
                            @if($coverSources !== [])
                                <source type="image/webp" srcset="{{ implode(', ', $coverSources) }}" sizes="100vw" x-ref="webp">
                            @endif
                            <img src="{{ $asset('cover', imagePath: $course->cover_path) }}" alt="" class="size-full object-cover object-right"
                                @if($coverDimensions) width="{{ $coverDimensions['width'] }}" height="{{ $coverDimensions['height'] }}" @endif
                                fetchpriority="high" x-ref="image" x-on:load="imageLoaded()" x-on:error="imageFailed()" x-show="imageState !== 'failed'">
                        </picture>
                    @endif
                    <div class="presentation-hero-shade" aria-hidden="true"></div>
                    <div class="page-width relative z-10 grid content-center py-8">
                        <div class="grid max-w-[85%] gap-3 sm:max-w-xl">
                            <h1 class="text-3xl leading-tight font-extrabold tracking-tight text-white sm:text-5xl">{{ $course->title }}</h1>
                            @if(filled($description))<p class="whitespace-pre-line text-sm leading-relaxed text-white sm:text-base">{{ $description }}</p>@endif
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </section>

    <div class="page-width grid grid-cols-1 gap-6 lg:gap-8">
        @if($contents->isNotEmpty() || $certificates->isNotEmpty())
            <dl class="grid grid-flow-col auto-cols-fr divide-x divide-slate-200 overflow-hidden rounded-2xl px-1 py-3">
                @foreach(['pdf' => ['Apostilas', 'book-open'], 'video' => ['Aulas', 'circle-play']] as $type => [$label, $icon])
                    @php($items = $contents->where('type', $type))
                    @if($items->isNotEmpty())
                        <div class="flex min-w-0 flex-col items-center gap-1 px-1 text-center">
                            <dt class="contents"><span aria-hidden="true" class="grid size-10 place-items-center rounded-full bg-brand/10 text-brand-ink"><i data-lucide="{{ $icon }}" class="size-6" aria-hidden="true"></i></span><span class="sr-only">{{ $label }}</span></dt>
                            <dd class="contents"><span class="text-xl leading-none font-extrabold">{{ $items->count() }}</span><span aria-hidden="true" class="text-xs font-semibold">{{ $label }}</span></dd>
                        </div>
                    @endif
                @endforeach
                @if($certificates->isNotEmpty())
                    <div class="flex min-w-0 flex-col items-center gap-1 px-1 text-center">
                        <dt class="contents"><span aria-hidden="true" class="grid size-10 place-items-center rounded-full bg-brand/10 text-brand-ink"><i data-lucide="award" class="size-6" aria-hidden="true"></i></span><span class="sr-only">Certificações</span></dt>
                        <dd class="contents"><span class="text-xl leading-none font-extrabold">{{ $certificates->count() }}</span><span aria-hidden="true" class="text-xs font-semibold">Certificações</span></dd>
                    </div>
                @endif
            </dl>
        @endif

        @if($hasLearningSection)
            <section id="sobre" class="grid scroll-mt-6 gap-3" aria-labelledby="learning-title">
                <h2 id="learning-title" class="flex items-center gap-2 text-xl font-bold"><i data-lucide="target" class="size-6 text-brand-ink" aria-hidden="true"></i>{{ $course->learning_title ?: 'O que você vai aprender' }}</h2>
                @if(filled($course->learning_description))<p class="whitespace-pre-line text-sm text-slate-600">{{ $course->learning_description }}</p>@endif
                @if(! empty($course->presentation_benefits))
                <ul class="divide-y divide-slate-200 rounded-xl bg-slate-100 px-4">
                    @foreach($course->presentation_benefits as $benefit)
                        <li class="flex items-start gap-3 py-3 text-sm font-semibold"><i data-lucide="circle-check" class="size-5 shrink-0 text-cta-ink" aria-hidden="true"></i>{{ $benefit }}</li>
                    @endforeach
                </ul>
                @endif
            </section>
        @endif

        @if($school->faq)
            <section class="grid gap-3" aria-labelledby="faq-title">
                <h2 id="faq-title" class="text-2xl font-bold">Perguntas frequentes</h2>
                @foreach($school->faq as $entry)
                    <details class="module-group">
                        <summary class="module-heading font-semibold">{{ $entry['question'] }} <i data-lucide="chevron-down" class="module-chevron size-5" aria-hidden="true"></i></summary>
                        <div class="border-t border-slate-100 p-4 text-sm leading-relaxed text-slate-600">{!! \Illuminate\Support\Str::markdown($entry['answer'], ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>
                    </details>
                @endforeach
            </section>
        @endif

        @if($testimonials->isNotEmpty())
            <section class="grid gap-4">
                <h2 class="text-2xl font-bold">Depoimentos</h2>
                <div class="grid gap-4 md:grid-cols-2">
                    @foreach($testimonials as $index => $testimonial)
                        <figure class="rounded-2xl bg-white p-5">
                            <blockquote class="whitespace-pre-line">{{ $testimonial['text'] }}</blockquote>
                            <figcaption class="mt-4 flex items-center gap-3 text-sm font-semibold">
                                @if(filled($testimonial['photo'] ?? null))<img class="size-10 rounded-full object-cover" src="{{ $asset('testimonial', $index, imagePath: $testimonial['photo']) }}" alt="" loading="lazy">@endif
                                {{ $testimonial['name'] }}
                                @if(filled($testimonial['rating'] ?? null))<span class="text-slate-600">{{ $testimonial['rating'] }} de 5</span>@endif
                            </figcaption>
                        </figure>
                    @endforeach
                </div>
            </section>
        @endif

        @include('public.course-legal-footer')
    </div>
</main>
