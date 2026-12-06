@php
    $presentationRegistration = $course->requiresStudyRegistration() && $showRegistration;
    $inline = $course->registration_display === 'inline';
    $showInlineRegistration = $inline && $presentationRegistration;
    $video = app(\App\Services\VideoUrl::class)->embed($course->presentation_video_url);
    $description = $course->presentation_description ?: $course->description;
    $hasLearningSection = filled($course->learning_description) || ! empty($course->presentation_benefits);
    $testimonials = collect($course->presentation_testimonials)->where('authorized', true);
    $sections = ['sobre' => 'Sobre'];
    if ($contents->isNotEmpty()) $sections['conteudo'] = 'Conteúdo';
    if ($certificates->isNotEmpty()) $sections['certificacoes'] = 'Certificados';
    if ($plans->isNotEmpty()) $sections['planos'] = 'Planos';
@endphp
<main id="main-content" data-presentation="vitrine" class="grid grid-cols-1 gap-6 pb-6 sm:pb-10">
    <section @if(!$hasLearningSection) id="sobre" @endif class="relative isolate scroll-mt-6">
        <div @class(['lg:mx-auto lg:grid lg:w-full lg:max-w-6xl lg:grid-cols-[minmax(0,1fr)_minmax(20rem,24rem)] lg:items-center lg:gap-10 lg:px-8 lg:py-10' => $showInlineRegistration])>
            @if($video)
                <div @class(['page-width pt-6 sm:pt-10', 'lg:min-w-0 lg:px-0 lg:pt-0' => $showInlineRegistration])>
                    <div class="aspect-video overflow-hidden rounded-2xl bg-slate-950">
                        <iframe src="{{ $video }}" title="Apresentação de {{ $course->title }}" class="size-full" allow="fullscreen; picture-in-picture; encrypted-media" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                    </div>
                    <div class="grid gap-3 py-5">
                        <h1 class="text-3xl font-extrabold tracking-tight sm:text-5xl">{{ $course->title }}</h1>
                        @if(filled($description))<p class="whitespace-pre-line text-slate-600">{{ $description }}</p>@endif
                    </div>
                </div>
            @else
                <div @class(['presentation-hero', 'presentation-hero-with-registration' => $showInlineRegistration]) x-data="courseImage">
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
                    <div @class(['page-width relative z-10 grid content-center py-8', 'lg:px-0' => $showInlineRegistration])>
                        <div class="grid max-w-[85%] gap-3 sm:max-w-xl">
                            <h1 class="text-3xl leading-tight font-extrabold tracking-tight text-white sm:text-5xl">{{ $course->title }}</h1>
                            @if(filled($description))<p class="whitespace-pre-line text-sm leading-relaxed text-white sm:text-base">{{ $description }}</p>@endif
                        </div>
                    </div>
                </div>
            @endif
            @if($showInlineRegistration)
                <div @class(['page-width relative z-10 lg:px-0 lg:mt-0', '-mt-5' => !$video])>
                    @include('public.registration-sheet', ['inline' => true])
                </div>
            @endif
        </div>
        @if($registered && $course->requiresStudyRegistration())
            <div class="page-width mt-4">
                <a href="{{ $studyUrl }}" class="button-secondary px-5">Continuar estudando</a>
            </div>
        @endif
    </section>

    <div class="page-width grid grid-cols-1 gap-6 lg:gap-8">
        @if($contents->isNotEmpty() || $certificates->isNotEmpty())
            <dl class="grid grid-flow-col auto-cols-fr divide-x divide-slate-200 overflow-hidden rounded-2xl bg-slate-100 px-1 py-3">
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

        @if(count($sections) > 1)
            <nav data-presentation-nav aria-label="Seções da apresentação" class="flex flex-wrap gap-2">
                @foreach($sections as $section => $label)
                    <a href="#{{ $section }}" class="button-secondary rounded-full px-4 aria-[current=location]:bg-brand aria-[current=location]:text-white">{{ $label }}</a>
                @endforeach
            </nav>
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

        @if($contents->isNotEmpty())
            <section id="conteudo" class="grid scroll-mt-6 gap-4">
                <h2 class="text-2xl font-bold">Conteúdo programático</h2>
                <div @class(['grid gap-4', 'lg:grid-cols-2 lg:items-start lg:gap-6' => $contents->contains('type', 'video') && $contents->contains('type', 'pdf')])>
                    @foreach(['video' => 'Videoaulas', 'pdf' => 'Apostilas do curso'] as $type => $title)
                        @if($contents->contains('type', $type))
                            <div class="grid min-w-0 gap-4">
                                <h3 class="font-semibold">{{ $title }}</h3>
                                @include('public.content-list', ['listType' => $type, 'currentItem' => null])
                            </div>
                        @endif
                    @endforeach
                </div>
            </section>
        @endif

        @if($certificates->isNotEmpty())
            <section id="certificacoes" class="grid scroll-mt-6 gap-5">
                <h2 class="text-2xl font-bold">Opções de certificação</h2>
                <p class="text-sm text-slate-600">As condições de certificação dependem do plano contratado.</p>
                <div @class(['grid gap-5 md:grid-cols-2', 'lg:max-w-2xl lg:grid-cols-1' => $certificates->count() === 1])>
                    @foreach($certificates as $certificate)
                        <div class="rounded-2xl bg-white p-5">@include('public.certificate-card', ['prioritizeImage' => false])</div>
                    @endforeach
                </div>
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

        @if($plans->isNotEmpty())
            <section id="planos" class="grid scroll-mt-6 gap-5">
                <h2 class="text-2xl font-bold">{{ $planPageIntroduction['title'] }}</h2>
                <p class="text-sm text-slate-600">{{ $planPageIntroduction['description'] }}</p>
                <div @class(['grid items-start gap-4 md:grid-cols-2', 'lg:max-w-xl lg:grid-cols-1' => $plans->count() === 1, 'lg:grid-cols-3' => !$compactPlans && $plans->count() >= 3])>
                    @foreach($plans as $plan)
                        @include('public.plan-card', ['compact' => $compactPlans])
                    @endforeach
                </div>
            </section>
        @endif
        @include('public.course-legal-footer')
    </div>
</main>
@if(!$inline && $presentationRegistration)
    <div class="site-footer">
        <div class="page-width py-2">
            <button type="button" class="button-primary w-full" data-register>Quero me inscrever</button>
        </div>
    </div>
@endif
