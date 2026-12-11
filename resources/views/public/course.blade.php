<!DOCTYPE html>
<html lang="pt-BR" style="--school-primary: {{ $school->primary_color }}; --school-cta: {{ $school->cta_color }}; --school-primary-ink: {{ $brandInk }}; --school-cta-ink: {{ $ctaInk }}; --brand-foreground: {{ $brandForeground }}; --cta-foreground: {{ $ctaForeground }};">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="{{ $school->primary_color }}">
    <title>{{ $item?->title ?? $course->title }} · {{ $school->name }}</title>
    <meta name="description" content="{{ $course->description }}">
    @if($preview)<meta name="robots" content="noindex,nofollow">@endif
    @if($metaPixelId !== null)
        <meta name="meta-pixel-id" content="{{ $metaPixelId }}" @if(!$item) data-course-id="{{ $course->id }}" @endif>
    @endif
    @if($mediaOrigin)
        <link rel="preconnect" href="{{ $mediaOrigin }}">
    @endif
    @if($presentation && !$course->presentation_video_url && $hasCourseCover && $coverSources !== [])
        <link rel="preload" as="image" type="image/webp" imagesrcset="{{ implode(', ', $coverSources) }}" imagesizes="100vw" fetchpriority="high">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    $trackingConfiguration = $preview ? [] : [
        "school" => $school->id, "allowed" => $trackingAllowed, "tab" => $tab, "item" => $item?->id,
        "presentationEnabled" => $course->presentation_enabled, "configurationToken" => app(\App\Services\CourseTracking::class)->configurationToken($course), "media" => $item?->type, "events" => route("public.tracking.store", [$school->slug, $course->slug]),
        "challenge" => route("public.tracking.challenge", [$school->slug, $course->slug]),
        "preference" => route("public.tracking.preference", [$school->slug, $course->slug]),
    ];
@endphp
<body data-course-key="{{ $preview ? 'preview' : 'public' }}:{{ $school->id }}:{{ $course->id }}" data-course-view="{{ $tab }}" @if($item) data-course-item @endif @unless($preview) data-course-tracking="{{ json_encode($trackingConfiguration) }}" @endunless class="bg-slate-50 text-slate-900 antialiased">
<a href="#main-content" class="skip-link">Pular para o conteúdo</a>
@php($isOfferTab = in_array($tab, ['planos', 'certificados'], true))
@php($compactPlans = $planVariant === 'compactos')
@if($preview)
    <aside class="preview-info" aria-label="Prévia administrativa">
        <div class="page-width flex flex-wrap items-center justify-between gap-3 py-3">
            <span class="text-sm font-semibold">Prévia · compras desabilitadas</span>
            <div class="flex flex-wrap gap-2 text-xs font-semibold">
                @if($course->acceptsRegistration())
                    <a class="preview-option" href="{{ $url($presentation ? 'apresentacao' : (array_key_first($tabs) ?? 'apostilas'), null, ['acesso' => 'visitante']) }}" @if(!$registered) aria-current="true" @endif>Antes do cadastro</a>
                    <a class="preview-option" href="{{ $url($presentation ? 'apresentacao' : (array_key_first($tabs) ?? 'apostilas'), null, ['acesso' => 'registrado']) }}" @if($registered) aria-current="true" @endif>Após cadastro</a>
                @endif
                @if($course->presentation_enabled)
                    <a class="preview-option" href="{{ $url($presentation ? 'estudar' : 'apresentacao') }}">{{ $presentation ? 'Ambiente de estudos' : 'Apresentação' }}</a>
                @endif
                @php($previewHomeTab = $item || $isOfferTab ? array_key_first(array_diff_key($tabs, ['planos' => true])) : $tab)
                @if($previewHomeTab)
                    @foreach(\App\Models\Course::HOME_VARIANTS as $variant => $label)
                        <a class="preview-option" href="{{ $url($previewHomeTab, null, ['inicio' => $variant]) }}" @if(!$item && $tab === $previewHomeTab && $homeVariant === $variant) aria-current="true" @endif>Início {{ mb_strtolower($label) }}</a>
                    @endforeach
                @endif
                @foreach(\App\Models\Course::PLAN_VARIANTS as $variant => $label)
                    <a class="preview-option" href="{{ $url('planos', null, ['planos' => $variant] + ($selectedCertificate ? ['certificado' => $selectedCertificate->id] : [])) }}" @if($tab === 'planos' && $planVariant === $variant) aria-current="true" @endif>Planos {{ mb_strtolower($label) }}</a>
                @endforeach
                @foreach(\App\Models\Course::CERTIFICATE_VARIANTS as $variant => $label)
                    <a class="preview-option" href="{{ $url('certificados', null, ['certificados' => $variant]) }}" @if($tab === 'certificados' && $certificateVariant === $variant) aria-current="true" @endif>Certificados · {{ $label }}</a>
                @endforeach
                <a class="preview-option" href="{{ route('filament.admin.resources.courses.edit', ['record' => $course]) }}">Voltar ao editor</a>
            </div>
        </div>
    </aside>
