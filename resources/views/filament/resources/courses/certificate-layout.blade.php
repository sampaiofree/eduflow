@php
    $certificate = $field->getRecord() ?? ($this instanceof \App\Filament\Resources\Schools\Pages\ManageCertificateTemplate ? $this->getRecord() : null);
    $isSchool = $certificate instanceof \App\Models\School;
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
    } elseif ($isSchool) {
        foreach (['front' => 'Frente', 'back' => 'Verso'] as $side => $label) {
            if ($certificate->{'certificate_template_'.$side.'_path'}) {
                $templates[$side] = [
                    'label' => $label,
                    'image' => route('preview.school-certificate.template', [$certificate, $side]),
                    'test' => route('preview.school-certificate.test', [$certificate, $side]),
                ];
            }
        }
    }
@endphp
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    @if($templates === [])
        <p class="text-sm text-gray-600 dark:text-gray-400">Envie e salve a imagem da frente para abrir o mapa.</p>
    @else
        <div wire:key="certificate-map-{{ $certificate->getKey() }}-{{ hash('sha256', json_encode($templates)) }}" class="grid gap-4" x-data="{
            layout: $wire.$entangle(@js($getStatePath())),
            templates: @js($templates),
            fields: @js($fields),
            side: @js(array_key_first($templates)),
            selected: 'student_name',
            examples: @js(\App\Services\CertificateRenderer::EXAMPLE),
            required: @js($isSchool ? ['student_name', 'qr_code', 'hours'] : ['student_name', 'qr_code']),
            drag: null,
            ratio: 1,
            sourceWidth: 1000,
            stageWidth: 1000,
            observer: null,
            init() {
                this.$nextTick(() => {
                    this.observer = new ResizeObserver(entries => { this.stageWidth = entries[0].contentRect.width })
                    this.observer.observe(this.$refs.stage)
                })
            },
            destroy() { this.observer?.disconnect() },
            previewSize(item, key) {
                if (!item.font_ratio) return 14
                let size = Math.round(item.font_ratio * this.sourceWidth)
                const minimum = Math.max(10, Math.ceil(this.sourceWidth * 0.005))
                if (item.auto_fit ?? true) {
                    const canvas = document.createElement('canvas').getContext('2d')
                    for (; size > minimum; size--) {
                        canvas.font = (item.bold ? '700 ' : '400 ') + (size * 4 / 3) + 'px Certificate Map'
                        const width = item.width * this.sourceWidth
                        const text = this.examples[key] ?? ''
                        if (!item.height) {
                            if (canvas.measureText(text).width <= width) break
                        } else {
                            let lines = 0
                            for (const paragraph of text.split('\n')) {
                                let line = ''
                                for (const word of paragraph.split(/\s+/)) {
                                    const candidate = line ? line + ' ' + word : word
                                    if (canvas.measureText(candidate).width <= width) line = candidate
                                    else { lines++; line = word }
                                }
                                lines++
                            }
                            if (lines * size * 4 / 3 * (item.line_spacing ?? 1.2) <= item.height * this.sourceWidth / this.ratio) break
                        }
                    }
                }
                return size * 4 / 3 * this.stageWidth / this.sourceWidth
            },
            clamp(value, min, max) { return Number(Math.max(min, Math.min(max, value)).toFixed(4)) },
            begin(event, key, resize = false) {
                this.selected = key
                this.drag = { key, resize, x: event.clientX, y: event.clientY, original: { ...this.layout[key] } }
                event.currentTarget.setPointerCapture(event.pointerId)
            },
            move(event) {
                if (!this.drag) return
                const { key, resize, x, y, original } = this.drag
                const bounds = this.$refs.stage.getBoundingClientRect()
                const dx = (event.clientX - x) / bounds.width
                const dy = (event.clientY - y) / bounds.height
                const box = { ...original }
                if (resize) {
                    if (key === 'qr_code') box.size = this.clamp(original.size + dx, 0.05, Math.min(1 - box.x, (1 - box.y) / this.ratio))
                    else {
                        box.width = this.clamp(original.width + dx, 0.01, 1 - box.x)
                        if (key === 'curriculum') box.height = this.clamp(original.height + dy, 0.01, 1 - box.y)
                    }
                } else {
                    box.x = this.clamp(original.x + dx, 0, 1 - (box.size ?? box.width))
                    box.y = this.clamp(original.y + dy, 0, 1 - (box.size ? box.size * this.ratio : (box.height ?? box.font_ratio * this.ratio * 1.34)))
                }
                this.layout = { ...this.layout, [key]: box }
            },
            itemStyle(item, key) {
                return {
                    left: (item.x * 100) + '%', top: (item.y * 100) + '%',
                    width: ((item.size ?? item.width) * 100) + '%',
                    height: item.height ? (item.height * 100) + '%' : '',
                    aspectRatio: item.size ? '1' : '',
                    fontSize: this.previewSize(item, key) + 'px',
                    textAlign: item.align ?? 'left', color: item.color ?? '#172033',
                    fontWeight: item.bold ? 700 : 400, lineHeight: item.line_spacing ?? 1,
                    whiteSpace: item.height ? 'pre-wrap' : 'nowrap', overflowWrap: 'anywhere',
                }
            },
            get overlaps() {
                const entries = Object.entries(this.layout || {}).filter(([, item]) => item.page === this.side)
                return entries.some(([key, a], i) => entries.slice(i + 1).some(([, b]) => {
                    const height = item => item.size ? item.size * this.ratio : (item.height ?? item.font_ratio * this.ratio * 1.34)
                    return a.x < b.x + (b.width ?? b.size) &amp;&amp; a.x + (a.width ?? a.size) > b.x &amp;&amp; a.y < b.y + height(b) &amp;&amp; a.y + height(a) > b.y
                }))
            },
            get box() { return this.layout?.[this.selected] },
            position(x = 0.1, y = 0.2) {
                if ((this.selected === 'qr_code' &amp;&amp; this.side !== 'front') || (this.selected === 'curriculum' &amp;&amp; this.side !== 'back')) return
                const sizes = this.selected === 'qr_code'
                    ? { size: 0.22 }
                    : { width: 0.45, font_ratio: 0.025, align: 'left', color: '#172033', bold: false, auto_fit: true, ...(this.selected === 'curriculum' ? { height: 0.5, line_spacing: 1.2 } : {}) }
                this.layout = { ...this.layout, [this.selected]: {
                    ...(this.box ?? sizes), page: this.side, x: this.clamp(x, 0, 1 - (this.box?.size ?? this.box?.width ?? sizes.size ?? sizes.width)), y: this.clamp(y, 0, 1 - ((this.box?.size ?? sizes.size) ? (this.box?.size ?? sizes.size) * this.ratio : (this.box?.height ?? sizes.height ?? 0.05))),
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
            <p class="text-sm text-gray-600 dark:text-gray-400">Adicione um campo, arraste para posicionar e use a alça para redimensionar. As medidas são proporcionais à arte. Salve e abra a prévia renderizada para conferir o ajuste automático e a impressão.</p>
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
                    :disabled="(selected === 'qr_code' &amp;&amp; side !== 'front') || (selected === 'curriculum' &amp;&amp; side !== 'back')">Posicionar nesta face</button>
                @if(filled($isSchool ? $certificate->certificate_layout_map : $certificate->layout_map))
                    <a class="text-sm font-semibold text-primary-700 underline dark:text-primary-400" :href="templates[side].test" target="_blank" rel="noopener">Abrir prévia salva</a>
                @endif
            </div>

            <p x-show="overlaps" role="status" class="text-sm text-amber-700 dark:text-amber-400">Há campos sobrepostos. Separe as áreas antes de usar o modelo.</p>
            <div class="flex flex-wrap gap-2 text-sm" aria-label="Campos mapeados">
                <template x-for="key in Object.keys(layout || {})" :key="key">
                    <button type="button" class="rounded border px-2 py-1" @click="selected = key; side = layout[key].page" x-text="fields[key]"></button>
                </template>
            </div>
            <div x-ref="stage" class="relative overflow-hidden rounded-lg border border-gray-300 dark:border-gray-700" style="container-type: inline-size">
                <img :src="templates[side].image" :alt="'Arte base · ' + templates[side].label" class="block w-full" @load="ratio = $event.target.naturalWidth / $event.target.naturalHeight; sourceWidth = $event.target.naturalWidth; stageWidth = $event.target.clientWidth">
                <div class="absolute inset-0 cursor-crosshair" @click.self="mark($event)">
                    <template x-for="(item, key) in (layout || {})" :key="key">
                        <div x-show="item.page === side" class="certificate-map-text absolute touch-none cursor-move border bg-white/70"
                            :class="key === selected ? 'border-blue-600' : 'border-gray-500'"
                            :style="itemStyle(item, key)" role="button" tabindex="0" :aria-label="'Mover ' + fields[key]"
                            @keydown.enter.prevent="selected = key" @pointerdown.stop="begin($event, key)"
                            @pointermove.prevent="move($event)" @pointerup="drag = null" @pointercancel="drag = null">
                            <span x-text="key === 'qr_code' ? 'QR · TESTE' : examples[key]"></span>
                            <button type="button" class="absolute -right-1 -bottom-1 h-3 w-3 touch-none cursor-se-resize border border-blue-800 bg-white"
                                :aria-label="'Redimensionar ' + fields[key]" @pointerdown.stop="begin($event, key, true)"
                                @pointermove.stop.prevent="move($event)" @pointerup.stop="drag = null" @pointercancel="drag = null"></button>
                        </div>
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
                                    <input type="text" pattern="#[a-fA-F0-9]{6}" maxlength="7" aria-label="Cor HEX" x-model="layout[selected].color" class="w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 dark:border-gray-700">
                                    <input type="color" x-model="layout[selected].color" class="h-9 w-full rounded-lg border border-gray-300 bg-transparent dark:border-gray-700">
                                </label>
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" x-model="layout[selected].bold">Negrito</label>
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" :checked="layout[selected].auto_fit ?? true" @change="layout[selected].auto_fit = $event.target.checked">Ajustar fonte para caber</label>
                                <template x-if="selected === 'curriculum'">
                                    <div class="contents">
                                        <label class="grid gap-1 text-sm">Altura da área<input type="number" min="0.01" max="1" step="0.001" x-model.number="layout[selected].height" class="w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 dark:border-gray-700"></label>
                                        <label class="grid gap-1 text-sm">Espaçamento entre linhas<input type="number" min="1" max="2" step="0.1" x-model.number="layout[selected].line_spacing" class="w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 dark:border-gray-700"></label>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                    <button type="button" class="w-fit text-sm font-semibold text-danger-600 underline dark:text-danger-400" :disabled="required.includes(selected)" @click="remove()">Remover posição</button>
                </div>
            </template>
        </div>
    @endif
</x-dynamic-component>
