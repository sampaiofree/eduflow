@php
    $readOnly = $readOnly ?? false;
    $available = $materialAvailable($contentRow);
    $paid = $contentRow->access_level === 'paid';
    $itemUrl = $url($listType === 'pdf' ? 'apostilas' : 'aulas', $contentRow->id);
    $opensRegistration = !$available && $showRegistration && (!$paid || !$offers);
    if ($presentation ?? false) {
        $opensRegistration = false;
    }
    $current = $currentItem?->id === $contentRow->id;
    $classes = 'content-row w-full text-left'.($current ? ' current-content' : '');
    $unavailable = (($memberStudy ?? false) && $available && $materialUnavailable($contentRow)) || ($contentRow->type === 'pdf' && !$paid && !in_array($contentRow->material_format,['images','external'],true));
@endphp
@if($readOnly)
    <div class="{{ $classes }}">
@elseif($unavailable)
    <div class="{{ $classes }}" aria-disabled="true">
@elseif($opensRegistration)
    <button type="button" class="{{ $classes }}" data-register aria-haspopup="dialog" @if(!$paid) data-return="{{ $itemUrl }}" data-media="{{ $listType }}" @endif
        @if($paid) data-event="premium_click" data-subject="{{ $contentRow->id }}" @endif>
@else
    <a class="{{ $classes }}" href="{{ ($presentation ?? false) || $available ? $itemUrl : $url('planos', null, ['conteudo' => $contentRow->id]) }}" @if($current) aria-current="true" @endif
        @if($paid) data-event="premium_click" data-subject="{{ $contentRow->id }}" @endif>
@endif
    <span class="content-icon {{ $opensRegistration ? 'bg-emerald-50 text-emerald-800' : ($available ? '' : 'premium-icon') }}"><i aria-hidden="true" data-lucide="{{ !$available && !$opensRegistration ? 'lock-keyhole' : ($listType === 'pdf' ? 'file-text' : 'circle-play') }}"></i></span>
    <span class="min-w-0 flex-1">
        <span class="block text-sm leading-relaxed font-semibold">{{ $contentRow->title }}</span>
        <span class="mt-1 block text-xs {{ $available ? 'text-emerald-700' : 'text-slate-500' }}">
            @if($unavailable)
                Temporariamente indisponível
            @elseif($readOnly)
                {{ ['public' => 'Gratuito', 'registered' => 'Gratuito após cadastro', 'paid' => 'Premium'][$contentRow->access_level] }}
            @elseif($current)
                Você está nesta aula
            @elseif($available && $course->acceptsRegistration() && $contentRow->access_level === 'registered')
                {{ $course->conversionText('unlocked') }}
            @else
                {{ $course->conversionText($available ? 'available' : ($opensRegistration ? 'locked' : 'paid')) }}
            @endif
        </span>
    </span>
    @if(!$readOnly && !$unavailable && !$current && !$memberStudy)
        @if($opensRegistration)
            <span class="max-w-26 rounded-lg bg-emerald-50 px-2.5 py-2 text-center text-xs font-bold text-emerald-800 sm:max-w-none">Cadastro grátis</span>
        @elseif(!$available)
            <span class="rounded-lg bg-brand/5 px-2.5 py-2 text-xs font-bold text-brand-ink">Ver planos</span>
        @elseif($contentRow->access_level === 'public')
            <span class="text-xs font-bold text-emerald-800">Grátis</span>
        @endif
    @endif
    @unless($readOnly)<i data-lucide="chevron-right" class="size-4 shrink-0 text-slate-400" aria-hidden="true"></i>@endunless
@if($unavailable || $readOnly)</div>@elseif($opensRegistration)</button>@else</a>@endif
