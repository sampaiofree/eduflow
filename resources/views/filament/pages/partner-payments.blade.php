<x-filament-panels::page>
<div class="partner workspace">
    @if($errors->any())<p class="attention" role="alert">{{ $errors->first() }}</p>@endif
    @foreach($purchases as $purchase)
        <div class="attention">
            <h2>Revisar compra #{{ $purchase->id }}</h2>
            @foreach($purchase->results as $item)
                @if($item['status']==='pending')<p>Produto {{ $item['product_id']??'—' }} · Oferta {{ $item['offer_id'] }} · {{ $item['reason'] }}</p>@endif
            @endforeach
            <button class="secondary mt-3" wire:click="retry({{ $purchase->id }})" wire:loading.attr="disabled">Reprocessar pendências</button>
        </div>
    @endforeach
    {{ $purchases->links() }}
    <div class="panel space-y-4">
        <h2>Conectar plataforma</h2>
        <p>A matrícula manual permanece disponível depois de ativar a integração.</p>
        <div class="flex flex-col gap-3 sm:flex-row">
            @if(!$hook)<button class="primary" wire:click="connect">Kavoo · Recomendada</button>@endif
            <a class="secondary" href="{{ \App\Filament\Resources\Schools\SchoolResource::getUrl('webhooks',['record'=>$school]) }}">Outras plataformas</a>
        </div>
        <p>Para novas integrações, envie apenas vendas aprovadas. O evento ou status precisa indicar <code>SALE_APPROVED</code> ou <code>approved</code>.</p>
        @if($hook)
            <h2 class="border-t border-(--admin-border) pt-5">Kavoo</h2>
            <p>Na Kavoo, cadastre este endereço na integração e habilite a venda aprovada. Inclua todos os produtos que deseja vender. Mantenha o link em segredo.</p>
            <button class="secondary" x-on:click="navigator.clipboard.writeText(@js($url)).then(()=> $el.textContent='Link copiado')">Copiar link de integração</button>
            @if($hook->enabled)
                <p class="notice">Matrícula automática configurada.</p>
            @else
                <div @if($hook->isTesting()) wire:poll.10s @endif class="notice">
                    @if($samples!==null)
                        <strong>Teste recebido.</strong> Confira os dados antes de vincular. Nenhuma matrícula foi criada.
                        @foreach($samples as $sample)
                            @php($matches = $plans->filter(fn($item)=>filled($sample['product_name']??null) && mb_strtolower(trim($sample['product_name']))===mb_strtolower(trim($item->course->title.' '.$item->name))))
                            @if($matches->count()===1)<p>Sugestão pelo nome · {{ $matches->first()->course->title }} · {{ $matches->first()->name }}. Confira os IDs antes de confirmar.</p>@endif
                            <p>{{ $sample['product_name']??'Produto' }} · {{ $sample['product_id']??'—' }} · Oferta {{ $sample['offer_id']??'—' }} · {{ $sample['currency']??'' }} {{ $sample['value']??'—' }}</p>
                        @endforeach
                    @elseif($hook->isTesting())
                        Aguardando teste · {{ ceil(now()->diffInMinutes($hook->testing_until)) }} min restantes
                    @else
                        Janela de teste encerrada.
                    @endif
                    <button class="secondary" wire:click="testAgain">Tentar novamente</button>
                </div>
                @if($canActivate)
                    <button wire:confirm="Confirmar o recebimento exclusivo de compras aprovadas?" wire:click="activate" class="primary">Ativar matrícula automática</button>
                @else
                    <p>A ativação exige teste válido, oferta vinculada a um plano publicado e origem de pagamento homologada pelo EduFlow.</p>
                @endif
            @endif
            <form class="space-y-4 border-t border-(--admin-border) pt-5" wire:submit="link">
                <h2>Vincular oferta</h2>
                <p>Informe os identificadores reais na Kavoo. Dados de exemplo e o link de pagamento não confirmam um vínculo.</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label>ID do produto<input required wire:model="product"></label>
                    <label>ID da oferta<input required wire:model="offer"></label>
                </div>
                <label>Escolher plano<select required wire:model="plan"><option value="">Escolher outro plano</option>@foreach($plans as $item)<option value="{{ $item->id }}">{{ $item->course->title }} · {{ $item->name }} · {{ $item->formattedPrice() }}</option>@endforeach</select></label>
                <button class="primary" wire:loading.attr="disabled">Confirmar vínculo</button>
            </form>
        @endif
        <h2 class="border-t border-(--admin-border) pt-5">Ofertas vinculadas</h2>
        @forelse($links as $link)
            <p>{{ $link->payment_platform }} · {{ $link->external_product_id }} · {{ $link->external_offer_id }} → {{ $link->plan?->name }}</p>
        @empty<p>Nenhuma oferta vinculada ainda.</p>@endforelse
    </div>
</div>
</x-filament-panels::page>
