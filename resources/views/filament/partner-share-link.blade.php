<div class="flex min-w-0 flex-wrap items-center gap-2" x-data="{
    copied: false, manual: false,
    async copy() {
        try {
            await navigator.clipboard.writeText(this.$refs.url.value)
            this.copied = true
            this.manual = false
            setTimeout(() => this.copied = false, 3000)
        } catch {
            this.copied = false
            this.manual = true
            this.$nextTick(() => this.$refs.url.select())
        }
    }
}">
    @if($showAddress ?? false)
        <p class="basis-full truncate text-sm text-(--admin-muted)" title="{{ $linkUrl }}">{{ $linkUrl }}</p>
    @endif
    <a class="secondary max-sm:grow" href="{{ $linkUrl }}" target="_blank" rel="noopener noreferrer">
        {{ $openLabel }}<span class="sr-only"> · {{ $linkName }} em outra aba</span>
        <x-heroicon-m-arrow-top-right-on-square class="size-4 shrink-0" aria-hidden="true" />
    </a>
    <button type="button" @class(['max-sm:grow', 'primary' => $highlight, 'secondary' => !$highlight]) x-on:click="copy()">
        <x-heroicon-o-document-duplicate x-show="!copied" class="size-5 shrink-0" aria-hidden="true" />
        <x-heroicon-m-check x-show="copied" x-cloak class="size-5 shrink-0" aria-hidden="true" />
        <span aria-live="polite" aria-atomic="true">
            <span x-text="copied ? 'Link copiado' : 'Copiar link'">Copiar link</span><span class="sr-only"> · {{ $linkName }}</span>
        </span>
    </button>
    <label x-show="manual" x-cloak class="basis-full text-sm">Selecione e copie o link de {{ $linkName }}
        <input x-ref="url" readonly value="{{ $linkUrl }}" x-on:focus="$el.select()">
    </label>
</div>
