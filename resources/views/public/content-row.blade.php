@php
    $readOnly = $readOnly ?? false;
    $available = $materialAvailable($contentRow);
    $paid = $contentRow->access_level === 'paid';
    $itemUrl = $url($listType === 'pdf' ? 'apostilas' : 'aulas', $contentRow->id);
    $opensRegistration = !$available && (!$paid || !$offers);
    if ($presentation ?? false) {
        $opensRegistration = false;
    }
    $current = $currentItem?->id === $contentRow->id;
    $classes = 'content-row w-full text-left'.($current ? ' current-content' : '');
    $unavailable = (($memberStudy ?? false) && $available && $materialUnavailable($contentRow)) || ($contentRow->type === 'pdf' && !$paid && $contentRow->material_format !== 'images');
@endphp
@if($readOnly)
    <div class="{{ $classes }}">
@elseif($unavailable)
    <div class="{{ $classes }}" aria-disabled="true">
@elseif($opensRegistration)
    <button type="button" class="{{ $classes }}" data-register @if(!$paid) data-return="{{ $itemUrl }}" @endif
        @if($paid) data-event="premium_click" data-subject="{{ $contentRow->id }}" @endif>
@else
    <a class="{{ $classes }}" href="{{ ($presentation ?? false) ? $itemUrl : ($available ? $itemUrl : $url('planos')) }}" @if($current) aria-current="true" @endif
        @if($paid) data-event="premium_click" data-subject="{{ $contentRow->id }}" @endif>
@endif
    <span class="content-icon {{ $available ? '' : 'premium-icon' }}"><i data-lucide="{{ !$available ? 'lock-keyhole' : ($listType === 'pdf' ? 'file-text' : 'circle-play') }}"></i></span>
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
        @if(!$readOnly && $paid && $opensRegistration)<span class="text-xs text-slate-500">Conteúdo pago</span>@endif
    </span>
    @unless($readOnly)<i data-lucide="chevron-right" class="size-4 shrink-0 text-slate-400"></i>@endunless
@if($unavailable || $readOnly)</div>@elseif($opensRegistration)</button>@else</a>@endif
