@php
    $images = $certificate->modelImages();
    if ($sideBySide) {
        $images = array_slice($images, 0, 1);
    }
    $hasCarousel = count($images) > 1;
    $slides = [];
    foreach ($images as $index => $image) {
        $label = $image['label'] ?? null;
        $slides[] = [
            'url' => $asset('certificate', $certificate->id, $index === 0 ? [] : ['imagem' => $index + 1]),
            'label' => filled($label) ? $label : 'Imagem '.($index + 1),
            'alt' => filled($label) ? $label.' de '.$certificate->title : 'Modelo ilustrativo de '.$certificate->title,
        ];
    }
@endphp

<figure class="min-w-0 self-start" @if($slides !== []) x-data="certificateGallery({{ count($slides) }})" @endif>
    @if($slides === [])
        <div class="rounded-xl bg-slate-50 p-4 text-center text-sm text-slate-600">Modelo temporariamente indisponível</div>
    @else
        <div @if($hasCarousel) role="group" aria-label="Imagens de {{ $certificate->title }}" @keydown.left.prevent="step(-1)" @keydown.right.prevent="step(1)" @endif>
            <div class="relative">
                @foreach($slides as $index => $slide)
                    <button type="button" @if(!$loop->first) x-cloak @endif
                        x-show="activeImage === {{ $index }} && !unavailableImages[{{ $index }}]"
                        @click="openModel($refs.model, $refs.enlargedImage, $el.querySelector('img'))"
                        @class(['relative block w-full cursor-zoom-in overflow-hidden bg-slate-50', 'rounded-xl p-2' => $sideBySide, 'rounded-2xl' => !$sideBySide])
                        aria-label="Ampliar {{ $hasCarousel ? $slide['label'] : 'modelo de '.$certificate->title }}">
                        <img src="{{ $slide['url'] }}" alt="{{ $slide['alt'] }}" loading="lazy"
                            @class(['w-full object-contain', 'aspect-[1.414]' => $sideBySide, 'aspect-[16/10]' => !$sideBySide])
                            x-on:error="markUnavailable({{ $index }})" x-init="if ($el.complete && !$el.naturalWidth) markUnavailable({{ $index }})">
                        <span @class(['absolute right-2 rounded-lg bg-white p-2 shadow-sm', 'top-2' => $hasCarousel, 'bottom-2' => !$hasCarousel]) aria-hidden="true"><i data-lucide="maximize" class="size-4"></i></span>
                    </button>
                @endforeach

                <div x-cloak x-show="unavailableImages[activeImage]"
                    @class(['grid place-items-center bg-slate-50 p-4 text-center text-sm text-slate-600', 'rounded-xl' => $sideBySide, 'aspect-[16/10] rounded-2xl px-16' => !$sideBySide])>
                    Modelo temporariamente indisponível
                </div>

                @if($hasCarousel)
                    <button type="button" x-cloak @click="step(-1)" aria-label="Imagem anterior"
                        class="icon-button absolute top-1/2 left-2 -translate-y-1/2 rounded-full bg-white shadow-sm sm:left-3">
                        <i data-lucide="chevron-left" aria-hidden="true"></i>
                    </button>
                    <button type="button" x-cloak @click="step(1)" aria-label="Próxima imagem"
                        class="icon-button absolute top-1/2 right-2 -translate-y-1/2 rounded-full bg-white shadow-sm sm:right-3">
                        <i data-lucide="chevron-right" aria-hidden="true"></i>
                    </button>
                    <div x-cloak class="absolute inset-x-0 bottom-2 flex justify-center">
                        <div class="flex items-center rounded-full bg-slate-900/70 px-1">
                            @foreach($slides as $index => $slide)
                                <button type="button" class="grid size-8 place-items-center rounded-full focus-visible:outline-white"
                                    @click="activeImage = {{ $index }}" :aria-pressed="activeImage === {{ $index }}"
                                    aria-label="Exibir imagem {{ $index + 1 }}">
                                    <span class="size-2.5 rounded-full" :class="activeImage === {{ $index }} ? 'bg-white' : 'bg-white/50'" aria-hidden="true"></span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            @if($hasCarousel)
                <div x-cloak @class(['mt-3 grid gap-2 sm:gap-3', 'grid-cols-2' => count($slides) === 2, 'grid-cols-3' => count($slides) > 2])>
                    @foreach($slides as $index => $slide)
                        <button type="button" @click="activeImage = {{ $index }}" :aria-pressed="activeImage === {{ $index }}"
                            aria-label="Exibir {{ $slide['label'] }}"
                            class="flex min-w-0 flex-col gap-1 text-center text-xs font-semibold sm:text-sm">
                            <span class="block overflow-hidden rounded-xl border-2 bg-slate-50" :class="activeImage === {{ $index }} ? 'border-brand' : 'border-slate-200'">
                                <img src="{{ $slide['url'] }}" alt="" loading="lazy" class="aspect-[2/1] w-full object-contain">
                            </span>
                            <span class="w-full break-words leading-tight">{{ $slide['label'] }}</span>
                        </button>
                    @endforeach
                </div>
                <p class="sr-only" aria-live="polite" x-text="`Imagem ${activeImage + 1} de {{ count($slides) }}`"></p>
            @endif
        </div>

        <dialog x-ref="model" class="model-dialog" aria-label="Modelo ilustrativo de {{ $certificate->title }}" @click="if ($event.target === $el) $el.close()">
            <div class="relative rounded-2xl bg-white p-4">
                <button type="button" @click="$refs.model.close()" class="icon-button absolute top-3 right-3 bg-white" aria-label="Fechar modelo" autofocus><i data-lucide="x" aria-hidden="true"></i></button>
                <img x-ref="enlargedImage" alt="" class="max-h-[80dvh] w-full object-contain">
            </div>
        </dialog>
    @endif
</figure>
