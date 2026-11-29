<a class="content-row {{ $currentItem?->id === $contentRow->id ? 'current-content' : '' }}" href="{{ $contentRow->is_free ? $url($listType === 'pdf' ? 'apostilas' : 'aulas', $contentRow->id) : $url('planos') }}" @if($currentItem?->id === $contentRow->id) aria-current="true" @endif>
    <span class="content-icon {{ $contentRow->is_free ? '' : 'premium-icon' }}"><i data-lucide="{{ !$contentRow->is_free ? 'lock-keyhole' : ($listType === 'pdf' ? 'file-text' : 'circle-play') }}"></i></span>
    <span class="min-w-0 flex-1"><span class="block text-sm leading-relaxed font-semibold">{{ $contentRow->title }}</span><span class="mt-1 block text-xs {{ $contentRow->is_free ? 'text-emerald-700' : 'text-slate-500' }}">{{ $currentItem?->id === $contentRow->id ? 'Você está nesta aula' : ($contentRow->is_free ? ($listType === 'pdf' ? 'PDF gratuito' : 'Aula gratuita') : 'Disponível nos planos') }}</span></span>
    <i data-lucide="chevron-right" class="size-4 shrink-0 text-slate-400"></i>
</a>
