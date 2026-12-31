@php
    $sides = $school->certificate_template_back_path ? ['front' => 'Frente', 'back' => 'Verso'] : ['front' => 'Frente'];
    $previews = [];
    foreach ($certificatePlans as $plan) {
        foreach ($sides as $side => $label) {
            $previews[$plan->id][$side] = $asset('certificate', $plan->id, ['side' => $side]);
        }
    }
@endphp
<figure class="grid min-w-0 gap-3" x-data="certificateGallery({{ Illuminate\Support\Js::from($previews) }})">
    <div class="relative grid aspect-[1.414] min-w-0 place-items-center rounded-xl bg-slate-100 p-2 sm:p-4">
        <button type="button" class="group relative size-full cursor-zoom-in rounded focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-ink disabled:cursor-default"
            :disabled="imageState !== 'ready'" x-show="imageState !== 'failed'" @click="$refs.enlarged.src = $refs.image.src; $refs.model.showModal()"
            :aria-label="side === 'front' ? 'Ampliar frente do certificado' : 'Ampliar verso do certificado'">
            <img x-ref="image" src="{{ $previews[$certificatePlans->first()->id]['front'] }}" fetchpriority="high"
                x-effect="display(selected, side)" x-on:load="imageLoaded()" x-on:error="imageFailed()"
                :alt="side === 'front' ? 'Frente do certificado' : 'Verso do certificado'" alt="Modelo do certificado"
                class="absolute inset-0 size-full object-contain drop-shadow-md">
            <span x-cloak x-show="imageState === 'ready'" class="absolute right-1 bottom-1 grid size-10 place-items-center rounded-full bg-white/95 text-brand-ink shadow-sm group-hover:bg-white">
                <i data-lucide="maximize" class="size-5" aria-hidden="true"></i>
            </span>
        </button>
        @include('public.image-loader')
        <div role="status" aria-atomic="true" class="contents">
            <span x-show="imageState === 'loading'" class="sr-only">Carregando prévia do certificado…</span>
            <span x-show="imageState === 'ready'" class="sr-only" x-text="side === 'front' ? 'Frente do certificado carregada' : 'Verso do certificado carregado'"></span>
            <p x-show="imageState === 'failed'" x-cloak class="text-center text-sm text-slate-600">Modelo temporariamente indisponível</p>
        </div>
    </div>
    <figcaption class="flex flex-wrap items-center justify-center gap-2 sm:justify-between">
        @if(count($sides) > 1)
            <div role="group" aria-label="Lado do certificado" class="inline-flex rounded-xl border border-slate-200 bg-white p-1">
                @foreach($sides as $side => $label)
                    <button type="button" @click="side = '{{ $side }}'" :aria-pressed="side === '{{ $side }}'"
                        :class="side === '{{ $side }}' ? 'bg-brand/10 font-bold text-brand-ink' : 'text-slate-600 hover:bg-slate-50'"
                        class="min-h-11 rounded-lg px-4 text-sm focus-visible:outline-2 focus-visible:outline-brand-ink">{{ $label }}</button>
                @endforeach
            </div>
        @endif
        <span class="flex items-center gap-1.5 text-xs font-medium text-slate-600">
            <i data-lucide="shield-check" class="size-4 text-brand-ink" aria-hidden="true"></i>
            Verificação por QR Code
        </span>
    </figcaption>
    <dialog x-ref="model" class="model-dialog" aria-label="Prévia ampliada do certificado" @click="if ($event.target === $el) $el.close()">
        <div class="grid gap-2 rounded-2xl bg-white p-3">
            <div class="flex items-center justify-between gap-2">
                <span class="text-sm font-bold" x-text="side === 'front' ? 'Frente do certificado' : 'Verso do certificado'"></span>
                <button type="button" @click="$refs.model.close()" class="icon-button" aria-label="Fechar modelo" autofocus><i data-lucide="x" aria-hidden="true"></i></button>
            </div>
            <img x-ref="enlarged" alt="Modelo ampliado do certificado" class="max-h-[75dvh] w-full object-contain">
        </div>
    </dialog>
</figure>
