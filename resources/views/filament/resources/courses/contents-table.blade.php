<div class="course-contents-scroll" role="region" aria-label="Conteúdos por módulo" tabindex="0">
    <table class="fi-ta-table course-contents-grid">
        <thead>
            <tr>
                <th scope="col" class="fi-ta-selection-cell">
                    <input type="checkbox" class="fi-ta-page-checkbox fi-checkbox-input"
                        aria-label="Marcar/desmarcar todos os itens para ações em massa."
                        x-bind:checked="syncSelectRecordsOnPageCheckbox($el)" x-on:click="toggleSelectRecordsOnPage"
                        @disabled($table->isSelectionDisabled()) wire:loading.attr="disabled">
                </th>
                @foreach ($table->getVisibleColumns() as $column)
                    <th scope="col" class="fi-ta-header-cell">{{ $column->getLabel() }}</th>
                @endforeach
                <th scope="col" class="fi-ta-header-cell">Ações</th>
            </tr>
        </thead>
        @foreach ($groups as $group)
            <tbody class="fi-ta-records" wire:key="{{ $manager->getId() }}.module.{{ $group['key'] }}">
                <tr class="fi-ta-row fi-ta-group-header-row" data-module-summary="{{ $group['key'] }}"
                    x-bind:class="{ 'course-module-expanded': ! isGroupCollapsed(@js($group['title'])) }">
                    <td class="fi-ta-cell fi-ta-group-selection-cell">
                        <input type="checkbox" class="fi-ta-group-checkbox fi-checkbox-input"
                            aria-label="Marcar/desmarcar o grupo {{ $group['title'] }} para ações em massa."
                            data-group-selectable-record-keys="{{ json_encode($group['recordKeys']) }}"
                            x-on:click="toggleSelectGroupRecords($el)" x-bind:checked="syncSelectGroupRecordsCheckbox($el)"
                            @disabled($table->isSelectionDisabled() || $group['recordKeys'] === []) wire:loading.attr="disabled">
                    </td>
                    <td class="fi-ta-group-header-cell">
                        <button type="button" class="course-module-toggle"
                            x-on:click="toggleCollapseGroup(@js($group['title']))"
                            x-bind:aria-expanded="! isGroupCollapsed(@js($group['title']))"
                            aria-controls="{{ $manager->getId() }}-module-{{ $group['key'] }}">
                            <span>
                                <span class="fi-ta-group-heading">{{ $group['title'] }}</span>
                                <span class="fi-ta-group-description">{{ $group['count'] }}</span>
                            </span>
                            <x-filament::icon icon="heroicon-m-chevron-down" class="size-4 shrink-0" />
                        </button>
                    </td>
                    <td class="course-module-summary"><x-filament::badge color="gray">{{ $group['access'] }}</x-filament::badge></td>
                    <td class="course-module-summary"><x-filament::badge color="gray">{{ $group['status'] }}</x-filament::badge></td>
                    <td class="course-module-summary">
                        <div class="course-module-plans">
                            @forelse ($group['plans'] as $plan)
                                <x-filament::badge color="primary">{{ $plan }}</x-filament::badge>
                            @empty
                                <span class="course-content-muted">{{ $group['delivery'] === 'Não se aplica' ? 'Não se aplica' : 'Sem plano vinculado' }}</span>
                            @endforelse
                        </div>
                    </td>
                    <td class="course-module-summary course-content-muted">{{ $group['delivery'] }}</td>
                    <td></td>
                </tr>
            </tbody>
            <tbody id="{{ $manager->getId() }}-module-{{ $group['key'] }}" class="fi-ta-records"
                wire:key="{{ $manager->getId() }}.module.{{ $group['key'] }}.contents"
                x-show="! isGroupCollapsed(@js($group['title']))" x-cloak>
                @foreach ($group['records'] as $content)
                    @php($recordKey = (string) $content->getKey())
                    <tr class="fi-ta-row course-content-row" wire:key="{{ $manager->getId() }}.table.records.{{ $recordKey }}"
                        x-bind:class="{ 'fi-selected': isRecordSelected(@js($recordKey)) }">
                        <td class="fi-ta-cell fi-ta-selection-cell">
                            @if ($table->isRecordSelectable($content))
                            <input type="checkbox" class="fi-ta-record-checkbox fi-checkbox-input" value="{{ $recordKey }}"
                                aria-label="Marcar/desmarcar o item {{ $recordKey }} para ações em massa."
                                data-group="{{ $content->module_id }}" x-on:click="toggleSelectedRecord(@js($recordKey))"
                                x-bind:checked="isRecordSelected(@js($recordKey))"
                                @disabled($table->isSelectionDisabled()) wire:loading.attr="disabled">
                            @endif
                        </td>
                        @foreach ($table->getVisibleColumns() as $column)
                            <td @class(['fi-ta-cell', 'course-content-title' => $column->getName() === 'title'])>
                                {{ (clone $column)->record($content)->recordKey($recordKey) }}
                            </td>
                        @endforeach
                        <td class="fi-ta-cell">
                            <div class="fi-ta-actions">
                                @foreach ($table->getRecordActions() as $action)
                                    @php($recordAction = $action->getClone()->record($content))
                                    @if ($recordAction->isVisible())
                                        {{ $recordAction }}
                                    @endif
                                @endforeach
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        @endforeach
    </table>
</div>
