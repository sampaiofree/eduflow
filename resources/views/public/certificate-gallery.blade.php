@php
    $images = $certificate->modelImages();
    if ($sideBySide) {
        $images = array_slice($images, 0, 1);
    }
    $hasCarousel = count($images) > 1;
    $slides = [];
    foreach ($images as $index => $image) {
        $label = $image['label'] ?? null;
        $slides[] = $certificateUrls($certificate, $index, $image) + [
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
            @foreach($slides as $index => $slide)
                <div @if(!$loop->first) x-cloak @endif x-show="activeImage === {{ $index }}" x-data="courseImage">
                    <div @if($compactFallback ?? false) class="relative" :class="imageState === 'failed' ? 'grid min-h-32 place-items-center rounded-xl bg-slate-100' : 'aspect-[1.414]'" @else class="relative aspect-[1.414]" @endif>
                        <button type="button" x-show="imageState !== 'failed'" :disabled="imageState !== 'ready'"
                            @click="openModel($refs.model, $refs.enlargedImage, $refs.image)"
                            class="relative block size-full cursor-zoom-in"
                            aria-label="Ampliar {{ $hasCarousel ? $slide['label'] : 'modelo de '.$certificate->title }}">
                            <img src="{{ $slide['url'] }}" data-full="{{ $slide['full'] }}" alt="{{ $slide['alt'] }}" loading="{{ $prioritizeImage && $loop->first ? 'eager' : 'lazy' }}" @if($prioritizeImage && $loop->first) fetchpriority="high" @endif class="size-full object-contain drop-shadow-sm"
                                x-ref="image" x-on:load="imageLoaded()" x-on:error="imageFailed()">
                        </button>
                        @include('public.image-loader')
                        <div x-cloak x-show="imageState === 'failed'" class="grid size-full place-items-center p-4 text-center text-sm text-slate-600">
                            Modelo temporariamente indisponível
                        </div>
                    </div>
                    <button type="button" x-show="imageState !== 'failed'" :disabled="imageState !== 'ready'"
                        @click="openModel($refs.model, $refs.enlargedImage, $refs.image)"
                        class="mx-auto mt-2 flex min-h-11 w-fit items-center justify-center gap-2 text-xs font-semibold text-brand-ink sm:text-sm"
                        aria-label="Ampliar {{ $hasCarousel ? $slide['label'] : 'modelo de '.$certificate->title }}">
                        <i data-lucide="maximize" class="size-4" aria-hidden="true"></i>
                        Ampliar certificado
                    </button>
                </div>
            @endforeach

            @if($hasCarousel)
                <div class="mt-2 flex items-center justify-between gap-3">
                    <button type="button" @click="step(-1)" class="icon-button bg-white" aria-label="Imagem anterior"><i data-lucide="chevron-left" aria-hidden="true"></i></button>
                    <span class="text-sm font-semibold text-slate-600" x-text="`Imagem ${activeImage + 1} de {{ count($slides) }}`">Imagem 1 de {{ count($slides) }}</span>
                    <button type="button" @click="step(1)" class="icon-button bg-white" aria-label="Próxima imagem"><i data-lucide="chevron-right" aria-hidden="true"></i></button>
                </div>
                <div class="mt-2 flex gap-3 overflow-x-auto py-1">
                    @foreach($slides as $index => $slide)
                        <button type="button" @click="activeImage = {{ $index }}" :aria-pressed="activeImage === {{ $index }}"
                            aria-label="Exibir {{ $slide['label'] }}"
                            class="flex w-24 shrink-0 flex-col items-center gap-2 text-center text-xs font-semibold sm:w-28 sm:text-sm">
                            <img src="{{ $slide['url'] }}" alt="" loading="lazy" class="aspect-[1.414] w-full object-contain">
                            <span class="w-full break-words leading-tight">{{ $slide['label'] }}</span>
                            <span class="h-0.5 w-6 rounded-full" :class="activeImage === {{ $index }} ? 'bg-brand' : 'bg-transparent'" aria-hidden="true"></span>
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