@endif
@if($presentation)
    @include('public.course-presentation')
@else
@if($item?->type === 'video')
    <header class="site-header border-b border-slate-200 bg-white">
        <div class="page-width">
            @include('public.school-header')
        </div>
    </header>
@elseif($hasCourseCover)
    @include('public.course-cover')
@endif
<main id="main-content" @class(['page-width', 'material-main' => $materialReader, 'pb-10' => $item?->type === 'video', 'pb-10 pt-4 md:pt-7' => !$materialReader && $isOfferTab && $compactPlans, 'pb-10 pt-7 md:pt-10' => !$materialReader && $item?->type !== 'video' && !($isOfferTab && $compactPlans)])>
    @if($memberStudy)
        <div class="mb-4 flex items-center justify-between gap-4 text-sm">
            <a class="inline-flex min-h-12 items-center gap-2 rounded-lg px-2 font-semibold text-brand-ink hover:bg-brand/5" href="{{ route('student.courses', $school->slug) }}"><span aria-hidden="true">←</span> Meus Cursos</a>
            <form method="POST" action="{{ route('student.logout', $school->slug) }}">@csrf<button type="submit" class="inline-flex min-h-12 items-center rounded-lg px-3 font-semibold text-brand-ink hover:bg-brand/5">Sair</button></form>
        </div>
    @endif
    @if(!$item && !$isOfferTab)
        <div @class(['mb-7', 'course-hero-card' => $hasCourseCover, 'flex items-start justify-between gap-3' => !$hasCourseCover])>
            <div class="min-w-0 flex-1">
                @if($homeVariant === 'minimalista')
                    <div class="mb-2">
                        @include('public.school-brand', [
                            'showLogo' => true,
                            'logoHeightClass' => 'h-10 md:h-12',
                            'nameClass' => 'text-xs font-bold tracking-widest text-brand-ink uppercase',
                        ])
                    </div>
                @endif
                <div @class(['flex flex-wrap items-center justify-between gap-3' => $hasCourseCover])>
                    <h1 class="text-[1.625rem] leading-tight font-extrabold tracking-tight md:text-4xl">{{ $course->title }}</h1>
                    @if($hasCourseCover)
                        @include('public.support-link')
                    @endif
                </div>
                @if($course->description)
                    <div x-data="courseDescription({{ $hasCourseCover ? 'true' : 'false' }})" @class(['mt-3 text-sm leading-relaxed text-slate-600 md:text-base', 'relative' => $hasCourseCover, 'max-w-2xl' => !$hasCourseCover])>
                        @if($hasCourseCover)
                            <p class="line-clamp-2 whitespace-pre-line" :class="{ 'line-clamp-2': !expanded }"><span
                                id="course-description" x-ref="description"
                                x-effect="if (fullText !== null) $el.textContent = expanded ? fullText : previewText"
                            >{{ $course->description }}</span><br x-cloak x-show="hasOverflow && !expanded && breakBeforeToggle"><span
                                x-cloak x-show="hasOverflow" :class="expanded ? 'block' : 'inline-block'" class="whitespace-nowrap"
                            ><span x-show="!expanded">…&nbsp;</span><button
                                type="button" @click="toggle" :aria-expanded="expanded" aria-controls="course-description"
                                :class="{ 'min-h-8': expanded }" class="font-semibold text-brand-ink underline underline-offset-4"
                                x-text="expanded ? 'Ler menos' : 'Ler mais'"
                            >Ler mais</button></span></p>
                            <p x-ref="measurement" aria-hidden="true" class="pointer-events-none invisible absolute inset-x-0 top-0 whitespace-pre-line"><span x-ref="measurementText"></span><span x-ref="measurementSuffix" hidden class="inline-block whitespace-nowrap">…&nbsp;<span class="font-semibold">Ler mais</span></span></p>
                        @else
                            <p id="course-description" x-ref="description" :class="{ 'line-clamp-2': !expanded }" class="whitespace-pre-line">{{ $course->description }}</p>
                            <button type="button" x-cloak x-show="hasOverflow" @click="toggle" :aria-expanded="expanded" aria-controls="course-description" class="min-h-8 font-semibold text-brand-ink underline underline-offset-4" x-text="expanded ? 'Ler menos' : 'Ler mais'">Ler mais</button>
                        @endif
                    </div>
                @endif
            </div>
            @unless($hasCourseCover)
                @include('public.support-link')
            @endunless
        </div>
    @endif
    @if($registrationTarget)
        <p class="mb-4"><button type="button" class="button-primary px-4" data-register data-return="{{ $registrationTarget }}">{{ $course->conversionText('bar') }}</button></p>
    @endif
    @if($tab === 'certificados')
        <section aria-labelledby="section-title" @class(['mx-auto max-w-4xl' => $certificateVariant === 'lado-a-lado'])>
            @include('public.offer-heading', ['title' => $emptyPreviewSection ? 'Certificados' : $certificatePageIntroduction['title'], 'compact' => $compactPlans])
            @if($emptyPreviewSection)
                <div class="empty-state mt-3"><p>Vincule um certificado a um plano ativo para conferir este layout.</p></div>
            @else
                @if(filled($certificatePageIntroduction['description']))
                    <p class="mt-3 mb-6 text-sm leading-relaxed text-slate-600">{{ $certificatePageIntroduction['description'] }}</p>
                @endif
                <div @class(['grid items-start gap-x-8 gap-y-6', 'md:grid-cols-2' => $certificateVariant === 'grade'])>
                    @foreach($certificates as $certificate)
                        @unless($loop->first)
                            <hr @class([
                                'w-full border-0 border-t border-slate-200',
                                'md:col-span-2' => $certificateVariant === 'grade',
                                'md:hidden' => $certificateVariant === 'grade' && $loop->index % 2 !== 0,
                            ])>
                        @endunless
                        @include('public.certificate-card', ['certificate' => $certificate, 'prioritizeImage' => $loop->first])
                    @endforeach
                </div>
            @endif
        </section>
    @elseif($emptyPreviewSection)
        <div class="empty-state"><h2>Planos</h2><p>Ative um plano para conferir este layout.</p></div>
    @elseif($tabs === [] && $preview)
        <div class="empty-state"><i data-lucide="book-open"></i><h2>Seu curso começa aqui</h2><p>Cadastre conteúdos ou ative um plano para conferir a página.</p></div>
    @elseif($unavailableItem)
        <div class="empty-state"><p>Conteúdo temporariamente indisponível.</p><a class="button-secondary" href="{{ $url($tab) }}">Voltar à lista</a></div>
    @elseif($item && $item->type === 'pdf')
        @if($item->material_format === 'images')
            @include('public.material-reader')
        @else
            <div class="empty-state"><h2>Apostila temporariamente indisponível</h2><a class="button-secondary" href="{{ $url('apostilas') }}">Voltar às apostilas</a></div>
        @endif
    @elseif($item && $item->type === 'video')
        <section aria-labelledby="video-title">
            @if($embed)
                @include('public.lesson-player', ['embed' => $embed, 'title' => $item->title])
            @else<div class="empty-state"><i data-lucide="circle-play"></i><p>Não foi possível carregar esta aula. Tente novamente ou fale com o suporte.</p><a class="button-secondary mt-3" href="{{ $url('aulas') }}">Voltar às aulas</a></div>@endif
            <div class="mt-3 flex flex-col gap-1.5">
                <h1 id="video-title" class="text-xl leading-tight font-semibold">{{ $item->title }}</h1>
                @if($item->description)
                    <div x-data="courseDescription(true)" class="relative text-sm leading-5 text-slate-600">
                        <p class="line-clamp-2 whitespace-pre-line" :class="{ 'line-clamp-2': !expanded }"><span
                            id="lesson-description" x-ref="description"
                            x-effect="if (fullText !== null) $el.textContent = expanded ? fullText : previewText"
                        >{{ $item->description }}</span><br x-cloak x-show="hasOverflow && !expanded && breakBeforeToggle"><span
                            x-cloak x-show="hasOverflow" :class="expanded ? 'block' : 'inline-block'" class="whitespace-nowrap"
                        ><span x-show="!expanded">…&nbsp;</span><button
                            type="button" @click="toggle" :aria-expanded="expanded" aria-controls="lesson-description"
                            :class="{ 'min-h-8': expanded }" class="font-semibold text-brand-ink underline underline-offset-4"
                            x-text="expanded ? 'Ver menos' : 'Ver mais'"
                        >Ver mais</button></span></p>
                        <p x-ref="measurement" aria-hidden="true" class="pointer-events-none invisible absolute inset-x-0 top-0 whitespace-pre-line"><span x-ref="measurementText"></span><span x-ref="measurementSuffix" hidden class="inline-block whitespace-nowrap">…&nbsp;<span class="font-semibold">Ver mais</span></span></p>
                    </div>
                @endif
            </div>
            <h2 class="mt-8 mb-4 text-lg font-bold">Continue explorando as aulas</h2>
            @include('public.content-list', ['listType' => 'video', 'currentItem' => $item])
        </section>
    @elseif(in_array($tab, ['apostilas', 'aulas']))
        @foreach($preview ? [$tab => $tabs[$tab]] : array_intersect_key($tabs, array_flip(['apostilas', 'aulas'])) as $listTab => $listLabel)
        @php($listType = $listTab === 'apostilas' ? 'pdf' : 'video')
        @php($sectionItems = $contents->where('type', $listType))
        <section data-list-tab="{{ $listTab }}" @if($listTab !== $tab) hidden @endif aria-labelledby="title-{{ $listTab }}">
            <div class="mb-5 flex flex-wrap items-end justify-between gap-2"><h2 id="title-{{ $listTab }}" tabindex="-1" class="text-xl font-bold">{{ $listLabel }}</h2><p class="text-xs font-medium text-slate-500">{{ $sectionItems->count() }} {{ $listType === 'pdf' ? 'materiais' : 'aulas' }}</p></div>
            @include('public.content-list', ['listType' => $listType, 'currentItem' => null])
        </section>
        @endforeach
    @elseif($tab === 'planos')
        <section aria-labelledby="section-title" class="{{ $compactPlans ? 'mx-auto max-w-3xl' : '' }}">
            @include('public.offer-heading', ['title' => $planPageIntroduction['title'], 'compact' => $compactPlans])
            @if($plans->isEmpty())
                <p class="empty-state mt-4">Este curso ainda não tem planos disponíveis.</p>
            @else
                @if(!$compactPlans && filled($planPageIntroduction['description']))
                    <p class="mt-3 mb-7 max-w-2xl text-sm leading-relaxed text-slate-600">{{ $planPageIntroduction['description'] }}</p>
                @endif
                @if($selectedCertificate)<p class="mb-5 rounded-xl border border-brand/20 bg-brand/5 p-4 text-sm text-brand-ink" role="status">Destacamos os planos que incluem <strong>{{ $selectedCertificate->title }}</strong>. Todas as opções continuam disponíveis.</p>@endif
                <div @class(['grid items-start', 'gap-2' => $compactPlans, 'gap-5' => !$compactPlans, 'md:grid-cols-2' => !$compactPlans && $plans->count() > 1, 'xl:grid-cols-3' => !$compactPlans && $plans->count() > 2])>
                    @foreach($plans as $plan)
                        @include('public.plan-card', ['plan' => $plan, 'compact' => $compactPlans])
                    @endforeach
                </div>
                @if($compactPlans && filled($planPageIntroduction['description']))
                    <p class="mt-4 text-sm leading-relaxed text-slate-600">{{ $planPageIntroduction['description'] }}</p>
                @endif
            @endif
        </section>
    @endif
    @if($course->presentation_enabled)
        <a href="{{ $url('apresentacao') }}" class="mt-6 inline-block text-sm font-semibold text-brand-ink underline">Ver apresentação do curso</a>
    @endif
    @include('public.course-legal-footer')
