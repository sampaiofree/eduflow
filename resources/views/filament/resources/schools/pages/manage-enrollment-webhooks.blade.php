<x-filament-panels::page>
    <div x-data="{ copied: false, copyFailed: false }" x-on:copy-enrollment-webhook-url.window="try { await navigator.clipboard.writeText($event.detail.url); copied = true; copyFailed = false; setTimeout(() => copied = false, 3000) } catch { copyFailed = true }" class="space-y-6">
        <x-filament::section heading="Como funciona?">
            <p class="text-sm text-gray-600 dark:text-gray-400">Crie um webhook, copie a URL gerada, cadastre na sua plataforma de pagamento e configure o mapeamento dos dados recebidos. Cada webhook pode receber compras de várias ofertas.</p>
            <p class="mt-3 text-sm font-medium">Na plataforma de pagamento, selecione exclusivamente o evento de compra aprovada. Outros eventos podem liberar acesso indevidamente.</p>
        </x-filament::section>
        <p x-show="copied" x-cloak role="status" class="text-sm text-success-600 dark:text-success-400">URL copiada</p>
        <p x-show="copyFailed" x-cloak role="alert" class="text-sm text-danger-600 dark:text-danger-400">Não foi possível copiar. Abra Editar para revelar e selecionar a URL.</p>
        {{ $this->table }}
    </div>

    <x-filament::section heading="Ofertas vinculadas" description="Lista compartilhada pelos webhooks desta escola. A identificação comercial recebida determina o plano que será liberado.">
        <x-slot name="afterHeader">{{ $this->addOfferAction }}</x-slot>
        <div class="space-y-4">
            <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
                <x-filament::input wire:model.live.debounce.300ms="offerSearch" placeholder="Buscar produto, oferta, curso ou plano" aria-label="Buscar ofertas vinculadas" />
            </x-filament::input.wrapper>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-gray-200 dark:border-gray-700"><tr><th class="p-3">ID do produto</th><th class="p-3">ID da oferta</th><th class="p-3">Plataforma de pagamento</th><th class="p-3">Curso</th><th class="p-3">Plano</th><th class="p-3"><span class="sr-only">Ações</span></th></tr></thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse ($offers as $offer)
                            <tr wire:key="offer-{{ $offer->id }}">
                                <td class="p-3 font-mono">{{ $offer->external_product_id ?? '—' }}</td>
                                <td class="p-3 font-mono">{{ $offer->external_offer_id }}</td>
                                <td class="p-3">{{ $offer->payment_platform ?? '—' }}</td><td class="p-3">{{ $offer->licensingPackage?->global_credits ? 'Créditos globais' : ($offer->plan?->course?->title ?? $offer->licensingPackage?->offer?->sourceCourse?->title) }}</td>
                                <td class="p-3">{{ $offer->plan?->name ?? $offer->licensingPackage?->label }} @if ($offer->plan && ($offer->plan->status !== 'active' || $offer->plan->course->status !== 'published'))<span class="text-danger-600 dark:text-danger-400">(indisponível)</span>@endif</td>
                                <td class="p-3"><div class="flex gap-3">{{ ($this->editOfferAction)(['id' => $offer->id]) }} {{ ($this->deleteOfferAction)(['id' => $offer->id]) }}</div></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="p-6 text-center text-gray-500">Nenhuma oferta encontrada. Adicione um código e selecione o curso e o plano.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $offers->links() }}
        </div>
    </x-filament::section>
</x-filament-panels::page>
