@if($showLogo && $school->logo_path)
    <div x-data="courseImage" class="relative w-40 max-w-full {{ $logoHeightClass }}">
        <img src="{{ $asset('logo', imagePath: $school->logo_path) }}" alt="{{ $school->name }}" class="size-full object-contain object-left"
            x-ref="image" x-on:load="imageLoaded()" x-on:error="imageFailed()" x-show="imageState !== 'failed'">
        <span x-cloak x-show="imageState === 'failed'" class="flex h-full items-center {{ $nameClass }}">{{ $school->name }}</span>
        @include('public.image-loader')
    </div>
@else
    <span class="{{ $nameClass }}">{{ $school->name }}</span>
@endif