</main>
@endif
@php($navigationTabs = $tabs)
<div id="course-bar" class="site-footer">
    @include('public.course-bar')
    @if(!$presentation && !$item && $navigationTabs)
        @php($navigationIcons = ['apostilas' => 'book-open', 'aulas' => 'circle-play', 'certificados' => 'award', 'planos' => 'layers'])
        <nav class="bottom-navigation" aria-label="Seções do curso">
            <div class="page-width grid" style="grid-template-columns: repeat({{ count($navigationTabs) }}, minmax(0,1fr));">
                @foreach($navigationTabs as $key => $label)
                    <a data-course-tab="{{ $key }}" href="{{ $url($key) }}" @if($tab === $key) aria-current="page" @endif @class(['nav-item', 'is-active' => $tab === $key])>
                        <i data-lucide="{{ $navigationIcons[$key] }}" aria-hidden="true"></i><span>{{ $label }}</span>
                    </a>
                @endforeach
            </div>
        </nav>
    @endif
</div>
<div id="course-navigation-status" role="status" class="pointer-events-none fixed inset-x-0 bottom-(--footer-height) z-50 mx-auto w-fit rounded-lg bg-slate-900 px-4 py-2 text-sm text-white" hidden>
    <span class="flex items-center gap-2">
        <span class="size-4 rounded-full border-2 border-current border-r-transparent motion-safe:animate-spin" aria-hidden="true"></span>
        Carregando…
    </span>
</div>
@if($showRegistration)
    @include('public.registration-sheet')
@endif
@if($trackingNotice)
    @include('public.tracking-notice')
@endif
</body></html>
