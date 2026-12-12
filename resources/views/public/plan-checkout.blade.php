@php($checkoutClass = 'button-primary w-full'.($compact ? ' min-h-12 gap-1 px-3 py-3 text-sm sm:gap-2 sm:px-4 sm:text-base' : ' min-h-14 py-3.5 text-base'))
@if(in_array((int) $plan->id, $memberPlanIds ?? [], true))
    <p class="text-sm font-semibold text-emerald-700">Adquirido</p>
@elseif($preview && isset($previewUpsells[$plan->id]))
    <button type="button" data-upsell-preview="{{ json_encode($previewUpsells[$plan->id]) }}" class="{{ $checkoutClass }}">{{ $plan->button_text }}</button>
@elseif($preview || !$plan->checkout_url)
    <button type="button" disabled class="{{ $checkoutClass }} opacity-60">
        <span class="min-w-0">{{ $preview ? $plan->button_text : 'Compra indisponível' }}</span>
        <i data-lucide="external-link" class="size-4 shrink-0" aria-hidden="true"></i>
    </button>
    @if($preview && $showPreviewNote)<p class="mt-2 text-center text-xs text-slate-500">Compra desabilitada na prévia</p>@endif
@else
    <a href="{{ route(($presentation ?? false) ? 'public.presentation.checkout' : 'public.checkout', ['school' => $school->slug, 'course' => $course->slug, 'plan' => $plan->id] + $attribution) }}" data-upsell-url="{{ route('public.upsell', ['school' => $school->slug, 'course' => $course->slug, 'plan' => $plan->id]) }}" data-event="checkout_click" data-subject="{{ $plan->id }}" class="{{ $checkoutClass }}" rel="noopener noreferrer" @if($metaPixelId !== null) data-meta-pixel-plan-id="{{ $plan->id }}" @endif>
        <span class="min-w-0">{{ $plan->button_text }}</span><i data-lucide="external-link" class="size-4 shrink-0" aria-hidden="true"></i>
    </a>
@endif
