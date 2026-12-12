<div class="presentation-hero" x-data="courseImage">
    @if($hasCourseCover)
        <picture class="absolute inset-0">
            @if($coverSources !== [])
                <source type="image/webp" srcset="{{ implode(', ', $coverSources) }}" sizes="100vw" x-ref="webp">
            @endif
            <img src="{{ $asset('cover', imagePath: $course->cover_path) }}" alt="" class="course-hero-image size-full object-cover object-right"
                @if($coverDimensions) width="{{ $coverDimensions['width'] }}" height="{{ $coverDimensions['height'] }}" @endif
                fetchpriority="high" x-ref="image" x-on:load="imageLoaded()" x-on:error="imageFailed()" x-show="imageState !== 'failed'">
        </picture>
    @endif
    <div class="presentation-hero-shade" aria-hidden="true"></div>
    <div class="page-width relative z-10 grid content-center py-8">
        <div class="grid max-w-[85%] gap-3 sm:max-w-xl">
            <h1 class="text-3xl leading-tight font-extrabold tracking-tight text-white sm:text-5xl">{{ $course->title }}</h1>
            @if(filled($heroDescription))
                @if($expandDescription)
                    <div x-data="courseDescription(true)" class="relative text-sm leading-relaxed text-white sm:text-base">
                        <p class="line-clamp-2 whitespace-pre-line" :class="{ 'line-clamp-2': !expanded }"><span
                            id="course-description" x-ref="description"
                            x-effect="if (fullText !== null) $el.textContent = expanded ? fullText : previewText"
                        >{{ $heroDescription }}</span><br x-cloak x-show="hasOverflow && !expanded && breakBeforeToggle"><span
                            x-cloak x-show="hasOverflow" :class="expanded ? 'block' : 'inline-block'" class="whitespace-nowrap"
                        ><span x-show="!expanded">…&nbsp;</span><button
                            type="button" @click="toggle" :aria-expanded="expanded" aria-controls="course-description"
                            :class="{ 'min-h-8': expanded }" class="font-semibold text-white underline underline-offset-4"
                            x-text="expanded ? 'Ler menos' : 'Ler mais'"
                        >Ler mais</button></span></p>
                        <p x-ref="measurement" aria-hidden="true" class="pointer-events-none invisible absolute inset-x-0 top-0 whitespace-pre-line"><span x-ref="measurementText"></span><span x-ref="measurementSuffix" hidden class="inline-block whitespace-nowrap">…&nbsp;<span class="font-semibold">Ler mais</span></span></p>
                    </div>
                @else
                    <p class="whitespace-pre-line text-sm leading-relaxed text-white sm:text-base">{{ $heroDescription }}</p>
                @endif
            @endif
            @if($showSupport)
                <div>@include('public.support-link', ['onCover' => true])</div>
            @endif
        </div>
    </div>
</div>
