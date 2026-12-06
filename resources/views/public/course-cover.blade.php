<div class="{{ $presentation ? 'relative self-center' : 'course-hero-frame' }}" x-data="courseImage">
        <picture>
            @if($coverSources !== [])
                <source type="image/webp" srcset="{{ implode(', ', $coverSources) }}" sizes="{{ $presentation ? '(min-width: 640px) 50vw, 100vw' : '100vw' }}" x-ref="webp">
            @endif
            <img src="{{ $asset('cover', imagePath: $course->cover_path) }}" alt="" class="{{ $presentation ? 'w-full rounded-xl' : 'course-hero-image' }}"
                @if($coverDimensions) width="{{ $coverDimensions['width'] }}" height="{{ $coverDimensions['height'] }}" @endif
                fetchpriority="high" x-ref="image" x-on:load="imageLoaded()" x-on:error="imageFailed()" x-show="imageState !== 'failed'">
        </picture>
        @include('public.image-loader')
    </div>
