@php
    $multiplePlans = $certificatePlans->count() > 1;
    $optionIds = $certificatePlans->pluck('id')->all();
@endphp
<article class="grid min-w-0 items-start gap-5 lg:grid-cols-[1.25fr_1fr] lg:gap-7" data-certificate-layout="unico" data-certificate-group
    x-data="certificateShowcase({{ Illuminate\Support\Js::from($optionIds) }})">
    <div class="min-w-0 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm sm:p-4">
        @if($canIssueCertificate)
            @include('public.certificate-gallery')
        @else
            <div class="empty-state border-0" role="status">
                <i data-lucide="award" aria-hidden="true"></i>
                <p>Modelo temporariamente indisponível</p>
                @if($preview)<p class="mt-2">Configure o modelo de certificado nas configurações da escola.</p>@endif
            </div>
        @endif
    </div>

    <div class="grid min-w-0 gap-4">
        <h2 class="text-lg font-extrabold tracking-tight text-slate-950 sm:text-xl">{{ $multiplePlans ? 'Planos com certificado' : 'Carga horária do certificado' }}</h2>
        <div class="grid min-w-0 gap-2">
            @foreach($certificatePlans as $plan)
                @php($recommended = (int) $course->recommended_plan_id === (int) $plan->id)
                @php($tag = $multiplePlans ? 'button' : 'div')
                <{{ $tag }} @if($multiplePlans) type="button" @click="select({{ $plan->id }})" :aria-pressed="selected === {{ $plan->id }}" @endif
                    :class="selected === {{ $plan->id }} ? 'border-brand-ink bg-brand/5 ring-1 ring-brand-ink' : 'border-slate-200 bg-white hover:border-brand-ink'"
                    class="flex min-h-16 min-w-0 items-center gap-3 rounded-xl border p-3 text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-ink sm:p-4">
                    @if($multiplePlans)
                        <span aria-hidden="true" class="grid size-5 shrink-0 place-items-center rounded-full border"
                            :class="selected === {{ $plan->id }} ? 'border-brand-ink bg-brand-ink text-white' : 'border-slate-400'">
                            <span x-show="selected === {{ $plan->id }}"><i data-lucide="check" class="size-4" stroke-width="3"></i></span>
                        </span>
                    @endif
                    <span class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-x-3 gap-y-1">
                        <span class="grid min-w-0 gap-0.5">
                            <span class="text-lg font-extrabold text-brand-ink tabular-nums">{{ $plan->certificate_hours }} {{ $plan->certificate_hours === 1 ? 'hora' : 'horas' }}</span>
                            @if(!$showRegistration)
                                <span class="text-sm font-semibold wrap-anywhere text-slate-800">{{ $plan->name }}</span>
                            @elseif($multiplePlans)
                                <span class="text-sm text-slate-600">Plano {{ $loop->iteration }}</span>
                            @endif
                        </span>
                        @unless($showRegistration)
                            <span class="grid min-w-0 gap-1 sm:justify-items-end">
                                <span class="text-base font-bold text-slate-950 tabular-nums">{{ $plan->formattedPrice() }}</span>
                                @if($recommended)<span class="rounded-md bg-cta/10 px-2 py-1 text-xs font-bold wrap-anywhere text-cta-ink">{{ $plan->highlight_text }}</span>@endif
                            </span>
                        @endunless
                    </span>
                </{{ $tag }}>
            @endforeach
        </div>

        @foreach($certificatePlans as $plan)
            @php($destination = $url('planos', null, ['certificado' => $plan->id]).'#plano-'.$plan->id)
            <div class="grid min-w-0 gap-3" x-show="selected === {{ $plan->id }}" @if(!$loop->first) x-cloak @endif data-certificate-option="{{ $plan->id }}">
                @if(filled($certificateCurricula[$plan->id] ?? null))
                    <div class="min-w-0 rounded-xl border border-slate-200 bg-white">
                        <button type="button" class="flex min-h-12 w-full items-center justify-between gap-2 rounded-xl px-4 text-left text-sm font-bold text-brand-ink focus-visible:outline-2 focus-visible:outline-brand-ink"
                            @click="toggleContent({{ $plan->id }})" :aria-expanded="expanded" aria-controls="curriculum-{{ $plan->id }}">
                            Conteúdo programático
                            <span :class="{ 'rotate-180': expanded }"><i data-lucide="chevron-down" class="size-5" aria-hidden="true"></i></span>
                        </button>
                        <div id="curriculum-{{ $plan->id }}" x-show="expanded" x-cloak class="grid gap-2 border-t border-slate-100 p-4 text-sm leading-relaxed text-slate-700">
                            <p class="font-semibold">Videoaulas do plano</p>
                            <p class="whitespace-pre-line wrap-anywhere">{{ $certificateCurricula[$plan->id] }}</p>
                        </div>
                    </div>
                @endif
                @if(!$newEnrollmentsAvailable && !$preview)
                    <p class="rounded-xl bg-slate-100 p-3 text-center text-sm font-semibold">Novas matrículas temporariamente indisponíveis.</p>
                @elseif($showRegistration)
                    <p class="text-sm text-slate-600">Cadastre-se para ver os planos com este certificado.</p>
                    <button type="button" class="button-primary w-full" data-register aria-haspopup="dialog" data-certificate-plans="{{ $destination }}">
                        {{ $course->conversionText('certificate') }}
                    </button>
                @else
                    <a href="{{ $destination }}" data-event="certificate_click" data-subject="{{ $plan->id }}" class="button-primary w-full">
                        {{ $course->conversionText('certificate') }} <span class="sr-only">{{ $plan->name }}</span>
                        <i data-lucide="arrow-right" class="size-5 shrink-0" aria-hidden="true"></i>
                    </a>
                @endif
            </div>
        @endforeach
        <p class="text-sm leading-relaxed text-slate-600">Cada aluno recebe um certificado por curso. Na emissão, vale a maior carga horária entre as matrículas ativas.</p>
    </div>
</article>
