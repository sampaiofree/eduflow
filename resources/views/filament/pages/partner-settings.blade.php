<x-filament-panels::page>
<div class="partner workspace">
    @php($emailReady = $official->smtp_enabled && $official->smtp_verified_at)
    @if($school)
        <div class="panel flex flex-wrap items-center justify-between gap-3">
            <div>
                <a class="text-sm" href="{{ $this::getUrl(['section' => 'schools']) }}"><x-heroicon-m-arrow-left class="size-4"/>Voltar às parceiras</a>
                <h2>{{ $school->name }}</h2>
            </div>
            <form method="POST" action="{{ route('admin.context') }}">
                @csrf
                <input type="hidden" name="school_id" value="{{ $school->id }}">
                <button class="secondary" name="mode" value="support"><x-heroicon-o-lifebuoy class="size-5"/>Entrar em suporte</button>
            </form>
        </div>
    @endif
    @if($errors->any() && ($section !== 'schools' || !$errors->hasAny(['quantity','reason','days','balance','school','restriction','offer'])))
        <p class="attention" role="alert">{{ $errors->first() }}</p>
    @endif
    @if($section === 'settings')
    <form class="panel space-y-4" wire:submit="configure">
        <h2>Entrada de novas escolas</h2>
        @if(!$emailReady)
            <div class="attention" role="alert">
                @if($autoConfirm)
                    O cadastro público local tem confirmação automática. Para enviar convites, configure o e-mail da escola oficial.
                @else
                    Configure e teste o e-mail da escola oficial para liberar o envio de convites e confirmações de cadastro.
                @endif
                <a href="{{ \App\Filament\Resources\Schools\SchoolResource::getUrl('integrations', ['record' => $official]) }}">Configurar e-mail</a>
            </div>
        @endif
        <div class="grid gap-3 lg:grid-cols-2">
            <label>Como as escolas podem entrar?
                <select wire:model="options.mode">@foreach(\App\Services\PartnerPlatform::MODES as $value=>$name)<option value="{{ $value }}">{{ $name }}</option>@endforeach</select>
            </label>
            <label>Créditos de boas-vindas
                <select wire:model="options.welcome"><option value="off">Sem créditos iniciais</option><option value="automatic">Automático após validar o documento</option><option value="manual">Resgate manual</option></select>
            </label>
        </div>
        @if($open)
            <div class="space-y-2" wire:show="options.mode === 'public'" x-data="{
                feedback: '',
                async copyLink() {
                    const field = this.$refs.registrationLink
                    this.feedback = ''
                    try {
                        await navigator.clipboard.writeText(field.value)
                    } catch {
                        field.focus()
                        field.select()
                        try {
                            if (document.execCommand('copy')) {
                                this.feedback = 'Link copiado.'
                                return
                            }
                        } catch {}
                        this.feedback = 'Link selecionado. Use ⌘C no Mac, Ctrl+C no Windows ou a opção Copiar no celular.'
                        return
                    }
                    this.feedback = 'Link copiado.'
                }
            }">
                <label for="registration-link">Link de cadastro gratuito</label>
                <div class="flex flex-col gap-3 sm:flex-row">
                    <input id="registration-link" x-ref="registrationLink" type="url" readonly
                        value="{{ route('partner.create') }}" x-on:focus="$el.select()" x-on:click="$el.select()">
                    <button type="button" class="primary shrink-0" x-on:click="copyLink()">Copiar link de cadastro</button>
                </div>
                <p role="status" x-text="feedback" x-show="feedback"></p>
            </div>
        @elseif(!$autoConfirm && $emailReady && (!$official->chait_enabled || !$official->chait_verified_at))
            <p class="attention" wire:show="options.mode === 'public'">
                Para confirmar o WhatsApp no cadastro público,
                <a href="{{ \App\Filament\Resources\Schools\SchoolResource::getUrl('integrations', ['record' => $official]) }}">ative e teste o Chait da escola oficial</a>.
            </p>
        @elseif($emailReady || $autoConfirm)
            <p class="notice text-sm" wire:show="options.mode === 'public'">Salve as configurações para ativar o link de cadastro.</p>
        @endif
        <div class="space-y-3" wire:show="options.welcome !== 'off'">
            <div class="grid gap-3 sm:grid-cols-2">
                <label>Créditos por escola<input type="number" min="1" max="10000" wire:model="options.quantity" x-bind:required="$wire.options.welcome !== 'off'"></label>
                <label>Validade em dias (opcional)<input type="number" min="1" max="3650" wire:model="options.validity" placeholder="Sem vencimento"></label>
            </div>
            <label><input type="checkbox" wire:model="options.policy.free" aria-describedby="welcome-recovery"> Permitir a devolução de créditos gratuitos no cancelamento</label>
            <small id="welcome-recovery">Por padrão, créditos gratuitos são de uso único. Marque para aplicar as regras de devolução aos próximos resgates.</small>
        </div>
        <details class="group space-y-3 border-t border-(--admin-border) pt-1">
            <summary><x-heroicon-o-chevron-down class="size-4 group-open:rotate-180"/>Pacotes pagos, cancelamentos e serviços compartilhados</summary>
            @if($packages->isNotEmpty())
                <fieldset class="space-y-2"><legend>Permitir que as escolas comprem estes pacotes para usar em todos os cursos</legend>
                    @foreach($packages as $package)
                        <label><input type="checkbox" value="{{ $package->id }}" wire:model="options.packages"> {{ $package->offer->headline }} · {{ $package->label }} · {{ $package->quantity }} créditos por R$ {{ number_format($package->price_cents/100,2,',','.') }}</label>
                    @endforeach
                </fieldset>
            @endif
            <label><input type="checkbox" wire:model="options.policy.enabled"> Devolver créditos ao cancelar uma matrícula</label>
            <label><input type="checkbox" wire:model="options.policy.block_certificate"> Impedir devolução após emissão do certificado</label>
            <div class="grid gap-3 sm:grid-cols-2">
                <label>Prazo de devolução em dias<input type="number" min="0" max="365" required wire:model="options.policy.days"></label>
                <label>Devoluções por crédito<input type="number" min="0" max="10" required wire:model="options.policy.limit"></label>
                <label>E-mails por escola por minuto<input type="number" min="1" max="5000" required wire:model="options.email_limit"></label>
                <label>Personalização por escola em MB<input type="number" min="1" max="10000" required wire:model="options.quota"></label>
            </div>
            <p>Os serviços globais usam as conexões verificadas da escola oficial.</p>
            <div class="flex flex-wrap gap-x-5">
                <a href="{{ \App\Filament\Resources\Schools\SchoolResource::getUrl('integrations',['record'=>$official]) }}">Configurar e testar remetente</a>
                <a href="{{ \App\Filament\Resources\Schools\SchoolResource::getUrl('storage',['record'=>$official]) }}">Configurar e testar armazenamento</a>
            </div>
        </details>
        <button class="primary">Salvar configurações</button>
    </form>
    @elseif($section === 'schools')
    <section id="school-credits" class="panel scroll-mt-24 space-y-4">
        <h2>{{ $school ? 'Saldo e restrições' : 'Gestão de créditos e suporte' }}</h2>
        @if($errors->hasAny(['reason','days','balance','school','restriction','offer']))
            <p role="alert" class="attention">{{ $errors->first() }}</p>
            @if($school && $errors->has('balance'))
                <button class="secondary" wire:click="choose({{ $school->id }})">Atualizar saldo</button>
            @endif
        @endif
        @if(!$school)
            <label>Buscar escola<input wire:model.live.debounce.350ms="search" type="search" placeholder="Digite o nome da escola"></label>
            <p class="text-sm text-(--admin-muted)">O acesso às integrações permite configurar e-mail, WhatsApp e webhooks de matrícula.</p>
            <div class="divide-y divide-(--admin-border)">
                @forelse($schools as $item)
                    <div wire:key="school-{{ $item->id }}" class="flex min-w-0 flex-wrap items-center gap-3 py-3">
                        <a class="min-w-0 basis-full justify-start! sm:flex-1" href="{{ $this::getUrl(['section' => 'schools', 'school' => $item->id]) }}">
                            {{ $item->name }} <x-heroicon-o-chevron-right class="size-4 shrink-0"/>
                        </a>
                        <x-filament::badge :color="$item->integrations_access ? 'success' : 'gray'">
                            {{ $item->integrations_access ? 'Liberadas' : 'Bloqueadas' }}
                        </x-filament::badge>
                        <button type="button" class="secondary" wire:loading.attr="disabled"
                            aria-label="{{ $item->integrations_access ? 'Revogar integrações de' : 'Liberar integrações para' }} {{ $item->name }}"
                            wire:click="setIntegrationAccess({{ $item->id }}, {{ $item->integrations_access ? 'false' : 'true' }})"
                            wire:confirm="{{ $item->integrations_access ? 'Revogar o acesso às integrações de' : 'Liberar as integrações para' }} {{ $item->name }}?">
                            {{ $item->integrations_access ? 'Revogar integrações' : 'Liberar integrações' }}
                        </button>
                        {{ ($this->deleteSchoolAction)(['id' => $item->id])->iconButton()->tooltip('Excluir '.$item->name) }}
                    </div>
                @empty
                    <p class="text-sm text-(--admin-muted)">{{ $search ? 'Nenhuma escola encontrada. Tente outro nome.' : 'Ainda não há escolas parceiras ativas.' }}</p>
                @endforelse
            </div>
            {{ $schools->links() }}
        @else
            @if(!$school->partner_since)
                <button class="primary" wire:click="enroll" wire:confirm="Habilitar a carteira global para esta escola sem histórico anterior?">Ativar créditos compartilhados</button>
            @else
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <strong class="badge">{{ $balance }} créditos</strong>
                    <small>{{ $failures }} falhas de envio · {{ number_format(($bytes['brand']??0)/1048576,2,',','.') }} MB de personalização · {{ number_format(($bytes['issued']??0)/1048576,2,',','.') }} MB emitidos</small>
                </div>
                @if(($bytes['brand']??0)>=$options['quota']*1048576*0.8)<p class="attention">Uso acima de 80% da cota.</p>@endif
                <form class="space-y-3" wire:submit="adjust" wire:confirm="Confirmar ajuste de créditos em {{ $school->name }}?">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label>Quantidade de créditos<input required type="number" min="{{ -min(10000, max(0, $balance)) }}" max="10000" wire:model="quantity" aria-describedby="quantity-hint"></label>
                        <label>Validade em dias (opcional)<input type="number" min="1" max="3650" wire:model="days" placeholder="Sem vencimento" x-bind:disabled="$wire.quantity < 0"></label>
                    </div>
                    <small id="quantity-hint">Digite 10 para adicionar ou -10 para remover dez créditos. A validade se aplica apenas às adições.</small>
                    <label>Motivo da operação (privado)<input wire:model="reason" required maxlength="255"></label>
                    <div class="flex flex-wrap items-center gap-3">
                        <button class="primary" x-bind:disabled="!Number($wire.quantity)">Ajustar créditos</button>
                        <p role="status" class="text-sm" x-show="Number($wire.quantity)">
                            <span x-show="Number($wire.quantity) < 0 && Number($wire.balance) + Number($wire.quantity) < 0">Saldo insuficiente para essa remoção.</span>
                            <span x-show="Number($wire.quantity) > 0 || Number($wire.balance) + Number($wire.quantity) >= 0">Saldo previsto de <strong x-text="Number($wire.balance) + Number($wire.quantity)"></strong> créditos</span>
                        </p>
                    </div>
                    @error('quantity')<p role="alert" class="attention">{{ $message }}</p>@enderror
                </form>
                <details class="group space-y-3 border-t border-(--admin-border)">
                    <summary><x-heroicon-o-chevron-down class="size-4 group-open:rotate-180"/>Estornos e restrições de cursos</summary>
                    <small>Preencha o motivo da operação acima antes de estornar um lote ou alterar uma restrição.</small>
                    @foreach($lots as $lot)
                        <div wire:key="lot-{{ $lot->id }}" class="flex flex-wrap items-center justify-between gap-x-3">
                            <span>Lote #{{ $lot->id }} · {{ $lot->quantity }} créditos</span>
                            <button wire:click="reverse({{ $lot->id }})" wire:confirm="Estornar este lote? Os créditos já consumidos poderão gerar dívida.">Estornar</button>
                        </div>
                    @endforeach
                    @if($offers->isNotEmpty())
                        <form class="grid items-end gap-3 md:grid-cols-3" wire:submit="restrict" wire:confirm="Aplicar aos cursos e combos desta escola vinculados à origem?">
                            <label>Curso de origem<select wire:model="offer" required><option value="">Escolher curso</option>@foreach($offers as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                            <label>Restrição<select wire:model="restriction"><option value="">Remover bloqueio</option><option value="partial">Bloqueio parcial</option><option value="commercial">Bloqueio comercial</option></select></label>
                            <button class="secondary">Alterar restrição</button>
                        </form>
                    @endif
                </details>
            @endif
            <div class="flex justify-end border-t border-(--admin-border) pt-4">
                {{ ($this->deleteSchoolAction)(['id' => $school->id])->outlined() }}
            </div>
        @endif
    </section>
    @elseif($section === 'courses')
        <section class="panel space-y-3">
            <h2>Cursos importados do catálogo</h2>
            @forelse($courses as $course)
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-(--admin-border) pt-3">
                    <span>{{ $course->title }}</span>
                    <x-filament::badge :color="$course->status === 'published' ? 'success' : 'gray'">
                        {{ match ($course->status) { 'published' => 'Publicado', 'archived' => 'Arquivado', default => 'Rascunho' } }}
                    </x-filament::badge>
                </div>
            @empty
                <p>Esta escola ainda não importou cursos do catálogo.</p>
            @endforelse
            {{ $courses->links() }}
        </section>
    @elseif($section === 'history')
        @include('filament.pages.credit-statement', ['entries' => $entries])
    @elseif($section === 'invites')
    <section id="school-invites" class="panel scroll-mt-24 space-y-3">
        <h2>{{ $school ? 'Convidar responsável' : 'Convites para novas escolas' }}</h2>
        @if(!$emailReady)
            <p>Para enviar convites, <a href="{{ \App\Filament\Resources\Schools\SchoolResource::getUrl('integrations', ['record' => $official]) }}">configure o e-mail da escola oficial</a>.</p>
        @elseif($school?->partner_since || (!$school && $options['mode']!=='admin'))
            <form wire:submit="sendInvite" class="space-y-3">
                @if(!$school)
                    <label>Nome da nova escola<input wire:model="invite.school_name" required maxlength="255"></label>
                @else
                    <p>Vincular responsável a <strong>{{ $school->name }}</strong></p>
                @endif
                <div class="grid gap-3 sm:grid-cols-2">
                    <label>Nome do responsável<input wire:model="invite.name" required maxlength="255"></label>
                    <label>E-mail do responsável<input type="email" wire:model="invite.email" required maxlength="255"></label>
                </div>
                <small>O link vale por 30 minutos e pode ser usado uma única vez.</small>
                <button class="primary">Enviar convite</button>
            </form>
        @else
            <p>Para convidar um responsável, escolha uma <a href="{{ $this::getUrl(['section' => 'schools']) }}">escola parceira</a> com créditos compartilhados ativos.</p>
        @endif
        @foreach($invites as $invite)
            <div class="flex flex-wrap items-center gap-x-4 border-t border-(--admin-border)" wire:key="invite-{{ $invite->id }}">
                <span class="me-auto">{{ $invite->school_name }} · {{ $invite->email }}</span>
                @if($emailReady)<button wire:click="resend('{{ $invite->id }}')">Reenviar</button>@endif
                <button wire:click="revoke('{{ $invite->id }}')" wire:confirm="Revogar o acesso por este link?">Revogar</button>
            </div>
        @endforeach
    </section>
    @endif
</div>
</x-filament-panels::page>
