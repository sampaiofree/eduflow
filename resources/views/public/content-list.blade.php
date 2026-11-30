@php($listItems = $contents->where('type', $listType))
@php($sectionModules = $modules->where('type', $listType)->filter(fn($module) => $listItems->contains('module_id', $module->id)))
<div class="space-y-4">
    @if($listItems->whereNull('module_id')->isNotEmpty())
        <div class="content-group">@foreach($listItems->whereNull('module_id') as $contentRow) @include('public.content-row') @endforeach</div>
    @endif
    @foreach($sectionModules as $module)
        <details data-course-module="{{ $module->id }}" class="module-group" @if($loop->first || ($currentItem && $currentItem->module_id === $module->id)) open @endif>
            <summary class="module-heading"><span class="flex min-w-0 items-center gap-3"><i data-lucide="folder-open" class="size-5 shrink-0 text-brand-ink"></i><span><span class="block text-sm font-bold">{{ $module->title }}</span><span class="mt-1 block text-xs font-normal text-slate-500">{{ $listItems->where('module_id', $module->id)->count() }} {{ $listType === 'pdf' ? 'materiais' : 'aulas' }}</span></span></span><i data-lucide="chevron-down" class="module-chevron size-5 shrink-0 text-slate-400"></i></summary>
            <div class="border-t border-slate-100">@foreach($listItems->where('module_id', $module->id) as $contentRow) @include('public.content-row') @endforeach</div>
        </details>
    @endforeach
</div>
