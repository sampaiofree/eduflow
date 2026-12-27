@php
    $groups = $contents->where('type', $listType)->groupBy(fn ($item) => $item->module_id ?? 'ungrouped');
    $sectionModules = $modules->where('type', $listType)->filter(fn ($module) => $groups->has($module->id));
@endphp
<div class="space-y-4">
    @if($groups->has('ungrouped'))
        <div class="content-group">
            @foreach($groups->get('ungrouped') as $contentRow)
                @include($rowView ?? 'public.content-row')
            @endforeach
        </div>
    @endif
    @foreach($sectionModules as $module)
        @php($moduleItems = $groups->get($module->id))
        <details data-course-module="{{ $module->id }}" class="module-group" @if($loop->first || $currentItem?->module_id === $module->id) open @endif>
            <summary class="module-heading">
                <span class="flex min-w-0 items-center gap-3">
                    <x-heroicon-o-folder-open class="size-5 shrink-0 text-brand-ink" aria-hidden="true" />
                    <span>
                        <span class="block text-sm font-bold">{{ $module->title }}</span>
                        <span class="mt-1 block text-xs font-normal text-slate-500">
                            {{ $moduleItems->count() }}
                            @if($listType === 'pdf')
                                {{ $moduleItems->count() === 1 ? 'material' : 'materiais' }}
                            @else
                                {{ $moduleItems->count() === 1 ? 'aula' : 'aulas' }}
                            @endif
                        </span>
                    </span>
                </span>
                <x-heroicon-o-chevron-down class="module-chevron size-5 shrink-0 text-slate-400" aria-hidden="true" />
            </summary>
            <div class="border-t border-slate-100">
                @foreach($moduleItems as $contentRow)
                    @include($rowView ?? 'public.content-row')
                @endforeach
            </div>
        </details>
    @endforeach
</div>
