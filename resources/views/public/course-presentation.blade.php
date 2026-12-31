@php
    $maximumHours = $certificatePlans->max('certificate_hours');
    $hoursLabel = ($certificatePlans->pluck('certificate_hours')->unique()->count() > 1 ? 'até ' : '').$maximumHours.'h';
    $video = app(\App\Services\VideoUrl::class)->embed($course->presentation_video_url);
    $description = $course->presentation_description ?: $course->description;
    $hasLearningSection = filled($course->learning_description) || ! empty($course->presentation_benefits);
    $testimonials = collect($course->presentation_testimonials)->where('authorized', true);
    $presentationContents = $contents->filter(fn (\App\Models\Content $content): bool => $content->type === 'video'
        || $content->access_level === 'paid' || in_array($content->material_format, \App\Services\CourseAccess::FREE_MATERIAL_FORMATS, true));
@endphp
<main id="main-content" data-presentation="vitrine" class="grid grid-cols-1 gap-6 pb-6 sm:pb-10">
    <section @if(!$hasLearningSection) id="sobre" @endif class="sales-intro scroll-mt-6 border-b border-brand/10">
        <div class="page-width grid min-w-0 items-center gap-4 py-4 sm:gap-6 sm:py-7 lg:grid-cols-2 lg:gap-10 lg:py-12">
            <div class="min-w-0 overflow-hidden rounded-2xl shadow-sm sm:rounded-3xl">
                @if($video)
                    <div class="aspect-video bg-slate-950">
                        <iframe src="{{ $video }}" title="Apresentação de {{ $course->title }}" class="size-full" allow="fullscreen; picture-in-picture; encrypted-media" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
                    </div>
                @elseif($course->coverDesign())
                    @include('public.cover-design', [
                        'design' => $course->coverDesign(),
                        'coverTitle' => $course->title,
                        'coverHeading' => true,
                        'coverSummary' => \App\Services\CourseCover::contentSummary($presentationContents),
                    ])
                @else
                    @include('public.course-cover', ['heroDescription' => null, 'expandDescription' => false, 'showSupport' => false])
                @endif
            </div>
            <div class="grid min-w-0 gap-3 sm:gap-4">
                <div class="flex min-w-0 items-center gap-2 text-xs font-semibold text-brand-ink sm:text-sm">
                    @if($school->logo_design)
                        @include('public.school-logo-design')
                    @else
                        <i data-lucide="graduation-cap" class="size-5 shrink-0" aria-hidden="true"></i>
                        <span>{{ $school->name }}</span>
                    @endif
                </div>
                @if($video)
                    <h1 class="text-2xl font-extrabold tracking-tight sm:text-4xl">{{ $course->title }}</h1>
                @endif
                @if(filled($description))
                    <div x-data="courseDescription(false)" class="min-w-0 text-sm leading-relaxed text-slate-700 sm:text-base">
                        <p id="course-description" x-ref="description" :class="{ 'line-clamp-3 lg:line-clamp-5': !expanded }" class="whitespace-pre-line">{{ $description }}</p>
                        <button type="button" x-cloak x-show="hasOverflow" @click="toggle" :aria-expanded="expanded" aria-controls="course-description" class="min-h-8 font-semibold text-brand-ink underline underline-offset-4" x-text="expanded ? 'Ler menos' : 'Ler mais'">Ler mais</button>
                    </div>
                @endif
                @if($registrationBar || $showPlanLink)
                    <div class="grid min-w-0 gap-3 rounded-2xl border border-brand/10 bg-white p-4 shadow-sm sm:p-5">
                        <div>
                            @if($registrationBar)
                                <h2 class="text-xl leading-tight font-extrabold tracking-tight text-balance sm:text-2xl">Comece grátis com {{ $registrationSummary }}</h2>
                                <p class="mt-1 text-sm text-slate-600">Use seu nome e WhatsApp para começar. Sem cartão.</p>
                            @else
                                <h2 class="text-xl leading-tight font-extrabold tracking-tight text-balance sm:text-2xl">Conheça as opções de matrícula</h2>
                                <p class="mt-1 text-sm text-slate-600">Confira os preços e o que cada plano inclui.</p>
                            @endif
                        </div>
                        <div data-intro-actions class="grid min-w-0 gap-1">
                            @if($registrationBar)
                                <button type="button" data-register aria-haspopup="dialog" class="button-primary w-full text-base">
                                    <span class="min-w-0">{{ $course->conversionText('register') }}</span><i data-lucide="arrow-right" class="size-5 shrink-0" aria-hidden="true"></i>
                                </button>
                            @endif
                            @if($showPlanLink)
                                <a href="{{ $url('planos') }}" class="{{ $registrationBar ? 'inline-flex min-h-11 items-center justify-center gap-2 text-center text-sm font-bold text-brand-ink hover:underline' : 'button-primary w-full text-base' }}">
                                    <span class="min-w-0">{{ $course->conversionText('plans') }}</span><i data-lucide="arrow-right" class="size-4 shrink-0" aria-hidden="true"></i>
                                </a>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </section>

    <div class="page-width grid grid-cols-1 gap-7 lg:gap-10">
        @if($presentationContents->isNotEmpty() || $certificatePlans->isNotEmpty())
            <dl class="grid grid-flow-col auto-cols-fr divide-x divide-slate-200 rounded-2xl border border-slate-200 bg-white py-3 sm:py-5">
                @foreach(['pdf' => ['Apostilas', 'book-open'], 'video' => ['Aulas', 'circle-play']] as $type => [$label, $icon])
                    @php($items = $presentationContents->where('type', $type))
                    @if($items->isNotEmpty())
                        <div class="flex min-w-0 flex-col items-center gap-1 px-1 text-center">
                            <dt class="contents"><span aria-hidden="true" class="grid size-7 place-items-center text-brand-ink"><i data-lucide="{{ $icon }}" class="size-5" aria-hidden="true"></i></span><span class="sr-only">{{ $label }}</span></dt>
                            <dd class="contents"><span class="text-xl leading-none font-extrabold">{{ $items->count() }}</span><span aria-hidden="true" class="text-xs font-semibold">{{ $items->count() === 1 ? rtrim($label, 's') : $label }}</span></dd>
                        </div>
                    @endif
                @endforeach
                @if($certificatePlans->isNotEmpty())
                    <div class="flex min-w-0 flex-col items-center gap-1 px-1 text-center">
                        <dt class="contents"><span aria-hidden="true" class="grid size-7 place-items-center text-brand-ink"><i data-lucide="award" class="size-5" aria-hidden="true"></i></span><span class="sr-only">Certificado</span></dt>
                        <dd class="contents"><span class="text-xl leading-none font-extrabold">{{ $hoursLabel }}</span><span aria-hidden="true" class="text-xs font-semibold">Certificado</span></dd>
                    </div>
                @endif
            </dl>
        @endif

        @if($hasLearningSection)
            <section id="sobre" class="grid scroll-mt-6 gap-3" aria-labelledby="learning-title">
                <h2 id="learning-title" class="flex items-center gap-2 text-xl font-bold"><i data-lucide="target" class="size-6 text-brand-ink" aria-hidden="true"></i>{{ $course->learning_title ?: $course::RECOMMENDED_SALES_TEXTS['learning_title'] }}</h2>
                @if(filled($course->learning_description))<p class="whitespace-pre-line text-sm text-slate-600">{{ $course->learning_description }}</p>@endif
                @if(! empty($course->presentation_benefits))
                <ul class="grid gap-2 sm:grid-cols-2 sm:gap-3">
                    @foreach($course->presentation_benefits as $benefit)
                        <li class="flex items-start gap-3 rounded-xl border border-brand/10 bg-brand/5 p-3.5 text-sm leading-relaxed font-medium sm:p-4"><i data-lucide="circle-check" class="mt-0.5 size-5 shrink-0 text-brand-ink" aria-hidden="true"></i>{{ $benefit }}</li>
                    @endforeach
                </ul>
                @endif
            </section>
        @endif

        @if($presentationContents->isNotEmpty() && (isset($tabs['aulas']) || isset($tabs['apostilas'])))
            <section class="grid gap-4" aria-labelledby="study-shortcuts-title">
                <h2 id="study-shortcuts-title" class="text-2xl font-bold">Explore o conteúdo do curso</h2>
                <div class="grid grid-cols-1 gap-3 sm:auto-cols-fr sm:grid-flow-col">
                    @foreach(['aulas' => ['video', 'circle-play', 'Aulas', 'aula', 'aulas'], 'apostilas' => ['pdf', 'book-open', 'Apostilas', 'apostila', 'apostilas']] as $studyTab => [$type, $icon, $label, $singular, $plural])
                        @php($total = $presentationContents->where('type', $type)->count())
                        @if(isset($tabs[$studyTab]) && $total)
                            <a href="{{ $url($studyTab) }}" class="group flex items-start gap-4 rounded-2xl border border-slate-200 bg-white p-5 transition hover:border-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
                                <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-brand/10 text-brand-ink"><i data-lucide="{{ $icon }}" class="size-6" aria-hidden="true"></i></span>
                                <div class="grid min-w-0 gap-2">
                                    <h3 class="text-lg font-bold">{{ $label }}</h3>
                                    <p class="text-sm text-slate-600">{{ $total }} {{ $total === 1 ? $singular : $plural }} no curso</p>
                                    <span class="flex items-center gap-2 text-sm font-bold text-brand-ink group-hover:underline">Ver {{ $plural }} <i data-lucide="arrow-right" class="size-4" aria-hidden="true"></i></span>
                                </div>
                            </a>
                        @endif
                    @endforeach
                </div>
            </section>
        @endif

        @if($certificatePlans->isNotEmpty())
            @php($sample = $certificatePlans->firstWhere('certificate_hours', $maximumHours))
            <a href="{{ $url('certificados') }}" class="flex min-h-16 items-center gap-3 rounded-2xl border border-brand/15 bg-white p-4 shadow-sm hover:border-brand sm:p-5">
                <span class="relative grid aspect-[1.414] w-20 shrink-0 place-items-center overflow-hidden rounded-lg bg-brand/5 text-brand-ink sm:w-32" @if($canIssueCertificate) x-data="courseImage" @endif>
                    <i data-lucide="award" class="size-7" aria-hidden="true"></i>
                    @if($canIssueCertificate)
                        <img src="{{ $asset('certificate', $sample->id, ['side' => 'front']) }}" alt="" loading="lazy" class="absolute inset-0 size-full bg-white object-contain"
                            x-ref="image" x-on:load="imageLoaded()" x-on:error="imageFailed()" x-show="imageState === 'ready'" x-cloak>
                    @endif
                </span>
                <div class="grid min-w-0 flex-1 gap-1">
                    <h2 class="text-base font-bold sm:text-lg">Certificado de {{ $hoursLabel }}</h2>
                    <p class="text-sm text-brand-ink">{{ $canIssueCertificate ? 'Ver modelo e carga horária' : 'Ver carga horária por plano' }}</p>
                </div>
                <i data-lucide="chevron-right" class="size-5 shrink-0 text-brand-ink" aria-hidden="true"></i>
            </a>
        @endif

        @if($testimonials->isNotEmpty())
            <section class="grid gap-4">
                <h2 class="text-2xl font-bold">Depoimentos</h2>
                <div class="grid gap-4 md:grid-cols-2">
                    @foreach($testimonials as $index => $testimonial)
                        <figure class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                            <blockquote class="text-base leading-relaxed whitespace-pre-line text-slate-700">{{ $testimonial['text'] }}</blockquote>
                            <figcaption class="mt-4 flex items-center gap-3 text-sm font-semibold">
                                @if(filled($testimonial['photo'] ?? null))<img class="size-10 rounded-full object-cover" src="{{ $asset('testimonial', $index, imagePath: $testimonial['photo']) }}" alt="" loading="lazy">@endif
                                {{ $testimonial['name'] }}
                                @if(filled($testimonial['rating'] ?? null))<span class="ms-auto inline-flex shrink-0 items-center gap-1 text-slate-600"><i data-lucide="star" class="size-4 fill-amber-400 text-amber-500" aria-hidden="true"></i>{{ $testimonial['rating'] }} de 5</span>@endif
                            </figcaption>
                        </figure>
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

        @include('public.course-legal-footer')
    </div>
</main>
