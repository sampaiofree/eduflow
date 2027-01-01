<x-filament-panels::page>
<div class="partner workspace">
    @include('filament.partner-steps', ['step' => 3])
    @include('filament.partner-support')
    @if(!$course)
        <h2>Configurar meus cursos</h2>
        <p class="text-(--admin-muted)">Escolha um curso para editar preços ou trocar a matrícula manual por link de checkout ou Pix.</p>
        @foreach($courses as $item)
            @php($plans = $item->plans->whereIn('checkout_mode', \App\Services\PartnerSales::CHECKOUT_MODES))
            @php($configured = $plans->filter(fn ($plan) => \App\Services\PartnerSales::isConfigured($plan->checkout_mode, $plan->checkout_url, $plan->pix_code))->count())
            <div class="panel flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-base font-semibold">{{ $item->title }}</h3>
                    <span class="badge">{{ match($item->status) { 'published' => 'Publicado', 'archived' => 'Arquivado', default => 'Rascunho' } }}</span>
                    <p class="text-(--admin-muted)">{{ $plans->isNotEmpty() ? 'Planos configurados · '.$configured.' de '.$plans->count() : 'Sem planos' }}</p>
                </div>
                @if($item->plans->isEmpty())
                    <a class="secondary max-sm:w-full" href="{{ \App\Filament\Resources\Courses\CourseResource::plansUrl($item) }}">Criar primeiro plano <x-heroicon-m-arrow-right class="size-4" /></a>
                @else
                    <a @class(['max-sm:w-full', 'primary' => $loop->first && $item->status === 'draft', 'secondary' => !$loop->first || $item->status !== 'draft']) href="{{ $this::getUrl(['course'=>$item->id]) }}">{{ $item->status === 'published' ? 'Editar vendas' : 'Continuar configuração' }} <x-heroicon-m-arrow-right class="size-4" /></a>
                @endif
            </div>
        @endforeach
        {{ $courses->links() }}
    @else
        @php($plans = $course->plans->whereIn('checkout_mode', \App\Services\PartnerSales::CHECKOUT_MODES))
        <section class="panel space-y-5">
            <header class="space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <h2>{{ $course->title }}</h2>
                    <span @class(['badge', 'success' => $course->status === 'published'])>{{ $course->status === 'published' ? 'Publicado' : 'Rascunho' }}</span>
                </div>
                @if($course->plans->isEmpty())
                    <p class="text-(--admin-muted)">Este curso ainda não tem planos. Para vender, crie um plano e vincule as aulas ou apostilas pagas. Se o curso tiver uma amostra gratuita, você pode publicá-la sem um plano.</p>
                @else
                    <p class="text-(--admin-muted)">Confira o preço e escolha como o aluno vai se matricular em cada plano.</p>
                    @if($course->status === 'published')
                        <p class="attention">Ao salvar, as alterações dos planos ativos aparecem na página do curso. Para tirar um plano de venda, escolha Link externo e deixe o link em branco.</p>
                    @endif
                    <details class="group">
                        <summary><x-heroicon-o-question-mark-circle class="size-5" />Como funciona cada opção?<x-heroicon-m-chevron-down class="size-4 group-open:rotate-180" /></summary>
                        <div class="notice space-y-2">
                            <p><strong>Link do checkout</strong> · Copie o endereço da página de pagamento da sua plataforma. Use “Testar” para abrir a página e conferir o valor.</p>
                            <p><strong>Pix Copia e Cola</strong> · O aluno paga pelo banco e envia o comprovante pelo WhatsApp. Você confere o recebimento na conta da escola e faz a matrícula pelo painel.</p>
                            @if($course->course_licenses_count)
                                <p><strong>Matrícula manual</strong> · Combine o pagamento diretamente com o aluno e faça a matrícula pelo painel. Você não precisa de link nem de código Pix.</p>
                            @endif
                        </div>
                    </details>
                @endif
            </header>

            @foreach($plans as $plan)
                @php($selectedMode = $rows[$plan->id]['checkout_mode'] ?? null)
                <section wire:key="sales-plan-{{ $plan->id }}" class="overflow-hidden rounded-xl border border-(--admin-border)">
                    <div class="grid items-start gap-4 p-4 sm:grid-cols-[9.5rem_minmax(0,1fr)] sm:p-5">
                        <div class="flex flex-wrap items-baseline justify-between gap-2 sm:col-span-2">
                            <h3 id="plan-name-{{ $plan->id }}" class="text-base font-semibold">{{ $plan->name }}</h3>
                            @php($hours = $rows[$plan->id]['certificate_hours'] ?? null)
                            <span class="inline-flex items-center gap-1.5 text-sm text-(--admin-muted)">
                                <x-heroicon-o-academic-cap class="size-5" aria-hidden="true"/>
                                {{ filled($hours) ? 'Certificado de '.$hours.' h' : 'Sem certificado' }}
                            </span>
                        </div>
                        <fieldset class="min-w-0 sm:col-span-2">
                            <legend class="sr-only">Forma de matrícula de {{ $plan->name }}</legend>
                            <div class="flex flex-wrap gap-2">
                                @foreach(['manual' => 'Matrícula manual', 'external' => 'Link externo', 'pix' => 'Pix Copia e Cola'] as $mode => $label)
                                    @continue($mode === 'manual' && !$course->course_licenses_count)
                                    <label class="flex! min-h-11 max-sm:w-full cursor-pointer items-center gap-2 rounded-lg border border-(--admin-border) px-3 has-checked:border-(--admin-primary) has-checked:bg-(--admin-primary-soft)">
                                        <input type="radio" name="payment-mode-{{ $plan->id }}" wire:model.live="rows.{{ $plan->id }}.checkout_mode" value="{{ $mode }}" class="size-4 accent-blue-700">
                                        {{ $label }}
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                        <div class="min-w-0 space-y-1.5">
                            <label for="plan-price-{{ $plan->id }}">Preço no site (R$)<span class="sr-only"> de {{ $plan->name }}</span></label>
                            <input id="plan-price-{{ $plan->id }}" type="text" inputmode="decimal" placeholder="49,90"
                                wire:model="rows.{{ $plan->id }}.price" required autocomplete="off"
                                @error("rows.$plan->id.price") aria-invalid="true" aria-describedby="price-error-{{ $plan->id }}" @enderror>
                            @error("rows.$plan->id.price")<small role="alert" id="price-error-{{ $plan->id }}" class="text-red-700 dark:text-red-300">{{ $message }}</small>@enderror
                        </div>
                        @if($selectedMode === 'manual')
                            <div wire:key="manual-{{ $plan->id }}" class="notice space-y-2">
                                @if($school->supportWhatsapp())
                                    <p>O aluno pode falar com a escola pelo WhatsApp <strong>+{{ $school->supportWhatsapp() }}</strong> para combinar o pagamento.</p>
                                @else
                                    <p>Cadastre o WhatsApp de suporte para que o aluno possa falar com a escola pela página do curso.</p>
                                    <button type="button" wire:click="mountAction('supportWhatsapp')" class="secondary">Cadastrar WhatsApp</button>
                                @endif
                                <p>Após confirmar o pagamento, use <strong>Matricular aluno</strong> no painel.</p>
                                @if($plan->checkout_url || $plan->pix_code)
                                    <p>Ao salvar, o {{ $plan->checkout_url ? 'link de checkout' : 'código Pix' }} deste plano será removido.</p>
                                @endif
                            </div>
                        @elseif($selectedMode === 'pix')
                            <div wire:key="pix-{{ $plan->id }}" class="min-w-0 space-y-3">
                                <div class="space-y-1.5">
                                    <label for="pix-code-{{ $plan->id }}">Código Pix Copia e Cola<span class="sr-only"> de {{ $plan->name }}</span></label>
                                    <p id="pix-help-{{ $plan->id }}" class="text-sm text-(--admin-muted)">
                                        Gere um Pix estático reutilizável no banco e cole o código completo. Se mudar o preço, gere um novo Pix com o mesmo valor do plano ou use um código sem valor definido.
                                        Nesse caso, o aluno digita o valor no banco.
                                    </p>
                                    <textarea id="pix-code-{{ $plan->id }}" wire:model="rows.{{ $plan->id }}.pix_code" rows="3" placeholder="000201…"
                                        autocomplete="off" autocapitalize="off" spellcheck="false"
                                        class="block w-full rounded-lg border border-(--admin-input-border) bg-(--admin-surface) px-3 py-2 font-mono text-sm wrap-anywhere"
                                        aria-describedby="pix-help-{{ $plan->id }}{{ $errors->has('rows.'.$plan->id.'.pix_code') ? ' pix-error-'.$plan->id : '' }}"
                                        @error("rows.$plan->id.pix_code") aria-invalid="true" @enderror></textarea>
                                    @error("rows.$plan->id.pix_code")<small role="alert" id="pix-error-{{ $plan->id }}" class="text-red-700 dark:text-red-300">{{ $message }}</small>@enderror
                                    <small>Quem comprar verá o código. Prefira uma chave aleatória no banco para evitar expor seu CPF.</small>
                                </div>
                                @if(filled($school->supportWhatsapp()))
                                    <p class="notice">O aluno envia o comprovante ao WhatsApp da escola <strong>+{{ $school->supportWhatsapp() }}</strong>. Confira o valor recebido no banco antes de usar “Matricular aluno” no painel.</p>
                                @else
                                    <div class="attention">
                                        <strong>Cadastre o WhatsApp de atendimento para receber comprovantes.</strong>
                                        <p>Confirme o número com o código enviado pelo WhatsApp. O código Pix continuará preenchido.</p>
                                        <button type="button" wire:click="mountAction('supportWhatsapp')" class="secondary">Cadastrar WhatsApp</button>
                                    </div>
                                @endif
                            </div>
                        @else
                            <div wire:key="external-{{ $plan->id }}" class="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-center"
                                x-data="{
                                    link: $wire.entangle('rows.{{ $plan->id }}.url'),
                                    get destination() {
                                        try {
                                            const url = new URL(this.link)
                                            return /^https:\/\//i.test(this.link) && !url.username && !url.password && !/[\s\\]/.test(this.link) ? url.href : null
                                        } catch { return null }
                                    }
                                }">
                                <label class="col-span-2 mb-1.5" for="payment-url-{{ $plan->id }}">Link do checkout<span class="sr-only"> de {{ $plan->name }}</span></label>
                                <input id="payment-url-{{ $plan->id }}" type="url" placeholder="https://" x-model.trim="link" autocomplete="off" spellcheck="false" maxlength="2048"
                                    @error("rows.$plan->id.url") aria-invalid="true" aria-describedby="url-error-{{ $plan->id }}" @enderror>
                                <a class="secondary ml-2" x-cloak x-show="destination" :href="destination" target="_blank" rel="noopener noreferrer"
                                    x-tooltip="{ content: 'Abrir o checkout em outra aba para conferir o valor', theme: $store.theme }">
                                    Testar<span class="sr-only"> checkout de {{ $plan->name }} em outra aba</span> <x-heroicon-m-arrow-top-right-on-square class="size-4" />
                                </a>
                                @error("rows.$plan->id.url")<small role="alert" id="url-error-{{ $plan->id }}" class="col-span-2 mt-1 text-red-700 dark:text-red-300">{{ $message }}</small>@enderror
                                <small class="col-span-2 mt-1.5 text-(--admin-muted)">O preço do site não altera o valor cobrado no checkout. Confira se os dois valores são iguais.</small>
                            </div>
                        @endif
                        @if($canManageIntegrations)
                            <details class="group sm:col-span-2" @if($errors->has("rows.$plan->id.certificate_hours")) open @endif>
                                <summary>Alterar certificado <x-heroicon-m-chevron-down class="size-4 group-open:rotate-180" aria-hidden="true"/></summary>
                                <label class="grid max-w-md gap-1.5">Horas do certificado
                                    <input type="number" min="1" max="100000" step="1" placeholder="Sem certificado" wire:model.blur="rows.{{ $plan->id }}.certificate_hours">
                                    <small>Deixe em branco para não oferecer certificado. A mudança vale para novas matrículas.</small>
                                    @error("rows.$plan->id.certificate_hours")<small role="alert">{{ $message }}</small>@enderror
                                </label>
                            </details>
                        @endif
                    </div>
                    @if($canManageIntegrations && $selectedMode === 'external' && $plan->checkout_mode === 'external')
                        <div class="flex flex-wrap items-center justify-between gap-x-4 border-t border-(--admin-border) bg-(--admin-row-hover) px-4 py-2 sm:px-5">
                            <p class="max-w-2xl text-(--admin-muted)">{{ $automatic[$plan->id] && $plan->status==='active' && $course->status==='published'?'Matrícula automática configurada.':($connections->isEmpty()?'Matrícula automática não configurada. Após receber o pagamento, matricule o aluno manualmente.':($plan->paymentOfferMappings->isEmpty()?'Falta vincular uma oferta.':'Publicação ou ativação pendente.')) }}</p>
                            <a class="shrink-0" href="{{ \App\Filament\Pages\PartnerPayments::getUrl(['plan'=>$plan->id]) }}">{{ $connections->isEmpty()?'Conectar plataforma':($plan->paymentOfferMappings->isEmpty()?'Vincular oferta':'Gerenciar integração') }} <x-heroicon-m-arrow-right class="size-4" /></a>
                        </div>
                    @endif
                </section>
            @endforeach
            @if(!$canManageIntegrations && $plans->isNotEmpty())
                <p class="text-sm text-(--admin-muted)">Para incluir ou retirar o certificado ou mudar a carga horária, abra <strong>Editar planos</strong> e escolha o plano.</p>
            @endif
            <a @class(['max-sm:w-full', 'primary' => $course->plans->isEmpty(), 'secondary' => $course->plans->isNotEmpty()]) x-tooltip="{ content: 'Ajustar preços, certificados e conteúdos de cada plano', theme: $store.theme }" href="{{ \App\Filament\Resources\Courses\CourseResource::plansUrl($course) }}"><x-heroicon-o-pencil-square class="size-5" />{{ $course->plans->isEmpty()?'Criar primeiro plano':'Editar planos' }}</a>
            @if($versions->isNotEmpty())
                <details class="group"><summary>Versões anteriores <x-heroicon-m-chevron-down class="size-4 group-open:rotate-180" /></summary>
                @foreach($versions as $version)
                    <p class="flex flex-wrap items-center justify-between gap-2 py-2">{{ $version->title }} · {{ $version->created_at }} <button class="secondary" wire:click="restore({{ $version->id }})" wire:confirm="Substituir esta versão para os alunos?">Restaurar</button></p>
                @endforeach
                </details>
            @endif
            @if($errors->any())
                <p role="alert" class="attention">{{ $errors->first() }}</p>
            @endif
            @if($errors->has('duplicates') || $duplicates)<label class="flex items-center gap-2"><input type="checkbox" wire:model="duplicates"> Conferi os links repetidos.</label>@endif
            @if($reviewed)
                <h2>Confira antes de publicar</h2>
                @foreach($course->plans as $plan)
                    @if($plan->checkout_mode === 'manual')
                        <p>{{ $plan->name }} · {{ $plan->formattedPrice() }} · Matrícula manual pela escola</p>
                    @elseif($plan->checkout_url || $plan->pix_code || $plan->status === 'active')
                        <p>{{ $plan->name }} · {{ $plan->formattedPrice() }} · {{ $plan->checkout_mode === 'pix' ? 'Pix com matrícula manual' : 'Link de checkout' }} · {{ $plan->checkout_mode === 'pix' ? 'Comprovante pelo WhatsApp' : (app(\App\Services\PartnerPlatform::class)->usesSupport($school) ? 'Acesso pelo WhatsApp de suporte' : $plan->delivery_info) }}</p>
                    @else
                        <p class="text-(--admin-muted)">{{ $plan->name }} · Fora da venda</p>
                    @endif
                @endforeach
                @if($canManageIntegrations && $course->plans->where('checkout_mode', 'external')->whereNotNull('checkout_url')->isNotEmpty())
                    <p>{{ $delivery ? 'Envio de acesso configurado.' : 'O suporte da escola entrega o acesso pelo WhatsApp.' }}</p>
                @endif
            @endif
            @if($course->course_licenses_count)
                <div @class(['space-y-1 text-sm', 'attention' => $balance < $course->course_licenses_count, 'notice' => $balance >= $course->course_licenses_count])>
                    <p class="flex flex-wrap items-center gap-x-2">
                        <strong>{{ $course->course_licenses_count }} {{ $course->course_licenses_count === 1 ? 'crédito' : 'créditos' }} por matrícula</strong>
                        <span>Saldo da escola · {{ $balance }}</span>
                    </p>
                    <p>{{ $balance < $course->course_licenses_count ? 'Para receber novas matrículas, obtenha créditos no painel antes de divulgar.' : 'Publicar é grátis. O crédito só é usado quando você matricula o aluno.' }}</p>
                </div>
            @endif
            <div class="flex flex-col gap-3 border-t border-(--admin-border) pt-5 sm:flex-row sm:flex-wrap sm:justify-end">
                @if($hasSample)
                    <details class="group sm:mr-auto">
                        <summary>Quer publicar só a amostra? <x-heroicon-m-chevron-down class="size-4 group-open:rotate-180" /></summary>
                        <p>Escolha Link externo em cada plano, deixe os links em branco e revise a publicação.</p>
                        <button wire:click="save" wire:loading.attr="disabled">Revisar antes de publicar</button>
                    </details>
                @endif
                @if($direct && $plans->count() > 1)
                    <button class="secondary" wire:click="save" wire:loading.attr="disabled">Revisar planos</button>
                @endif
                <button class="secondary" wire:click="save(true)" wire:loading.attr="disabled">{{ $course->status === 'draft' ? 'Salvar rascunho' : 'Salvar e sair' }}</button>
                @if($reviewed || $direct)
                    <button class="primary" wire:click="publish" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="publish">{{ $direct ? 'Salvar e publicar' : ($course->status === 'published' ? 'Ativar planos configurados' : 'Publicar curso') }}</span>
                        <span wire:loading wire:target="publish" role="status">Publicando…</span>
                    </button>
                @else
                    <button class="{{ $course->plans->isEmpty() ? 'secondary' : 'primary' }}" wire:click="save" wire:loading.attr="disabled">{{ $plans->isEmpty() ? 'Revisar publicação' : 'Salvar e continuar' }} <x-heroicon-m-arrow-right class="size-4" /></button>
                @endif
            </div>
        </section>
    @endif
</div>
</x-filament-panels::page>
