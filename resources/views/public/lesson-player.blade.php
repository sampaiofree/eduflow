<div class="aspect-video overflow-hidden rounded-2xl bg-slate-950" @if(str_starts_with($embed, 'https://www.youtube-nocookie.com/embed/')) data-youtube-lesson-player @endif>
    <div>
        <iframe src="{{ $embed }}" title="{{ $title }}" class="block aspect-video w-full" allow="fullscreen; picture-in-picture; encrypted-media" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
    </div>
</div>
