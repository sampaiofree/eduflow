<x-filament-panels::page>
    @if(app(\App\Services\PartnerPlatform::class)->missingSupport($school))
        <x-filament::section heading="WhatsApp de suporte obrigatório">
            <p class="mb-3 text-sm">Você pode importar os cursos agora. Para liberar as páginas públicas, cadastre e confirme o WhatsApp pelo qual os alunos vão solicitar o acesso e recuperar a senha.</p>
            <x-filament::button tag="a" :href="\App\Filament\Resources\Schools\SchoolResource::getUrl('edit', ['record' => $school])">Cadastrar WhatsApp</x-filament::button>
        </x-filament::section>
    @endif
    @if($school->partner_since)
        <x-filament::section heading="Selecionar conteúdos ou montar um combo">
            @foreach($licenses as $license)
                <div class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <strong>{{ $license->offer->headline }}</strong>
                    {{ ($this->importAction)(['id' => $license->id]) }}
                </div>
            @endforeach
            {{ $licenses->links() }}
        </x-filament::section>
    @else
    <div class="grid gap-4" wire:poll.10s>
        @if($catalog)
            <x-filament::section :heading="$licenses->isEmpty() ? 'Escolha um curso do EduFlow para começar' : 'Cursos disponíveis'">
                @forelse($catalog as $offer)
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 py-3">
                        <p class="font-medium">{{ $offer->headline }}</p>
                        <x-filament::button tag="a" :href="route('licensing.show', $offer->public_key)">Ver oferta</x-filament::button>
                    </div>
                @empty
                    <p class="text-sm text-gray-600" role="status">Nenhuma oferta de licenciamento está disponível no momento.</p>
                @endforelse
                {{ $catalog->links() }}
            </x-filament::section>
        @endif
        @foreach($licenses as $license)
            @php($saldo = (int) $license->unit_balance - (int) $license->debt_count)
            @php($processes = $imports->get($license->id, collect()))
            @php($contentCounts = $counts->get($license->offer_id, collect())->pluck('quantity', 'type'))
            <x-filament::section :heading="$license->offer->headline">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><p class="text-2xl font-bold">{{ $saldo }} créditos</p><p class="text-sm text-gray-600">{{ $contentCounts->get('video', 0) }} {{ (int) $contentCounts->get('video', 0) === 1 ? 'aula' : 'aulas' }} · {{ $contentCounts->get('pdf', 0) }} {{ (int) $contentCounts->get('pdf', 0) === 1 ? 'apostila' : 'apostilas' }}</p><p class="text-sm text-gray-600">{{ $license->producer->name }} · {{ $license->state === 'suspended' ? 'Saldo congelado' : ($saldo < 0 ? 'Saldo a compensar' : 'Saldo compartilhado') }}</p>@if($license->next_expiry && $license->state === 'active')<p class="text-sm">Próximo vencimento: {{ \Illuminate\Support\Carbon::parse($license->next_expiry, 'UTC')->setTimezone('America/Sao_Paulo')->subSecond()->format('d/m/Y') }}</p>@endif</div>
                    <div class="flex flex-wrap items-start gap-2">
                        @if($license->state === 'active' && $saldo >= 0 && app(\App\Services\SchoolCapabilities::class)->importLicensed($school) && app(\App\Services\LicensingSettings::class)->allowsImports($license->producer))
                            @if(app(\App\Services\SchoolCapabilities::class)->exclusive()) {{ ($this->fullImportAction)(['id' => $license->id]) }} @elseif($license->courseLicenses->isEmpty() && $processes->isEmpty())<p class="w-full text-sm text-gray-600">Criar o curso não gasta créditos. Cada matrícula utiliza um crédito desta licença e o vínculo é permanente.</p><x-filament::button wire:click="createFull({{ $license->id }})" wire:loading.attr="disabled">Criar curso completo</x-filament::button>@endif
                            {{ ($this->importAction)(['id' => $license->id]) }}
                            @if($license->courseLicenses->isNotEmpty())<x-filament::button color="gray" wire:click="mountAction('import', {id: {{ $license->id }}, updates: true})">Ver atualizações</x-filament::button>@endif
                        @endif
                        <x-filament::button color="gray" wire:click="viewEntries({{ $license->id }})">Extrato</x-filament::button>
                        @if($license->state === 'active' && app(\App\Services\SchoolCapabilities::class)->importLicensed($school) && app(\App\Services\LicensingOfferWriter::class)->available($license->offer) && config('eduflow.licensing.paid_provider_verified') && app(\App\Services\LicensingOfferWriter::class)->packages($license->offer, true)->contains(fn ($package) => ! $package->is_free))<x-filament::button color="gray" tag="a" :href="route('licensing.show', $license->offer->public_key)">Comprar créditos</x-filament::button>@endif
                    </div>
                </div>
                @if($license->state === 'suspended')<p role="status" class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Licença suspensa em {{ $license->suspended_at?->format('d/m/Y') }}. {{ $license->suspension_reason }}. Os acessos já concedidos permanecem ativos.</p>@endif
                @if($saldo < 0)<p class="mt-3 text-sm">Os próximos {{ abs($saldo) }} créditos serão usados para compensar o saldo.</p>@endif
                @foreach($license->courseLicenses as $link)
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 pt-3"><p>{{ $link->course->title }} <span class="text-xs text-gray-600">{{ $link->course->status === 'draft' ? 'Rascunho' : 'Curso vinculado' }}</span></p><x-filament::button tag="a" :href="$this->courseUrl($link->course_id)">Abrir curso</x-filament::button></div>
                @endforeach
                @foreach($processes->where('state', '!=', 'complete') as $process)
                    <div class="mt-3 rounded-lg border border-gray-200 p-3 text-sm" role="status">
                        @if($process->state === 'failed')
                            <p>{{ $process->failure_code === 'storage_required' ? 'Conecte o armazenamento da sua escola para guardar as apostilas.' : 'Não foi possível concluir a cópia. Seu saldo está intacto.' }}</p>
                            <div class="mt-2 flex flex-wrap gap-2">@if($process->failure_code === 'storage_required')<x-filament::button tag="a" :href="$this->storageUrl($school->id)">Configurar armazenamento</x-filament::button>@endif<x-filament::button color="gray" wire:click="retryImport({{ $process->id }})" wire:loading.attr="disabled">Tentar novamente</x-filament::button></div>
                        @else<p>Copiando conteúdos. Você pode continuar outras tarefas e retornar depois.</p>@endif
                    </div>
                @endforeach
            </x-filament::section>
        @endforeach
        {{ $licenses->links() }}
        @php($configureDelivery = !$deliveryReady && auth()->user()->can('manageIntegrations', $school))
        @if(!$storageReady || $configureDelivery)<x-filament::section heading="Preparar minha escola">
            <div class="flex flex-wrap gap-2">@unless($storageReady)<x-filament::button tag="a" color="gray" :href="$this->storageUrl($school->id)">Configurar armazenamento</x-filament::button>@endunless @if($configureDelivery)<x-filament::button tag="a" color="gray" :href="$this->integrationsUrl($school->id)">Configurar envio</x-filament::button>@endif</div>
        </x-filament::section>@endif
        @if($detail)
            <x-filament::section :heading="'Extrato · '.$detail->offer->headline">
                <div class="grid gap-2 text-sm">
                    @foreach($entries as $entry)<div class="flex flex-wrap justify-between gap-2 border-b border-gray-200 py-2"><span>{{ match($entry->kind) { 'grant'=>'Concessão', 'consume'=>'Matrícula', 'recover'=>'Recuperação', 'expire'=>'Expiração', 'reverse'=>'Estorno', 'offset'=>'Compensação', 'cancel_debt'=>'Baixa de compensação', default=>$entry->kind } }} · Lote {{ $entry->lot_id }}</span><span>{{ \Illuminate\Support\Carbon::parse($entry->occurred_at)->format('d/m/Y H:i') }} · {{ $entry->delta > 0 ? '+' : '' }}{{ $entry->delta }}</span></div>@endforeach
                    {{ $entries->links() }}
                </div>
                <h3 class="mt-6 font-semibold">Lotes</h3>
                @foreach($lots as $lot)<p class="mt-2 text-sm">Lote {{ $lot->id }} · {{ $lot->initial_quantity }} créditos · {{ $lot->initial_expires_at ? \Illuminate\Support\Carbon::parse($lot->initial_expires_at, 'UTC')->setTimezone('America/Sao_Paulo')->subSecond()->format('d/m/Y') : 'Sem vencimento' }} · {{ $lot->reversed_at ? 'Estornado' : 'Concedido' }}</p>@endforeach
                {{ $lots->links() }}
                <h3 class="mt-4 font-semibold">Validade dos créditos disponíveis</h3>
                @foreach($deadlines as $deadline)<p class="mt-2 text-sm">Lote {{ $deadline->lot_id }} · {{ $deadline->quantity }} créditos · {{ $deadline->frozen_seconds !== null ? 'Prazo congelado' : ($deadline->expires_at ? 'Até '.\Illuminate\Support\Carbon::parse($deadline->expires_at, 'UTC')->setTimezone('America/Sao_Paulo')->subSecond()->format('d/m/Y') : 'Sem vencimento') }}</p>@endforeach
            </x-filament::section>
        @endif
    </div>
    @endif
</x-filament-panels::page>
