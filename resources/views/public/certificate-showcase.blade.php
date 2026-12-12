@php($firstCertificate = $group['options']->first()['certificate'])
@php($optionIds = $group['options']->pluck('certificate.id')->all())
<article class="min-w-0" data-certificate-layout="{{ $certificateVariant }}" data-certificate-group
    x-data="certificateShowcase({{ Illuminate\Support\Js::from($optionIds) }})">
    <h2 class="mb-4 text-xl font-extrabold tracking-tight text-slate-950 sm:text-2xl">{{ $group['title'] }}</h2>
    <div @class(['grid min-w-0 gap-5', 'sm:grid-cols-2' => $certificateVariant === 'lado-a-lado'])>
        <div class="min-w-0 rounded-2xl border border-slate-200 bg-slate-50/80 p-3 sm:p-5 [&_img[data-full]]:drop-shadow-lg">
            @foreach($group['options'] as $option)
                @php($certificate = $option['certificate'])
                @if($loop->first)
                    <div x-show="selected === {{ $certificate->id }}">
                        @include('public.certificate-gallery', ['sideBySide' => true, 'prioritizeImage' => $prioritizeImage, 'compactFallback' => true])
                    </div>
                @else
                    <template x-if="selected === {{ $certificate->id }}">
                        <div x-init="$nextTick(() => $dispatch('course:certificate-image-mounted'))">@include('public.certificate-gallery', ['sideBySide' => true, 'prioritizeImage' => false, 'compactFallback' => true])</div>
                    </template>
                @endif
            @endforeach
            <p class="mt-2 text-center text-xs text-slate-500">Modelo ilustrativo do certificado</p>
        </div>
        <div class="grid min-w-0 content-start gap-5">
            @if($group['options']->count() > 1)
                <fieldset>
                    <legend class="text-lg font-extrabold tracking-tight text-slate-950 sm:text-xl">Escolha o certificado</legend>
                    <p class="mt-1 text-sm text-slate-600">Confira os certificados incluídos neste plano.</p>
                    <div class="mt-4 grid grid-cols-[repeat(auto-fit,minmax(min(100%,10rem),1fr))] gap-3">
                        @foreach($group['options'] as $option)
                            <button type="button" @click="select({{ $option['certificate']->id }})" :aria-pressed="selected === {{ $option['certificate']->id }}"
                                :class="selected === {{ $option['certificate']->id }} ? 'border-brand bg-brand/5 text-brand-ink ring-1 ring-brand' : 'border-slate-300 bg-white text-slate-900 hover:border-brand/60'"
                                class="flex min-h-16 max-w-full items-center gap-3 rounded-2xl border px-4 py-4 text-left text-base font-bold wrap-break-word transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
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
            @foreach($group['options'] as $option)
                @php($certificate = $option['certificate'])
                <div x-show="selected === {{ $certificate->id }}" @if(!$loop->first) x-cloak @endif class="grid min-w-0 gap-5" data-certificate-option="{{ $certificate->id }}">
                    @if(filled($certificate->description))
                        <p class="text-sm leading-relaxed whitespace-pre-line text-slate-600">{{ $certificate->description }}</p>
                    @endif
                    @if($option['curricula'] !== [])
                        <details :open="expanded && selected === {{ $certificate->id }}" class="group rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
                            <summary @click.prevent="toggleContent({{ $certificate->id }})" :aria-expanded="expanded && selected === {{ $certificate->id }}" class="flex min-h-11 cursor-pointer list-none items-center gap-3 text-base font-bold text-slate-950 [&::-webkit-details-marker]:hidden">
                                <i data-lucide="file-text" class="size-8 shrink-0 text-brand-ink" aria-hidden="true"></i>
                                <span class="min-w-0 flex-1">Ver conteúdo do certificado
                                    <span class="mt-1 block text-sm font-normal text-slate-600">Certificado de {{ $certificate->hours }} horas</span>
                                </span>
                                <i data-lucide="chevron-down" class="size-5 shrink-0 text-brand-ink transition-transform group-open:rotate-180" aria-hidden="true"></i>
                            </summary>
                            <div class="mt-3 grid gap-4 text-sm leading-relaxed">
                                @foreach($option['curricula'] as $grade)
                                    <div>
                                        @if($grade['plan'])<h3 class="mb-1 font-bold">{{ $grade['plan'] }}</h3>@endif
                                        <p class="whitespace-pre-line text-slate-600">{{ $grade['text'] }}</p>
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    @endif
                    @if(filled($certificate->requirements))
                        <div class="text-sm leading-relaxed"><h3 class="font-bold">Requisitos para obtenção</h3><p class="mt-1 whitespace-pre-line text-slate-600">{{ $certificate->requirements }}</p></div>
                    @endif
                    @if($offers)
                        <div class="grid gap-3 border-t border-slate-200 pt-5">
                            <h3 class="text-lg font-extrabold tracking-tight text-slate-950 sm:text-xl">Plano que inclui este certificado</h3>
                            @foreach($option['plans'] as $plan)
                                @php($recommended = (int) $course->recommended_plan_id === (int) $plan->id)
                                <a href="{{ $url('planos', null, ['certificado' => $certificate->id]) }}#plano-{{ $plan->id }}"
                                    data-event="certificate_click" data-subject="{{ $certificate->id }}"
                                    @class(['grid gap-4 rounded-2xl border p-4 transition hover:border-cta focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:grid-cols-[minmax(0,1fr)_auto]', 'border-cta bg-cta/5 ring-1 ring-cta' => $recommended, 'border-slate-200 bg-white' => !$recommended])>
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <span class="text-lg font-extrabold tracking-tight text-slate-950">{{ $plan->name }}</span>
                                            @if($recommended)<span class="inline-flex items-center gap-1 rounded-lg bg-cta px-2.5 py-1 text-xs font-bold text-(--cta-foreground)"><i data-lucide="star" class="size-3.5 fill-current" aria-hidden="true"></i>{{ $plan->highlight_text }}</span>@endif
                                        </div>
                                        <ul class="mt-3 grid gap-2 text-sm leading-relaxed text-slate-600">
                                            @foreach($plan->certificates as $includedCertificate)
                                                <li class="flex items-start gap-2"><i data-lucide="circle-check" class="mt-0.5 size-4 shrink-0 text-cta" aria-hidden="true"></i><span>Certificado de {{ $includedCertificate->title }} de {{ $includedCertificate->hours }}h.</span></li>
                                            @endforeach
                                        </ul>
                                    </div>
                                    <div class="flex items-center justify-between gap-3 border-t border-slate-200 pt-3 sm:min-w-40 sm:flex-col sm:justify-center sm:border-t-0 sm:border-l sm:pt-0 sm:pl-5">
                                        <span class="text-2xl font-extrabold tracking-tight text-slate-950">{{ $plan->formattedPrice() }}</span>
                                        <span class="inline-flex min-h-11 items-center justify-center gap-2 rounded-full bg-cta px-5 py-2 text-sm font-bold text-(--cta-foreground)">Ver plano <i data-lucide="arrow-right" class="size-4" aria-hidden="true"></i></span>
                                    </div>
                                </a>
                            @endforeach
                            <a href="{{ $url('planos', null, ['certificado' => $certificate->id]) }}" data-event="certificate_click" data-subject="{{ $certificate->id }}" class="button-primary min-h-14 w-full rounded-2xl text-base">Ver todos os planos <i data-lucide="arrow-right" class="size-5" aria-hidden="true"></i></a>
                        </div>
                    @else
                        <button type="button" class="button-primary min-h-12 w-full" data-register>Cadastre-se para ver os planos</button>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</article>
