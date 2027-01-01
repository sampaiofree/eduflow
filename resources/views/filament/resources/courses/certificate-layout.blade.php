@php
    $certificate = $field->getRecord() ?? ($this instanceof \App\Filament\Resources\Schools\Pages\ManageCertificateTemplate ? $this->getRecord() : null);
    $isSchool = $certificate instanceof \App\Models\School;
    $fields = \App\Services\CertificateRenderer::FIELDS;
    $fields['course_certificate_title'] = 'Nome do curso no certificado';
    $fields['course_title'] = 'Nome do curso no site';
    if (!isset($certificate->certificate_layout_map['certificate_title'])) {
        unset($fields['certificate_title']);
    }
    $templates = [];
    if ($isSchool) {
        foreach (['front' => 'Frente', 'back' => 'Verso'] as $side => $label) {
            $artwork = $certificate->{'certificate_template_'.$side.'_path'};
            if ($artwork) {
                $templates[$side] = [
                    'label' => $label,
                    'image' => route('preview.school-certificate.template', [$certificate, $side, 'v' => hash('sha256', $artwork)]),
                ];
            }
        }
    }
@endphp
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    @if($templates === [])
        <p class="text-sm text-gray-600 dark:text-gray-400">Ao salvar a frente, você poderá posicionar o nome do aluno, o curso, a carga horária e o QR Code.</p>
    @else
        <div wire:key="certificate-map-{{ $certificate->getKey() }}-{{ hash('sha256', json_encode($templates)) }}" class="grid gap-4" x-data="{
            layout: $wire.$entangle(@js($getStatePath())),
            templates: @js($templates),
            fields: @js($fields),
            side: @js(array_key_first($templates)),
            selected: 'student_name',
            examples: @js(\App\Services\CertificateRenderer::EXAMPLE),
            required: @js(['student_name', 'qr_code', 'hours']),
            titles: ['course_certificate_title', 'course_title', 'certificate_title'],
            get missing() {
                const keys = this.required.filter(key => !this.layout?.[key])
                if (!this.titles.some(key => this.layout?.[key])) keys.push('course_certificate_title')
                return keys
            },
            get removable() {
                if (this.required.includes(this.selected)) return false
                return !this.titles.includes(this.selected) || this.titles.some(key => key !== this.selected &amp;&amp; this.layout?.[key])
            },
            chooseSide(side) {
                this.side = side
                if (this.selected === 'curriculum' || this.selected === 'qr_code') {
                    this.selected = side === 'front' ? 'qr_code' : 'curriculum'
                }
            },
            chooseField(key) {
                this.selected = key
                if (this.box) this.side = this.box.page
                else if (key === 'qr_code') this.side = 'front'
                else if (key === 'curriculum') this.side = 'back'
            },
            drag: null,
            ratio: 1,
            sourceWidth: 1000,
            stageWidth: 1000,
            observer: null,
            init() {
                this.chooseField(this.missing[0] ?? 'student_name')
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
                if (this.box) return
                const area = event.currentTarget.getBoundingClientRect()
                this.position(
                    Number(((event.clientX - area.left) / area.width).toFixed(4)),
                    Number(((event.clientY - area.top) / area.height).toFixed(4)),
                )
            },
            remove() {
                if (!this.removable) return
                const updated = { ...this.layout }
                delete updated[this.selected]
                this.layout = updated
            },
        }">
            <div class="space-y-2">
                <h2 class="text-lg font-semibold">Onde vão aparecer os dados?</h2>
                <p class="text-sm text-(--admin-muted)">Escolha um dado e toque na imagem para adicioná-lo. Arraste o texto para mudar de lugar ou puxe o canto para ajustar a largura.</p>
                <div x-cloak x-show="missing.length" class="space-y-2 rounded-xl bg-amber-50 p-4 text-sm text-amber-950 dark:bg-amber-400/10 dark:text-amber-100">
                    <p role="status" class="font-semibold">Falta posicionar</p>
                    <div class="flex flex-wrap gap-2">
                        <template x-for="key in missing" :key="key">
                            <button type="button" class="min-h-10 rounded-lg border border-current px-3" :class="selected === key ? 'font-bold underline' : ''"
                                @click="chooseField(key)" x-text="fields[key]"></button>
                        </template>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-end gap-3">
                @if(count($templates) > 1)
                    <div class="flex gap-1 rounded-xl bg-(--admin-background) p-1" role="group" aria-label="Lado do certificado">
                        @foreach($templates as $side => $template)
                            <button type="button" class="min-h-10 rounded-lg px-4 text-sm font-semibold" @click="chooseSide('{{ $side }}')"
                                :aria-pressed="side === '{{ $side }}'" :class="side === '{{ $side }}' ? 'bg-(--admin-primary) text-white' : ''">
                                {{ $template['label'] }}
                            </button>
                        @endforeach
                    </div>
                @endif
                <label class="grid min-w-0 gap-1 text-sm font-medium max-sm:w-full">
                    Dado do certificado
                    <select :value="selected" @change="chooseField($event.target.value)" class="min-h-11 w-full rounded-lg border border-(--admin-input-border) bg-(--admin-surface) px-3 py-2">
                        @foreach($fields as $field => $label)
                            <option value="{{ $field }}" @disabled($field === 'curriculum' && !isset($templates['back']))>{{ $label }}{{ $field === 'curriculum' && !isset($templates['back']) ? ' (somente no verso)' : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="button" x-show="!box || box.page !== side" class="min-h-11 rounded-lg bg-(--admin-primary) px-4 text-sm font-semibold text-white"
                    @click="position()" x-text="box ? 'Mover para ' + templates[side].label.toLowerCase() : 'Adicionar à imagem'"></button>
            </div>
            <p x-show="overlaps" role="status" class="text-sm text-amber-700 dark:text-amber-400">Um dado está por cima de outro. Arraste para separá-los.</p>
            <div x-ref="stage" class="relative overflow-hidden rounded-lg border border-gray-300 dark:border-gray-700" style="container-type: inline-size">
                <img :src="templates[side].image" :alt="'Arte base · ' + templates[side].label" class="block w-full" @load="ratio = $event.target.naturalWidth / $event.target.naturalHeight; sourceWidth = $event.target.naturalWidth; stageWidth = $event.target.clientWidth">
                <div class="absolute inset-0" :class="!box ? 'cursor-crosshair' : ''" @click.self="mark($event)">
                    <template x-for="(item, key) in (layout || {})" :key="key">
                        <div x-show="item.page === side" class="certificate-map-text absolute touch-none cursor-move border bg-white/70"
                            :class="key === selected ? 'border-blue-600' : 'border-gray-500'"
                            :style="itemStyle(item, key)" role="button" tabindex="0" :aria-label="'Mover ' + fields[key]"
                            @keydown.enter.prevent="selected = key" @pointerdown.stop="begin($event, key)"
                            @pointermove.prevent="move($event)" @pointerup="drag = null" @pointercancel="drag = null">
                            <span x-text="key === 'qr_code' ? 'QR · TESTE' : examples[key]"></span>
                            <button type="button" x-show="key === selected" class="absolute -right-2 -bottom-2 size-5 touch-none cursor-se-resize rounded-full border-2 border-white bg-blue-700 shadow"
                                :aria-label="'Redimensionar ' + fields[key]" @pointerdown.stop="begin($event, key, true)"
                                @pointermove.stop.prevent="move($event)" @pointerup.stop="drag = null" @pointercancel="drag = null"></button>
                        </div>
                    </template>
                </div>
            </div>

            <template x-if="box &amp;&amp; box.page === side">
                <div class="space-y-4 rounded-xl border border-(--admin-border) bg-(--admin-surface) p-4 text-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <strong x-text="fields[selected]"></strong>
                        <button type="button" x-show="removable" class="font-semibold text-danger-600 underline dark:text-danger-400" @click="remove()">Remover da imagem</button>
                    </div>
                    <template x-if="selected !== 'qr_code'">
                        <div class="flex flex-wrap items-center gap-4">
                            <label class="grid gap-1">
                                Alinhamento
                                <select x-model="layout[selected].align" class="min-h-10 rounded-lg border border-(--admin-input-border) bg-(--admin-surface) px-3 py-2">
                                    <option value="left">Esquerda</option>
                                    <option value="center">Centralizado</option>
                                    <option value="right">Direita</option>
                                </select>
                            </label>
                            <label class="grid gap-1">Cor do texto
                                <input type="color" x-model="layout[selected].color" class="h-10 w-full rounded-lg border border-(--admin-border) bg-transparent p-1">
                            </label>
                            <label class="flex items-center gap-2"><input type="checkbox" x-model="layout[selected].bold">Negrito</label>
                            <label class="flex items-center gap-2"><input type="checkbox" :checked="layout[selected].auto_fit ?? true" @change="layout[selected].auto_fit = $event.target.checked">Ajustar o texto ao espaço</label>
                        </div>
                    </template>
                    <details class="border-t border-(--admin-border) pt-3">
                        <summary class="cursor-pointer font-semibold">Ajustes avançados</summary>
                        <p class="my-3 text-(--admin-muted)">Use valores proporcionais à imagem. Por exemplo, 0,5 na posição horizontal começa no meio da imagem.</p>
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
                                        Código da cor
                                        <input type="text" pattern="#[a-fA-F0-9]{6}" maxlength="7" x-model="layout[selected].color" class="w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 dark:border-gray-700">
                                    </label>
                                    <template x-if="selected === 'curriculum'">
                                        <div class="contents">
                                            <label class="grid gap-1 text-sm">Altura da área<input type="number" min="0.01" max="1" step="0.001" x-model.number="layout[selected].height" class="w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 dark:border-gray-700"></label>
                                            <label class="grid gap-1 text-sm">Espaçamento entre linhas<input type="number" min="1" max="2" step="0.1" x-model.number="layout[selected].line_spacing" class="w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 dark:border-gray-700"></label>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </details>
                </div>
            </template>
        </div>
    @endif
</x-dynamic-component>
