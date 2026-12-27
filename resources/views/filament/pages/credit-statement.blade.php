    <section class="panel space-y-3">
        <h2>Extrato</h2>
        @forelse($entries as $entry)
            <div class="grid grid-cols-[1fr_auto] items-center gap-x-3 border-b border-(--admin-border) pb-3 tabular-nums sm:grid-cols-[1fr_1fr_auto]">
                <time class="max-sm:col-span-2 text-(--admin-muted)">{{ \Illuminate\Support\Carbon::parse($entry->created_at,'UTC')->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</time>
                <span>
                    @if($entry->bonus_credits)
                        Compra · {{ $entry->delta - $entry->bonus_credits }} + {{ $entry->bonus_credits }} de bônus
                    @else
                        {{ ['grant'=>'Adição','welcome'=>'Boas-vindas','consume'=>'Matrícula','recover'=>'Recuperação','reverse'=>'Estorno','remove'=>'Remoção','offset'=>'Compensação','expire'=>'Vencimento'][$entry->kind] }}
                    @endif
                </span>
                <strong @class(['text-emerald-700 dark:text-emerald-300' => $entry->delta > 0])>{{ sprintf('%+d',$entry->delta) }}</strong>
            </div>
        @empty<p>Ainda não há movimentações.</p>@endforelse
        {{ $entries->links() }}
    </section>
