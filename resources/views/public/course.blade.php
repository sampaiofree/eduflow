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
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 text-slate-900 antialiased">
<a href="#main-content" class="skip-link">Pular para o conteúdo</a>
@php($isOfferTab = in_array($tab, ['planos', 'certificados'], true))
@php($compactPlans = $planVariant === 'compactos')
@if($preview)
    <aside class="preview-info" aria-label="Prévia administrativa">
        <div class="page-width flex flex-wrap items-center justify-between gap-3 py-3">
            <span class="text-sm font-semibold">Prévia · compras desabilitadas</span>
            <div class="flex flex-wrap gap-2 text-xs font-semibold">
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
@php($hasCourseCover = !$item && !$isOfferTab && $homeVariant === 'comercial' && $course->cover_path)
@if($item)
    <header class="site-header border-b border-slate-200 bg-white">
        <div class="page-width">
            @include('public.school-header')
        </div>
    </header>
@elseif($hasCourseCover)
    <img src="{{ $asset('cover') }}" alt="" class="course-hero-image" fetchpriority="high" onerror="this.hidden=true">
@endif
<main id="main-content" class="page-width pb-10 {{ $isOfferTab && $compactPlans ? 'pt-4 md:pt-7' : 'pt-7 md:pt-10' }}">
    @if(!$item && !$isOfferTab)
        <div @class(['mb-7', 'course-hero-card' => $hasCourseCover, 'flex items-start justify-between gap-3' => !$hasCourseCover])>
            <div class="min-w-0 flex-1">
                @if($homeVariant === 'minimalista')
                    <div class="mb-2">
                        @include('public.school-brand', [
                            'showLogo' => true,
                            'logoClass' => 'h-10 max-w-full object-contain object-left md:h-12',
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
                            <p class="whitespace-pre-line"><span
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
    @if($tab === 'certificados')
        <section aria-labelledby="section-title" @class(['mx-auto max-w-4xl' => $certificateVariant === 'lado-a-lado'])>
            @include('public.offer-heading', ['title' => $emptyPreviewSection ? 'Certificados' : $certificatePageIntroduction['title'], 'compact' => $compactPlans])
            @if($emptyPreviewSection)
                <div class="empty-state mt-3"><p>Vincule um certificado a um plano ativo para conferir este layout.</p></div>
            @else
                @if(filled($certificatePageIntroduction['description']))
                    <p class="mt-3 mb-6 text-sm leading-relaxed text-slate-600">{{ $certificatePageIntroduction['description'] }}</p>
                @endif
                <div @class(['grid items-start gap-5', 'md:grid-cols-2' => $certificateVariant === 'grade'])>
                    @foreach($certificates as $certificate)
                        @include('public.certificate-card', ['certificate' => $certificate])
                    @endforeach
                </div>
            @endif
        </section>
    @elseif($emptyPreviewSection)
        <div class="empty-state"><h2>Planos</h2><p>Ative um plano para conferir este layout.</p></div>
    @elseif($tabs === [] && $preview)
        <div class="empty-state"><i data-lucide="book-open"></i><h2>Seu curso começa aqui</h2><p>Cadastre conteúdos ou ative um plano para conferir a página.</p></div>
    @elseif($item && $item->type === 'pdf')
        @include('public.pdf-reader')
    @elseif($item && $item->type === 'video')
        <section aria-labelledby="video-title">
            <p class="eyebrow">Aula gratuita</p><h1 id="video-title" class="mb-5 text-2xl font-extrabold">{{ $item->title }}</h1>
            @if($embed)
                @include('public.lesson-player', ['embed' => $embed, 'title' => $item->title])
            @else<div class="empty-state"><i data-lucide="circle-play"></i><p>Não foi possível carregar esta aula. Tente novamente ou fale com o suporte.</p><a class="button-secondary mt-3" href="{{ $url('aulas') }}">Voltar às aulas</a></div>@endif
            @if($item->description)<p class="mt-4 text-sm leading-relaxed text-slate-600">{{ $item->description }}</p>@endif
            <h2 class="mt-8 mb-4 text-lg font-bold">Continue explorando as aulas</h2>
            @include('public.content-list', ['listType' => 'video', 'currentItem' => $item])
        </section>
    @elseif(in_array($tab, ['apostilas', 'aulas']))
        @php($listType = $tab === 'apostilas' ? 'pdf' : 'video')
        @php($sectionItems = $contents->where('type', $listType))
        <section aria-labelledby="section-title">
            <div class="mb-5 flex flex-wrap items-end justify-between gap-2"><h2 id="section-title" class="text-xl font-bold">{{ $tabs[$tab] }}</h2><p class="text-xs font-medium text-slate-500">{{ $sectionItems->count() }} {{ $listType === 'pdf' ? 'materiais' : 'aulas' }} · {{ $sectionItems->where('is_free', true)->count() }} gratuitos</p></div>
            @include('public.content-list', ['listType' => $listType, 'currentItem' => null])
        </section>
    @elseif($tab === 'planos')
        <section aria-labelledby="section-title" class="{{ $compactPlans ? 'mx-auto max-w-3xl' : '' }}">
            @include('public.offer-heading', ['title' => $planPageIntroduction['title'], 'compact' => $compactPlans])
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
        </section>
    @endif
    @if(filled($school->legal_info) || filled($school->footer_notice) || $school->terms_url || $school->privacy_url)
        <footer class="mt-10 grid gap-2 border-t border-slate-200 pt-5 text-xs leading-relaxed text-slate-500">
            @if(filled($school->legal_info))<p class="whitespace-pre-line">{{ $school->legal_info }}</p>@endif
            @if(filled($school->footer_notice))<p class="whitespace-pre-line">{{ $school->footer_notice }}</p>@endif
            @if($school->terms_url || $school->privacy_url)
                <div class="flex flex-wrap gap-4">
                    @if($school->terms_url)<a class="underline underline-offset-4" href="{{ $school->terms_url }}" rel="noopener noreferrer">Termos</a>@endif
                    @if($school->privacy_url)<a class="underline underline-offset-4" href="{{ $school->privacy_url }}" rel="noopener noreferrer">Privacidade</a>@endif
                </div>
            @endif
        </footer>
    @endif
</main>
<div class="site-footer">
    @if($barPlan && in_array($tab, ['apostilas', 'aulas'], true))
        <aside class="commercial-bar" aria-label="Oferta do curso"><div class="page-width flex min-h-20 items-center justify-between gap-3 py-3"><div class="min-w-0 flex-1"><p class="text-sm leading-snug font-semibold">{{ $barHeadline }}</p><p class="mt-0.5 text-xl leading-tight font-extrabold">{{ $barPlan->formattedPrice() }}</p></div><a class="button-primary max-w-[48%] shrink-0 px-4" href="{{ $url('planos') }}"><span class="min-w-0">{{ $barButtonText }}</span><i data-lucide="arrow-right" class="size-4 shrink-0"></i></a></div></aside>
    @endif
    @if(!$item && $tabs)
        <nav class="bottom-navigation" aria-label="Seções do curso"><div class="page-width grid" style="grid-template-columns: repeat({{ count($tabs) }}, minmax(0,1fr));">
            @foreach($tabs as $key => $label)<a href="{{ $url($key) }}" @if($tab === $key) aria-current="page" @endif class="nav-item {{ $tab === $key ? 'is-active' : '' }}"><i data-lucide="{{ ['apostilas'=>'book-open','aulas'=>'circle-play','certificados'=>'award','planos'=>'layers'][$key] }}"></i><span>{{ $label }}</span></a>@endforeach
        </div></nav>
    @endif
</div>
</body></html>
