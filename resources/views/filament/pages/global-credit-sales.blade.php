<x-filament-panels::page>
    <div class="partner workspace">
        <section class="panel flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2>Página de vendas</h2>
                <small>{{ $count }} {{ $count === 1 ? 'curso disponível' : 'cursos disponíveis' }} · {{ $school->name }}</small>
                <a href="{{ route('global-credits.show') }}" target="_blank" rel="noopener">{{ route('global-credits.show') }} <x-heroicon-m-arrow-top-right-on-square class="size-4" /></a>
            </div>
            @if($drafts)
                <a class="secondary" href="{{ route('global-credits.show', ['previa' => 1]) }}#planos" target="_blank" rel="noopener">Prévia com rascunhos</a>
            @endif
            <button class="primary" x-data="{ copied: false }" x-on:click="try { await navigator.clipboard.writeText(@js(route('global-credits.show'))); copied = true } catch { window.prompt('Copie o endereço da página', @js(route('global-credits.show'))) }">
                <x-heroicon-o-clipboard-document class="size-5" /><span x-text="copied ? 'Link copiado' : 'Copiar link de venda'">Copiar link de venda</span>
            </button>
        </section>

        <div class="grid items-start gap-5 xl:grid-cols-[3fr_2fr]">
            <form id="pacote" wire:key="plan-{{ $packageId ?? $draft ?? 'new' }}" class="panel scroll-mt-24 space-y-4" wire:submit="save">
                <h2>{{ $packageId ? 'Editar pacote' : ($draft ? 'Editar rascunho' : 'Criar pacote') }}</h2>
                @if($packageId)
                    <small>As alterações aparecem na página de vendas assim que você salvar. Pacotes pausados continuam pausados.</small>
                @else
                    <small>Prepare o pacote agora e vincule o checkout quando a oferta estiver pronta na Kavoo.</small>
                @endif
                <div class="grid gap-3 sm:grid-cols-2">
                    <label>Nome do pacote<input wire:model="plan.label" required maxlength="255" placeholder="Ex. Turma inicial"></label>
                    <label>Selo na página
                        <select wire:model="plan.sales_badge">
                            <option value="">Sem selo</option>
                            @foreach(\App\Services\GlobalCreditPlans::BADGES as $badge)
                                <option value="{{ $badge }}">{{ $badge }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="sm:col-span-2">Descrição do pacote · opcional
                        <textarea wire:model="plan.description" rows="3" maxlength="1000" placeholder="Descreva o pacote para a página de vendas"></textarea>
                    </label>
                    <label>Créditos<input type="number" wire:model="plan.quantity" min="1" max="10000" required></label>
                    <label>Créditos de bônus<input type="number" wire:model="plan.bonus_credits" min="0" max="9999" placeholder="0"></label>
                    <label>Preço de venda (R$)<input wire:model="plan.price" inputmode="decimal" placeholder="0,00" required></label>
                    <label>Preço original (R$) · opcional<input wire:model="plan.original_price" inputmode="decimal" placeholder="Sem desconto"></label>
                </div>
                <small>Use um preço original real, maior que o de venda. A página mostra o desconto e a economia automaticamente. O valor cobrado continua definido na Kavoo.</small>
                <label>Validade em dias<input type="number" wire:model="plan.validity_days" min="1" max="3650" placeholder="Sem vencimento"></label>
                <div>
                    <strong aria-live="polite">Total a entregar · <span x-text="(Number($wire.plan.quantity || 0) + Number($wire.plan.bonus_credits || 0)).toLocaleString('pt-BR')"></span> créditos</strong>
                    <small>O bônus tem a mesma validade e as mesmas regras de uso dos créditos comprados. O limite é de 10.000 créditos no total.</small>
                </div>
                <div class="space-y-3 border-t border-(--admin-border) pt-4">
                    <h3 class="font-semibold">Pagamento pela Kavoo</h3>
                    <label>Link de checkout<input type="url" wire:model="plan.checkout_url" placeholder="https://" maxlength="2048" x-bind:required="$wire.plan.publish"></label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label>ID do produto<input wire:model="plan.external_product_id" maxlength="255" x-bind:required="$wire.plan.publish"></label>
                        <label>ID da oferta<input wire:model="plan.external_offer_id" maxlength="255" x-bind:required="$wire.plan.publish"></label>
                    </div>
                    <small>Use os IDs exatos que a Kavoo envia no pagamento. Confira se o total em reais é o mesmo do checkout.</small>
                    @if($packageId)
                        <small>Se já houver pedidos, use uma nova oferta para mudar o preço de venda, os créditos, o bônus ou a validade. Ao trocar um dos IDs, o sistema cria um pacote com o novo vínculo e pausa o anterior.</small>
                    @else
                        <label><input type="checkbox" wire:model="plan.publish"> Publicar na página de vendas</label>
                        <small>O botão de compra fica disponível quando as verificações obrigatórias estiverem concluídas.</small>
                    @endif
                </div>
                @if($errors->has('plan.*'))<div class="attention" role="alert">{{ $errors->first('plan.*') }}</div>@endif
                <div class="flex flex-wrap gap-3">
                    @if($packageId)
                        <button class="primary" wire:loading.attr="disabled">Salvar alterações</button>
                    @else
                        <button class="primary" wire:loading.attr="disabled" x-text="$wire.plan.publish ? 'Publicar pacote' : 'Salvar rascunho'">Salvar rascunho</button>
                    @endif
                    @if($draft || $packageId)<button type="button" class="secondary" wire:click="clearForm">Cancelar edição</button>@endif
                </div>
            </form>
            <section class="panel space-y-4">
                <h2>Verificações para vender</h2>
                <ul class="space-y-3">
                    @foreach($checks as $label => $ok)
                        <li class="flex items-center justify-between gap-3 text-sm">
                            {{ $label }} <span @class(['badge', 'success' => $ok])>{{ $ok ? 'Pronto' : 'Pendente' }}</span>
                        </li>
                    @endforeach
                </ul>
                <div class="space-y-2 border-t border-(--admin-border) pt-4">
                    <h3 class="font-semibold">Acesso à compra</h3>
                    @if(config('eduflow.licensing.pilot_emails') !== null)
                        <p class="attention text-sm">Somente os e-mails autorizados no piloto podem comprar. É preciso entrar antes do pagamento.</p>
                    @elseif($publicRegistration)
                        <p class="text-sm">Nos pacotes à venda, visitantes podem pagar direto na Kavoo. O link enviado por e-mail permite criar a primeira escola ou confirmar uma escola existente.</p>
                    @else
                        <p class="text-sm">O cadastro está restrito. Para permitir a compra sem login, selecione “Cadastro gratuito (conta + escola)” em <a href="{{ \App\Filament\Pages\PartnerSettings::getUrl() }}">Cadastro e boas-vindas</a>.</p>
                    @endif
                </div>
                <div class="border-t border-(--admin-border) pt-4">
                    <h3 class="font-semibold">Entrega ao responsável</h3>
                    <small class="mt-2">O e-mail envia o link de ativação. O WhatsApp avisa sobre a aprovação quando há telefone válido.</small>
                    <p class="mt-3 text-sm">WhatsApp via Chait <span @class(['badge', 'success' => $chaitReady])>{{ $chaitReady ? 'Testado' : 'Opcional' }}</span></p>
                    <small>Use <code>whatsapp</code> como destino e <code>mensagem</code> como texto no evento <code>school.credits_approved</code>. O total em <code>credits</code> já inclui o bônus de <code>bonus_credits</code>.</small>
                    <a href="{{ $integrations }}">Configurar e testar e-mail e Chait</a>
                    @if($school->chait_enabled)
                        <small>Coloque o webhook no modo Teste do Chait. A amostra usa um número fictício.</small>
                        <button class="secondary mt-2" wire:click="testChait" wire:loading.attr="disabled">Testar aviso de créditos</button>
                    @endif
                </div>
                <details>
                    <summary><x-heroicon-o-chevron-down class="size-4"/>Como conectar a Kavoo</summary>
                    <p class="mt-2 text-sm">Em Autenticação de créditos, configure o segredo do servidor de pagamentos. Use um webhook da escola oficial com a estratégia de produto e oferta. A confirmação deve ser assinada em X-EduFlow-Signature e trazer o valor por item em centavos (amount_cents), em BRL.</p>
                    <p class="mt-2 text-sm">Teste o envio antes de ativar. Se a Kavoo não fornecer a assinatura e os campos necessários, use um intermediário que valide a origem e assine o evento. A homologação é controlada por EDUFLOW_LICENSING_PAID_PROVIDER_VERIFIED.</p>
                    <a href="{{ $webhooks }}">Abrir webhooks e autenticação</a>
                </details>
                <a href="{{ \App\Filament\Pages\Licensees::getUrl() }}">Ver pedidos pendentes e reenviar convites</a>
            </section>
        </div>
        <section class="panel space-y-4">
            <h2>Meus pacotes</h2>
            @foreach($drafts as $id => $item)
                <div wire:key="draft-{{ $id }}" class="flex flex-wrap items-center justify-between gap-3 border-t border-(--admin-border) pt-3">
                    <div><strong>{{ $item['label'] }}</strong> <span class="badge">Rascunho</span>
                        <small>{{ $item['quantity'] }} créditos @if(!empty($item['bonus_credits']))+ {{ $item['bonus_credits'] }} de bônus ({{ $item['quantity'] + $item['bonus_credits'] }} no total) @endif · @if(!empty($item['original_price_cents']))De <s>R$ {{ number_format($item['original_price_cents']/100, 2, ',', '.') }}</s> por @endif R$ {{ number_format($item['price_cents']/100, 2, ',', '.') }}</small>
                    </div>
                    <button class="secondary" wire:click="editDraft('{{ $id }}')" x-on:click="document.getElementById('pacote').scrollIntoView()">Editar e vincular</button>
                </div>
            @endforeach
            @foreach($packages as $package)
                @php($mapping = $mappings->get($package->id))
                <div wire:key="package-{{ $package->id }}" class="flex flex-wrap items-center justify-between gap-3 border-t border-(--admin-border) pt-3">
                    <div><strong>{{ $package->label }}</strong>
                        <span @class(['badge', 'success' => $package->enabled && !in_array(false, $checks, true) && $mapping])>{{ !$package->enabled ? 'Pausado' : (in_array(false, $checks, true) || !$mapping ? 'Publicado · compra indisponível' : 'À venda') }}</span>
                        @if($package->sales_badge)<span class="badge">{{ $package->sales_badge }}</span>@endif
                        <small>{{ $package->quantity }} créditos @if($package->bonus_credits)+ {{ $package->bonus_credits }} de bônus ({{ $package->quantity + $package->bonus_credits }} no total) @endif · @if($package->original_price_cents)De <s>R$ {{ number_format($package->original_price_cents/100, 2, ',', '.') }}</s> por @endif R$ {{ number_format($package->price_cents/100,2,',','.') }} · {{ $package->validity_days ? $package->validity_days.' dias' : 'Sem vencimento' }}</small>
                        <small>Produto {{ $mapping?->external_product_id }} · Oferta {{ $mapping?->external_offer_id }}</small>
                        <a href="{{ $package->checkout_url }}" target="_blank" rel="noopener noreferrer">Conferir checkout</a>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button class="secondary" wire:click="editPackage({{ $package->id }})" x-on:click="document.getElementById('pacote').scrollIntoView()">Editar pacote</button>
                        @if($packageId !== $package->id)
                            <button class="secondary" wire:click="editOriginalPrice({{ $package->id }})">{{ $package->original_price_cents ? 'Editar preço original' : 'Adicionar preço original' }}</button>
                        @endif
                        <button class="secondary" wire:click="setEnabled({{ $package->id }}, {{ $package->enabled ? 'false' : 'true' }})">{{ $package->enabled ? 'Pausar' : 'Reativar' }}</button>
                    </div>
                    @if($originalPricePackageId === $package->id)
                        <form class="w-full space-y-3" wire:submit="saveOriginalPrice">
                            <label>Preço original (R$) · {{ $package->label }}<input wire:model="originalPrice" inputmode="decimal" placeholder="Sem desconto"></label>
                            <small>Informe um valor acima de R$ {{ number_format($package->price_cents / 100, 2, ',', '.') }} ou deixe em branco para remover o desconto da página. O checkout permanece igual.</small>
                            @error('originalPrice')<div class="attention" role="alert">{{ $message }}</div>@enderror
                            <div class="flex flex-wrap gap-2">
                                <button class="primary" wire:loading.attr="disabled">Salvar preço original</button>
                                <button type="button" class="secondary" wire:click="editOriginalPrice(null)">Cancelar</button>
                            </div>
                        </form>
                    @endif
                </div>
            @endforeach
            @if(!$drafts && $packages->isEmpty())<small>Crie seu primeiro pacote no formulário acima. Somente os pacotes publicados aparecem na página.</small>@endif
            <small>Pacotes de licenciamento já selecionados em <a href="{{ \App\Filament\Pages\PartnerSettings::getUrl() }}">Cadastro e boas-vindas</a> também aparecem na página.</small>
        </section>
    </div>
</x-filament-panels::page>
