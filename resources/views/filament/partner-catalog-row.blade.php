<button type="button" aria-haspopup="dialog"
    data-preview-url="{{ route('partner.preview', [$offerId, $contentRow->id]) }}"
    data-preview-title="{{ $contentRow->title }}"
    x-on:click="previewUrl = $el.dataset.previewUrl; previewTitle = $el.dataset.previewTitle; $dispatch('open-modal', { id: 'catalog-preview' })"
    class="flex w-full cursor-pointer items-center gap-3 border-b border-slate-100 px-4 py-3 text-left last:border-b-0 hover:bg-blue-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600 dark:border-gray-700 dark:hover:bg-white/5">
    <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-blue-50 text-blue-700 dark:bg-blue-400/10 dark:text-blue-300" aria-hidden="true">
        @if($listType === 'pdf')
            <x-heroicon-o-document-text class="size-5" />
        @else
            <x-heroicon-o-play-circle class="size-5" />
        @endif
    </span>
    <span class="min-w-0 flex-1 text-sm font-medium">
        <span class="sr-only">{{ $listType === 'pdf' ? 'Ler apostila' : 'Assistir aula' }}</span>
        {{ $contentRow->title }}
    </span>
    <x-heroicon-o-chevron-right class="size-4 shrink-0 text-slate-400" aria-hidden="true" />
</button>
