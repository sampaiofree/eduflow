@php
    $showcase = $course->presentation_style === 'C';
    $presentationRegistration = $course->requiresStudyRegistration() && $showRegistration;
    $inline = $course->registration_display === 'inline';
    $video = $showcase ? app(\App\Services\VideoUrl::class)->embed($course->presentation_video_url) : null;
    $description = $course->presentation_description ?: $course->description;
    $testimonials = collect($course->presentation_testimonials)->where('authorized', true);
    $sections = ['sobre' => 'Sobre'];
    if ($contents->isNotEmpty()) $sections['conteudo'] = 'Conteúdo';
    if ($certificates->isNotEmpty()) $sections['certificacoes'] = 'Certificados';
    if ($plans->isNotEmpty()) $sections['planos'] = 'Planos';
@endphp
<main id="main-content" data-presentation="{{ $course->presentation_style }}" class="page-width grid gap-8 py-6 sm:py-10">
    <section id="sobre" @class(['grid scroll-mt-6 gap-5 rounded-2xl p-4 sm:grid-cols-2 sm:p-8', 'bg-white' => $showcase, 'bg-brand/10' => !$showcase])>
        <div class="grid content-center gap-4">
            <h1 class="text-3xl font-extrabold tracking-tight sm:text-5xl">{{ $course->title }}</h1>
            @if(filled($description))<p class="whitespace-pre-line text-slate-600">{{ $description }}</p>@endif
            @if($course->presentation_benefits)
                <ul class="grid gap-2 text-sm">
                    @foreach($course->presentation_benefits as $benefit)
                        <li class="flex items-start gap-2"><i data-lucide="circle-check" class="size-5 shrink-0 text-brand-ink" aria-hidden="true"></i>{{ $benefit }}</li>
                    @endforeach
                </ul>
            @endif
            @if($registered && $course->requiresStudyRegistration())
                <a href="{{ $studyUrl }}" class="button-secondary justify-self-start px-5">Continuar estudando</a>
            @endif
        </div>
        @if($video)
            <iframe src="{{ $video }}" title="Apresentação de {{ $course->title }}" loading="lazy" allowfullscreen class="aspect-video w-full rounded-xl"></iframe>
        @elseif($hasCourseCover)
            @include('public.course-cover')
        @endif
        @if($inline && $presentationRegistration)
            <div class="sm:col-span-2">@include('public.registration-sheet', ['inline' => true])</div>
        @endif
    </section>

    @if($contents->isNotEmpty() || $certificates->isNotEmpty())
        <dl class="flex flex-wrap gap-3">
            @foreach(['pdf' => 'Apostilas', 'video' => 'Aulas'] as $type => $label)
                @php($items = $contents->where('type', $type))
                @if($items->isNotEmpty())
                    <div class="min-w-32 flex-1 rounded-xl bg-white p-4">
                        <dt class="flex items-center gap-2 font-semibold"><i data-lucide="{{ $type === 'pdf' ? 'book-open' : 'circle-play' }}" class="size-5 text-brand-ink" aria-hidden="true"></i>{{ $label }}</dt>
                        <dd class="text-2xl font-bold text-brand-ink">{{ $items->count() }}</dd>
                    </div>
                @endif
            @endforeach
            @if($certificates->isNotEmpty())
                <div class="min-w-32 flex-1 rounded-xl bg-white p-4"><dt class="flex items-center gap-2 font-semibold"><i data-lucide="award" class="size-5 text-brand-ink" aria-hidden="true"></i>Certificações</dt><dd class="text-2xl font-bold text-brand-ink">{{ $certificates->count() }}</dd></div>
            @endif
        </dl>
    @endif

    @if($showcase && count($sections) > 1)
        <nav data-presentation-nav aria-label="Seções da apresentação" class="flex flex-wrap gap-2">
            @foreach($sections as $section => $label)
                <a href="#{{ $section }}" class="button-secondary rounded-full px-4 aria-[current=location]:bg-brand aria-[current=location]:text-white">{{ $label }}</a>
            @endforeach
        </nav>
    @endif

    @if($contents->isNotEmpty())
        <section id="conteudo" class="grid scroll-mt-6 gap-4">
            <h2 class="text-2xl font-bold">Conteúdo programático</h2>
            @foreach(['video' => 'Videoaulas', 'pdf' => 'Apostilas do curso'] as $type => $title)
                @php($items = $contents->where('type', $type))
                @if($items->isNotEmpty())
                    <h3 class="font-semibold">{{ $title }}</h3>
                    @include('public.content-list', ['listType' => $type, 'currentItem' => null])
                @endif
            @endforeach
        </section>
    @endif

    @if($certificates->isNotEmpty())
        <section id="certificacoes" class="grid scroll-mt-6 gap-5">
            <h2 class="text-2xl font-bold">Opções de certificação</h2>
            <p class="text-sm text-slate-600">As condições de certificação dependem do plano contratado.</p>
            <div class="grid gap-5 md:grid-cols-2">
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
            <div class="grid items-start gap-4 md:grid-cols-2">
                @foreach($plans as $plan)
                    @include('public.plan-card', ['compact' => $compactPlans])
                @endforeach
            </div>
        </section>
    @endif
    @include('public.course-legal-footer')
</main>
@if(!$inline && $presentationRegistration)
    <div class="site-footer">
        <div class="page-width py-2">
            <button type="button" class="button-primary w-full" data-register>Quero me inscrever</button>
        </div>
    </div>
@endif
