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

<figure class="min-w-0 self-start" @if($slides !== []) x-data="certificateGallery" @endif>
    @if($slides === [])
        <div class="rounded-xl bg-slate-50 p-4 text-center text-sm text-slate-600">Modelo temporariamente indisponível</div>
    @else
        <div x-ref="slides" class="flex aspect-[1.414] items-center gap-3 snap-x snap-mandatory overflow-x-auto overscroll-x-contain scroll-smooth motion-reduce:scroll-auto" @if($hasCarousel) role="group" aria-roledescription="carrossel" aria-label="Imagens de {{ $certificate->title }}" tabindex="0" @keydown.left.prevent="step(-1)" @keydown.right.prevent="step(1)" @endif>
            @foreach($slides as $index => $slide)
                <div @class(['min-w-0 shrink-0 snap-start', 'w-[85%]' => $hasCarousel, 'w-full' => !$hasCarousel]) x-data="courseImage">
                    <div class="relative aspect-[1.414]">
                        <button type="button" :class="{ invisible: imageState === 'failed' }" :disabled="imageState !== 'ready'"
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
                </div>
            @endforeach

        </div>

        <dialog x-ref="model" class="model-dialog" aria-label="Modelo ilustrativo de {{ $certificate->title }}" @click="if ($event.target === $el) $el.close()">
            <div class="relative rounded-2xl bg-white p-4">
                <button type="button" @click="$refs.model.close()" class="icon-button absolute top-3 right-3 bg-white" aria-label="Fechar modelo" autofocus><i data-lucide="x" aria-hidden="true"></i></button>
                <img x-ref="enlargedImage" alt="" class="max-h-[80dvh] w-full object-contain">
            </div>
        </dialog>
    @endif
</figure>
