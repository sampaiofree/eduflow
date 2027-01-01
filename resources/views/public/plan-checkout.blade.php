@php
    $checkoutClass = 'button-primary w-full rounded-xl text-base'.($compact ? ' min-h-12 px-3 py-3' : ' min-h-14 py-3.5');
    $defaultButton = $plan->button_text === $plan::RECOMMENDED_TEXTS['button_text'];
    $buttonText = $defaultButton && mb_strlen($plan->name) <= 36
        ? 'Escolher '.$plan->name
        : $plan->button_text;
@endphp
@if(in_array((int) $plan->id, $memberPlanIds ?? [], true))
    <p class="mt-auto flex min-h-12 items-center justify-center gap-2 rounded-xl bg-emerald-100 p-3 text-center text-sm font-bold text-emerald-800"><i data-lucide="circle-check" class="size-5 shrink-0" aria-hidden="true"></i><span>Você já possui este plano <span class="sr-only">(Adquirido)</span></span></p>
@elseif(!$canRequestEnrollment)
    <p class="rounded-xl bg-slate-100 p-3 text-center text-sm font-semibold">Novas matrículas temporariamente indisponíveis.</p>
@elseif($plan->checkout_mode === 'pix')
    @if(!$preview && filled($school->supportWhatsapp()))
        <button type="button" aria-haspopup="dialog" aria-controls="pix-dialog" class="{{ $checkoutClass }}"
            data-pix-url="{{ route('public.pix', ['school' => $school->slug, 'course' => $course->slug, 'plan' => $plan->id]) }}" data-subject="{{ $plan->id }}">
            <i data-lucide="qr-code" class="size-5 shrink-0" aria-hidden="true"></i>
            <span>Pagar com Pix<span class="sr-only"> pelo plano {{ $plan->name }}</span></span>
        </button>
        <noscript><p class="mt-2 text-sm">Ative o JavaScript para ver o código Pix.</p></noscript>
    @else
        <button type="button" disabled class="{{ $checkoutClass }}">{{ $preview ? 'Pagar com Pix' : 'Pix indisponível' }}</button>
        @if($preview && $showPreviewNote)<p class="mt-2 text-center text-xs text-slate-500">Compra desabilitada na prévia</p>@endif
    @endif
@elseif($plan->checkout_mode === 'manual')
    @php($manualButton = $defaultButton ? 'Solicitar matrícula pelo WhatsApp' : $buttonText)
    @if($preview)
        <button type="button" disabled class="{{ $checkoutClass }} opacity-60">{{ $manualButton }}</button>
        @if($showPreviewNote)<p class="mt-2 text-center text-xs text-slate-500">Contato desabilitado na prévia</p>@endif
    @elseif(filled($school->supportWhatsapp()))
        @php($message = 'Olá! Quero me matricular no curso '.$course->title.' com o plano '.$plan->name.'. Como faço?')
        <a href="https://wa.me/{{ $school->supportWhatsapp() }}?text={{ rawurlencode($message) }}" class="{{ $checkoutClass }}" target="_blank" rel="noopener noreferrer">
            <i data-lucide="message-circle" class="size-5 shrink-0" aria-hidden="true"></i>
            <span class="min-w-0">{{ $manualButton }}<span class="sr-only"> sobre {{ $plan->name }}{{ $defaultButton ? '' : ' pelo WhatsApp' }} (abre em nova aba)</span></span>
        </a>
    @else<p class="rounded-xl bg-slate-100 p-3 text-center text-sm font-semibold">Matrícula diretamente com a escola</p>@endif
@elseif($preview && isset($previewUpsells[$plan->id]))
    <button type="button" data-upsell-preview="{{ json_encode($previewUpsells[$plan->id]) }}" class="{{ $checkoutClass }}">{{ $buttonText }}</button>
@elseif($preview || !$plan->checkout_url)
    <button type="button" disabled class="{{ $checkoutClass }} opacity-60">
        <span class="min-w-0">{{ $preview ? $buttonText : 'Compra indisponível' }}</span>
        <i data-lucide="external-link" class="size-4 shrink-0" aria-hidden="true"></i>
    </button>
    @if($preview && $showPreviewNote)<p class="mt-2 text-center text-xs text-slate-500">Compra desabilitada na prévia</p>@endif
@else
    <a href="{{ route(($presentation ?? false) ? 'public.presentation.checkout' : 'public.checkout', ['school' => $school->slug, 'course' => $course->slug, 'plan' => $plan->id] + $attribution) }}"
        @if($plan->upsell_enabled && $plan->upsell_plan_id)
            data-upsell-url="{{ route('public.upsell', ['school' => $school->slug, 'course' => $course->slug, 'plan' => $plan->id]) }}"
        @endif
        data-event="checkout_click" data-subject="{{ $plan->id }}" class="{{ $checkoutClass }}" rel="noopener noreferrer" @if($metaPixelId !== null) data-meta-pixel-plan-id="{{ $plan->id }}" @endif>
        <span class="min-w-0">{{ $buttonText }}@if($buttonText === $plan->button_text)<span class="sr-only"> · {{ $plan->name }}</span>@endif</span>
        <i data-lucide="arrow-right" class="size-5 shrink-0" aria-hidden="true"></i>
    </a>
@endif
