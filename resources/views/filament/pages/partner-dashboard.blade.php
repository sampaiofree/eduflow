<x-filament-panels::page>
<div class="partner workspace">
    @if($errors->any() && !$errors->has('document'))
        <p class="attention" role="alert">{{ $errors->first() }}</p>
    @endif
    @include('filament.partner-next-step')
    @if($failed->isNotEmpty())
        <details id="avisos" class="attention scroll-mt-24" open>
            <summary class="w-full justify-between!">E-mails de acesso não enviados ({{ $failed->count() }}) <x-heroicon-m-chevron-down class="size-4" /></summary>
            @foreach($failed as $item)
                <div wire:key="failed-access-{{ $item->id }}" class="flex flex-wrap items-center justify-between gap-2 py-1">
                    {{ $item->lead->name }}
                    <button type="button" class="secondary" wire:click="resend({{ $item->id }})" wire:loading.attr="disabled">
                        Reenviar acesso<span class="sr-only"> para {{ $item->lead->name }}</span>
                    </button>
                </div>
            @endforeach
        </details>
    @endif

    <section class="panel" aria-labelledby="links-title">
        <div class="flex flex-wrap items-center justify-between gap-x-3">
            <h2 id="links-title">Links para compartilhar</h2>
            @can('update', $school)
                <a class="text-sm" href="{{ \App\Filament\Resources\Schools\SchoolResource::getUrl('edit', ['record' => $school]) }}#pagina-da-escola">
                    <x-heroicon-o-pencil-square class="size-5" aria-hidden="true" />Personalizar página da escola
                </a>
            @endcan
        </div>
        <div class="mt-4 grid gap-5 md:grid-cols-2 md:gap-8">
            <div class="flex min-w-0 flex-col gap-3">
                <div class="flex items-start gap-3">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-blue-50 text-blue-700 dark:bg-blue-400/10 dark:text-blue-300">
                        <x-heroicon-o-building-storefront class="size-6" aria-hidden="true" />
                    </span>
                    <div>
                        <h3 class="text-base font-bold">Página da escola</h3>
                        <p class="text-(--admin-muted)">Para quem quer conhecer seus cursos.</p>
                    </div>
                </div>
                @if($missingSupport)
                    <p class="rounded-lg bg-(--admin-background) px-3 py-2 text-(--admin-muted)">O link fica disponível depois de confirmar o WhatsApp de suporte.</p>
                @else
                    @if(!$listed)
                        <p class="text-(--admin-muted)">A página está vazia. Publique um curso antes de divulgar.</p>
                    @endif
                    <div class="mt-auto">
                        @include('filament.partner-share-link', [
                            'linkUrl' => route('public.school', $school->slug), 'linkName' => 'Página da escola',
                            'showAddress' => true, 'openLabel' => 'Abrir página', 'highlight' => $listed > 0,
                        ])
                    </div>
                @endif
            </div>
            <div class="flex min-w-0 flex-col gap-3 border-(--admin-border) max-md:border-t max-md:pt-5 md:border-l md:pl-6">
                <div class="flex items-start gap-3">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-teal-50 text-teal-700 dark:bg-teal-400/10 dark:text-teal-300">
                        <x-heroicon-o-academic-cap class="size-6" aria-hidden="true" />
                    </span>
                    <div>
                        <h3 class="text-base font-bold">Login do aluno</h3>
                        <p class="text-(--admin-muted)">Para quem já tem matrícula e quer estudar.</p>
                    </div>
                </div>
                <div class="mt-auto">
                    @include('filament.partner-share-link', [
                        'linkUrl' => route('student.login', $school->slug), 'linkName' => 'Login do aluno',
                        'showAddress' => true, 'openLabel' => 'Abrir login', 'highlight' => true,
                    ])
                </div>
            </div>
        </div>
    </section>

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <aside class="contents min-w-0 gap-4 xl:grid xl:col-start-2 xl:row-start-1" aria-label="Resumo da escola">
            @if($welcome)
                <div id="boas-vindas" class="scroll-mt-24">
                    @if($welcome['pending'])
                        <section class="panel space-y-2">
                            <h2 class="flex items-center gap-2"><x-heroicon-o-gift class="size-6 shrink-0 text-blue-600 dark:text-blue-300" />{{ $welcome['quantity'] }} {{ $welcome['quantity'] == 1 ? 'crédito' : 'créditos' }} de boas-vindas</h2>
                            <p class="text-(--admin-muted)">Antes do resgate, confirme {{ $pendingContacts }}.</p>
                            <a class="secondary w-full" href="{{ \App\Filament\Pages\PartnerCredits::getUrl() }}">Ver como resgatar <x-heroicon-m-arrow-right class="size-4" /></a>
                        </section>
                    @else
                        @include('filament.partner-welcome-credits', ['compact' => true])
                    @endif
                </div>
            @endif
            <section class="panel space-y-4 max-xl:order-last">
                <div>
                    <h2 class="flex items-center gap-2"><x-heroicon-o-circle-stack class="size-5 text-blue-600 dark:text-blue-300" />{{ $balance < 0 ? 'Créditos em dívida' : 'Créditos disponíveis' }}</h2>
                    <strong class="mt-1 block text-3xl tabular-nums">{{ abs($balance) }}</strong>
                    @if($expiry)<small>Próximo vencimento em {{ \Illuminate\Support\Carbon::parse($expiry,'UTC')->setTimezone('America/Sao_Paulo')->subSecond()->format('d/m/Y') }}</small>@endif
                    <a href="{{ \App\Filament\Pages\PartnerCredits::getUrl() }}">Ver créditos e extrato <x-heroicon-m-arrow-right class="size-4" /></a>
                </div>
                <div class="border-t border-(--admin-border) pt-4">
                    <h2 class="flex items-center gap-2"><x-heroicon-o-user-group class="size-5 text-teal-700 dark:text-teal-300" />Matrículas neste mês</h2>
                    <div class="mt-1 flex items-baseline gap-3">
                        <strong class="text-3xl tabular-nums">{{ $month->except('cancelled')->sum() }}</strong>
                        @if($month['cancelled'] ?? 0)<small>{{ $month['cancelled'] }} canceladas</small>@endif
                    </div>
                    <a href="{{ \App\Filament\Resources\Leads\LeadResource::getUrl() }}">Ver matrículas <x-heroicon-m-arrow-right class="size-4" /></a>
                </div>
                @if($nextStep !== 'support')
                    <div class="border-t border-(--admin-border) pt-4">
                        <h2 class="flex items-center gap-2"><x-heroicon-o-chat-bubble-left-right class="size-5" />WhatsApp de suporte</h2>
                        @if($school->supportWhatsapp())
                            <p class="my-2 flex items-center gap-2">
                                <x-heroicon-m-check-circle class="size-5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                                <span>Confirmado · +{{ $school->supportWhatsapp() }}</span>
                            </p>
                        @else
                            <p class="my-2 text-(--admin-muted)">Cadastre o número que os alunos podem usar para pedir ajuda.</p>
                        @endif
                        {{ $this->supportWhatsappAction }}
                    </div>
                @endif
            </section>
        </aside>

        <section class="panel xl:col-start-1 xl:row-start-1" aria-labelledby="my-courses">
            <div class="flex flex-wrap items-center justify-between gap-3 pb-4">
                <h2 id="my-courses">Meus cursos <span class="ml-1 text-base font-medium text-(--admin-muted)">({{ $courses->total() }})</span></h2>
                <a @class(['max-sm:w-full', 'primary' => $courses->isEmpty(), 'secondary' => $courses->isNotEmpty()]) href="{{ \App\Filament\Pages\PartnerCatalogPage::getUrl() }}">
                    <x-heroicon-m-plus class="size-5" />{{ $courses->isEmpty() ? 'Escolher cursos' : 'Adicionar curso' }}
                </a>
            </div>
            @if($hasPix || (!$deliveryReady && $listed))
                <details class="group mb-3">
                    <summary class="text-left"><x-heroicon-o-question-mark-circle class="size-5 shrink-0" />Como liberar o acesso após a venda?<x-heroicon-m-chevron-down class="size-4 shrink-0 group-open:rotate-180" /></summary>
                    <ol class="notice list-decimal space-y-2 pl-8!">
                        <li>Confirme o pagamento. Para o Pix, verifique o valor no extrato do banco.</li>
                        <li>Confira as matrículas. Se o aluno ainda não estiver na lista, use <strong>Matricular aluno</strong> no topo da página.</li>
                        @unless($deliveryReady)
                            <li>Copie a mensagem de acesso e envie pelo WhatsApp cadastrado do aluno. A primeira matrícula já inclui a senha.</li>
                            <li>Se o aluno já tem conta, ele usa a senha atual. Se esqueceu, use <strong>Gerar código de acesso</strong> em <strong>Alunos e matrículas</strong>.</li>
                        @endunless
                    </ol>
                </details>
            @endif
            <ul>
                @forelse($courses as $course)
                    @include('filament.partner-dashboard-course')
                @empty
                    <li>Escolha seu primeiro curso no catálogo. A importação é gratuita.</li>
                @endforelse
            </ul>
            {{ $courses->links() }}
        </section>
    </div>
</div>
</x-filament-panels::page>
