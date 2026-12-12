@php($firstCertificate = $group['options']->first()['certificate'])
@php($optionIds = $group['options']->pluck('certificate.id')->all())
<article class="min-w-0" data-certificate-layout="{{ $certificateVariant }}" data-certificate-group
    x-data="certificateShowcase({{ Illuminate\Support\Js::from($optionIds) }})">
    <h2 class="mb-4 text-lg font-bold">{{ $group['title'] }}</h2>
    <div @class(['grid min-w-0 gap-5', 'sm:grid-cols-2' => $certificateVariant === 'lado-a-lado'])>
        <div class="min-w-0">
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
            <p class="mt-2 text-center text-xs text-slate-500">Modelo ilustrativo</p>
        </div>
        <div class="grid min-w-0 content-start gap-5">
            @if($group['options']->count() > 1)
                <fieldset>
                    <legend class="font-bold">Escolha o certificado</legend>
                    <p class="mt-1 text-sm text-slate-600">Confira os certificados incluídos neste plano.</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach($group['options'] as $option)
                            <button type="button" @click="select({{ $option['certificate']->id }})" :aria-pressed="selected === {{ $option['certificate']->id }}"
                                :class="selected === {{ $option['certificate']->id }} ? 'border-brand bg-brand/10 text-brand-ink ring-1 ring-brand' : 'border-slate-200 bg-white text-slate-700'"
                                class="min-h-12 max-w-full rounded-xl border px-4 py-3 text-left text-sm font-semibold wrap-break-word">
                                {{ $option['label'] }}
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
                        <details :open="expanded && selected === {{ $certificate->id }}" class="rounded-xl border border-slate-200 p-4">
                            <summary @click.prevent="toggleContent({{ $certificate->id }})" :aria-expanded="expanded && selected === {{ $certificate->id }}" class="min-h-11 cursor-pointer text-sm font-semibold text-brand-ink">
                                Ver conteúdo do certificado
                                <span class="mt-1 block font-normal text-slate-600">Certificado de {{ $certificate->hours }} horas</span>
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
                        <div class="grid gap-3">
                            <h3 class="font-bold">Plano que inclui este certificado</h3>
                            @foreach($option['plans'] as $plan)
                                @php($recommended = (int) $course->recommended_plan_id === (int) $plan->id)
                                <a href="{{ $url('planos', null, ['certificado' => $certificate->id]) }}#plano-{{ $plan->id }}"
                                    data-event="certificate_click" data-subject="{{ $certificate->id }}"
                                    @class(['block rounded-xl border p-4 transition hover:border-brand focus-visible:outline-2 focus-visible:outline-brand', 'border-brand/40 bg-brand/5' => $recommended, 'border-slate-200' => !$recommended])>
                                    @if($recommended)<span class="mb-2 inline-block rounded-full bg-cta px-3 py-1 text-xs font-bold text-(--cta-foreground)">{{ $plan->highlight_text }}</span>@endif
                                    <span class="block font-bold">{{ $plan->name }}</span>
                                    <span class="mt-1 block text-xl font-extrabold text-brand-ink">{{ $plan->formattedPrice() }}</span>
                                    <ul class="mt-3 grid list-inside list-disc gap-1 text-sm text-slate-600">
                                        @foreach($plan->certificates as $includedCertificate)
                                            <li>Certificado de {{ $includedCertificate->title }} de {{ $includedCertificate->hours }}h.</li>
                                        @endforeach
                                    </ul>
                                    <span class="mt-3 block text-sm font-semibold text-brand-ink">Ver plano →</span>
                                </a>
                            @endforeach
                            <a href="{{ $url('planos', null, ['certificado' => $certificate->id]) }}" data-event="certificate_click" data-subject="{{ $certificate->id }}" class="button-secondary min-h-12 w-full">Ver todos os planos</a>
                        </div>
                    @else
                        <button type="button" class="button-primary min-h-12 w-full" data-register>Cadastre-se para ver os planos</button>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</article>
