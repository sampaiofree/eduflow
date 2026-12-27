@php($firstCertificate = $certificateOptions->first()['certificate'])
@php($optionIds = $certificateOptions->pluck('certificate.id')->all())
<article class="min-w-0" data-certificate-layout="unico" data-certificate-group
    x-data="certificateShowcase({{ Illuminate\Support\Js::from($optionIds) }})">
    <div class="grid min-w-0 gap-3">
        <div class="-mx-4 min-w-0 sm:mx-0 sm:rounded-2xl sm:border sm:border-slate-200 sm:bg-slate-50/80 sm:p-3 sm:[&_img[data-full]]:drop-shadow-lg">
            <div class="mx-auto grid w-full min-w-0 sm:max-w-[min(100%,35dvh)]">
                @foreach($certificateOptions as $option)
                    @php($certificate = $option['certificate'])
                    @if($loop->first)
                        <div class="[grid-area:1/1]" x-show="selected === {{ $certificate->id }}">
                            @include('public.certificate-gallery', ['sideBySide' => false, 'prioritizeImage' => $prioritizeImage])
                        </div>
                    @else
                        <template x-if="selected === {{ $certificate->id }}">
                            <div class="[grid-area:1/1]" x-init="$nextTick(() => $dispatch('course:certificate-image-mounted'))">@include('public.certificate-gallery', ['sideBySide' => false, 'prioritizeImage' => false])</div>
                        </template>
                    @endif
                @endforeach
            </div>
        </div>
        <div class="grid min-w-0 content-start gap-3">
            @if($certificateOptions->count() > 1)
                <fieldset class="min-w-0">
                    <legend class="text-base font-extrabold tracking-tight text-slate-950 sm:text-xl">Escolha a carga horária</legend>
                    <div class="mt-2 flex gap-2 overflow-x-auto p-1">
                        @foreach($certificateOptions as $option)
                            <button type="button" @click="select({{ $option['certificate']->id }})" :aria-pressed="selected === {{ $option['certificate']->id }}"
                                :class="selected === {{ $option['certificate']->id }} ? 'border-brand bg-brand/5 text-brand-ink ring-1 ring-brand' : 'border-slate-300 bg-white text-slate-900 hover:border-brand/60'"
                                class="flex min-h-11 min-w-24 flex-1 shrink-0 basis-24 items-center gap-2 rounded-2xl border px-3 py-2 text-left text-sm font-bold sm:px-4 sm:text-base wrap-break-word transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
                                <span aria-hidden="true" class="flex size-6 shrink-0 items-center justify-center rounded-full border-2" :class="selected === {{ $option['certificate']->id }} ? 'border-brand bg-brand text-(--brand-foreground)' : 'border-slate-400'">
                                    <svg x-show="selected === {{ $option['certificate']->id }}" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="m5 12 4 4L19 6" /></svg>
                                </span>
                                <span class="min-w-0">{{ $option['label'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </fieldset>
            @else
                <p class="font-semibold text-brand-ink">{{ $firstCertificate->title }} — {{ $firstCertificate->hours }} horas</p>
            @endif
            @foreach($certificateOptions as $option)
                @php($certificate = $option['certificate'])
                <div x-show="selected === {{ $certificate->id }}" @if(!$loop->first) x-cloak @endif class="grid min-w-0 gap-3" data-certificate-option="{{ $certificate->id }}">
                    @if(!$showRegistration)
                        <div class="grid gap-2 border-t border-slate-200 pt-3">
                            <h3 class="text-base font-extrabold tracking-tight text-slate-950 sm:text-xl">Planos com certificado de {{ $certificate->hours }} horas</h3>
                            @foreach($option['plans'] as $plan)
                                @php($recommended = (int) $course->recommended_plan_id === (int) $plan->id)
                                <a href="{{ $url('planos', null, ['certificado' => $certificate->id]) }}#plano-{{ $plan->id }}"
                                    data-event="certificate_click" data-subject="{{ $certificate->id }}"
                                    @class(['grid min-h-16 grid-cols-[minmax(0,1fr)_auto] items-center gap-2 rounded-xl border px-3 py-2 transition hover:border-cta focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:grid-cols-[minmax(0,1fr)_auto_fit-content(45%)] sm:gap-3', 'border-cta bg-cta/5 ring-1 ring-cta' => $recommended, 'border-slate-200 bg-white' => !$recommended])>
                                    <div class="min-w-0 flex-1">
                                        <span class="block text-sm font-extrabold text-slate-950">{{ $plan->name }}</span>
                                        @if($recommended)<span class="text-xs font-semibold text-cta-ink">{{ $plan->highlight_text }}</span>@endif
                                    </div>
                                    <span class="shrink-0 text-lg font-extrabold text-slate-950">{{ $plan->formattedPrice() }}</span>
                                    <span class="col-span-2 inline-flex min-h-11 items-center justify-center rounded-lg bg-cta px-3 py-2 text-center text-sm font-bold text-(--cta-foreground) sm:col-span-1">{{ $course->conversionText('certificate') }}</span>
                                </a>
                            @endforeach
                        </div>
                    @else
                        <p class="text-sm text-slate-600">Cadastre-se para ver os planos com este certificado.</p>
                        <button type="button" class="button-primary min-h-12 w-full" data-register aria-haspopup="dialog"
                            data-certificate-plans="{{ $url('planos', null, ['certificado' => $certificate->id]) }}">{{ $course->conversionText('certificate') }}</button>
                    @endif
                    @if(filled($certificate->requirements))
                        <div class="text-sm leading-relaxed"><h3 class="font-bold">Requisitos para obtenção</h3><p class="mt-1 whitespace-pre-line text-slate-600">{{ $certificate->requirements }}</p></div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</article>
