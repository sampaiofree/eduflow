@php
    $editingCover = $editingCover ?? false;
    $coverHeading = $coverHeading ?? false;
@endphp
<div class="course-art" data-palette="{{ $design['palette'] }}"
    @if($editingCover) x-bind:data-palette="selected.palette" @endif
    @unless($coverHeading) aria-hidden="true" @endunless>
    <div class="course-art-rings"></div>
    <div class="course-art-category" @if($editingCover) x-show="selected.category?.trim()" x-text="selected.category" @endif>{{ $design['category'] ?? '' }}</div>
    @if($coverHeading)
        <h1 class="course-art-title" style="--length: {{ max(1, mb_strlen($coverTitle)) }}">{{ $coverTitle }}</h1>
    @else
        <div class="course-art-title" style="--length: {{ max(1, mb_strlen($coverTitle)) }}"
        @if($editingCover) x-bind:style="{ '--length': title.length }" x-text="title" @endif>{{ $coverTitle }}</div>
    @endif
    <div class="course-art-tile" aria-hidden="true">
        @if($editingCover)
            @foreach(\App\Services\CourseCover::ICONS as $key => $label)
                <x-dynamic-component :component="'heroicon-o-'.$key" x-show="selected.icon === '{{ $key }}'" x-cloak />
            @endforeach
        @else
            <x-dynamic-component :component="'heroicon-o-'.$design['icon']" />
        @endif
    </div>
    @if($coverSummary !== '')
        <div class="course-art-summary">{{ $coverSummary }}</div>
    @endif
</div>
