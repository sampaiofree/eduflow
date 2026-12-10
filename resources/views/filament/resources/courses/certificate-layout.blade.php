@php
    $certificate = $field->getRecord();
    $fields = \App\Services\CertificateRenderer::FIELDS;
    $templates = [];
    if ($certificate instanceof \App\Models\Certificate) {
        foreach (['front' => 'Frente', 'back' => 'Verso'] as $side => $label) {
            if ($certificate->{'template_'.$side.'_path'}) {
                $parameters = [$certificate->course_id, $certificate->id, $side];
                $templates[$side] = [
                    'label' => $label,
                    'image' => route('preview.certificate.template', $parameters),
                    'test' => route('preview.certificate.test', $parameters),
                ];
            }
        }
    }
@endphp
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    @if($templates === [])
        <p class="text-sm text-gray-600 dark:text-gray-400">Envie e salve a imagem da frente para abrir o mapa.</p>
    @else
        <div class="grid gap-4" x-data="{
            layout: $wire.$entangle(@js($getStatePath())),
            templates: @js($templates),
            fields: @js($fields),
            side: @js(array_key_first($templates)),
            selected: 'student_name',
            get box() { return this.layout?.[this.selected] },
            position(x = 0.1, y = 0.2) {
                if (this.selected === 'qr_code' && this.side !== 'front') return
                const sizes = this.selected === 'qr_code'
                    ? { size: 0.22 }
                    : { width: 0.45, font_ratio: 0.025, align: 'left', color: '#172033' }
                this.layout = { ...this.layout, [this.selected]: {
                    ...(this.box ?? sizes), page: this.side, x, y,
                } }
            },
            mark(event) {
                const area = event.currentTarget.getBoundingClientRect()
                this.position(
                    Number(((event.clientX - area.left) / area.width).toFixed(4)),
                    Number(((event.clientY - area.top) / area.height).toFixed(4)),
                )
            },
            remove() {
                const updated = { ...this.layout }
                delete updated[this.selected]
                this.layout = updated
            },
        }">
            <p class="text-sm text-gray-600 dark:text-gray-400">Selecione um campo e clique na arte, ou posicione com os controles abaixo. Salve o mapa para testar a renderização.</p>
            <div class="flex flex-wrap items-end gap-4">
                <label class="grid gap-1 text-sm font-medium">
                    Face
                    <select x-model="side" class="rounded-lg border border-gray-300 bg-transparent px-3 py-2 dark:border-gray-700">
                        @foreach($templates as $side => $template)
                            <option value="{{ $side }}">{{ $template['label'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="grid gap-1 text-sm font-medium">
                    Campo
                    <select x-model="selected" class="rounded-lg border border-gray-300 bg-transparent px-3 py-2 dark:border-gray-700">
                        @foreach($fields as $field => $label)
                            <option value="{{ $field }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="button" class="text-sm font-semibold text-primary-700 underline disabled:opacity-50 dark:text-primary-400" @click="position()"
                    :disabled="selected === 'qr_code' && side !== 'front'">Posicionar nesta face</button>
                @if(filled($certificate->layout_map))
                    <a class="text-sm font-semibold text-primary-700 underline dark:text-primary-400" :href="templates[side].test" target="_blank" rel="noopener">Abrir prévia salva</a>
                @endif
            </div>

            <div class="relative overflow-hidden rounded-lg border border-gray-300 dark:border-gray-700">
                <img :src="templates[side].image" :alt="'Arte base · ' + templates[side].label" class="block w-full">
                <div class="absolute inset-0 cursor-crosshair" aria-hidden="true" @click="mark($event)">
                    <template x-for="(item, key) in (layout || {})" :key="key">
                        <div x-show="item.page === side" class="pointer-events-none absolute min-h-5 border bg-white/85 text-xs font-semibold text-gray-900"
                            :class="key === selected ? 'border-blue-600' : 'border-gray-500'"
                            :style="{ left: (item.x * 100) + '%', top: (item.y * 100) + '%', width: ((item.size ?? item.width) * 100) + '%', aspectRatio: item.size ? '1' : '' }"
                            x-text="fields[key]"></div>
                    </template>
                </div>
            </div>

            <template x-if="box">
                <div class="grid gap-3">
                    <p class="text-sm" x-text="fields[selected] + ' · ' + (templates[box.page]?.label ?? box.page)"></p>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        @foreach(['x' => 'Posição horizontal', 'y' => 'Posição vertical'] as $coordinate => $label)
                            <label class="grid gap-1 text-sm">
                                {{ $label }}
                                <input type="number" min="0" max="1" step="0.0001" x-model.number="layout[selected].{{ $coordinate }}" class="w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 dark:border-gray-700">
                            </label>
                        @endforeach
                        <template x-if="selected === 'qr_code'">
                            <label class="grid gap-1 text-sm">
                                Tamanho do QR
                                <input type="number" min="0.0001" max="1" step="0.0001" x-model.number="layout[selected].size" class="w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 dark:border-gray-700">
                            </label>
                        </template>
                        <template x-if="selected !== 'qr_code'">
                            <div class="contents">
                                <label class="grid gap-1 text-sm">
                                    Largura do texto
                                    <input type="number" min="0.0001" max="1" step="0.0001" x-model.number="layout[selected].width" class="w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 dark:border-gray-700">
                                </label>
                                <label class="grid gap-1 text-sm">
                                    Tamanho da fonte
                                    <input type="number" min="0.005" max="0.15" step="0.0001" x-model.number="layout[selected].font_ratio" class="w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 dark:border-gray-700">
                                </label>
                                <label class="grid gap-1 text-sm">
                                    Alinhamento
                                    <select x-model="layout[selected].align" class="w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 dark:border-gray-700">
                                        <option value="left">Esquerda</option>
                                        <option value="center">Centralizado</option>
                                        <option value="right">Direita</option>
                                    </select>
                                </label>
                                <label class="grid gap-1 text-sm">
                                    Cor
                                    <input type="color" x-model="layout[selected].color" class="h-9 w-full rounded-lg border border-gray-300 bg-transparent dark:border-gray-700">
                                </label>
                            </div>
                        </template>
                    </div>
                    <button type="button" class="w-fit text-sm font-semibold text-danger-600 underline dark:text-danger-400" @click="remove()">Remover posição</button>
                </div>
            </template>
        </div>
    @endif
</x-dynamic-component>
