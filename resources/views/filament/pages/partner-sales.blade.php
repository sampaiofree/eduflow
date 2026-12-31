<x-filament-panels::page>
<div class="partner workspace">
    @include('filament.partner-steps', ['step' => 3])
    @if(!$course)
        <h2>Configurar meus cursos</h2>
        @foreach($courses as $item)
            @php($plans=$item->plans->where('checkout_mode','external'))
            <div class="panel flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-base font-semibold">{{ $item->title }}</h3>
                    <p class="text-(--admin-muted)">{{ $plans->isNotEmpty() ? $plans->whereNotNull('checkout_url')->count().' de '.$plans->count().' planos com link' : ($item->plans->isEmpty() ? 'Sem planos' : 'Matrícula manual') }}</p>
                </div>
                @if($item->plans->isEmpty())
                    <a class="secondary max-sm:w-full" href="{{ \App\Filament\Resources\Courses\CourseResource::plansUrl($item) }}">Criar primeiro plano <x-heroicon-m-arrow-right class="size-4" /></a>
                @else
                    <a class="secondary max-sm:w-full" href="{{ $this::getUrl(['course'=>$item->id]) }}">Continuar configuração <x-heroicon-m-arrow-right class="size-4" /></a>
                @endif
            </div>
        @endforeach
        {{ $courses->links() }}
    @else
        @php($plans = $course->plans->where('checkout_mode', 'external'))
        <section class="panel space-y-5">
            <header class="space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <h2>{{ $course->title }}</h2>
                    <span @class(['badge', 'success' => $course->status === 'published'])>{{ $course->status === 'published' ? 'Publicado' : 'Rascunho' }}</span>
                </div>
                @if($course->plans->isEmpty())
                    <p class="text-(--admin-muted)">Este curso ainda não tem planos. Para vender, crie um plano e vincule as aulas ou apostilas pagas. Se o curso tiver uma amostra gratuita, você pode publicá-la sem um plano.</p>
                @elseif($plans->isEmpty())
                    <p class="text-(--admin-muted)">Os planos deste curso usam matrícula manual. Para vender por link, altere a modalidade do plano para checkout externo.</p>
                @else
                    <p class="text-(--admin-muted)">Adicione seus links de pagamento. Você pode começar com apenas um plano. Deixe os demais links em branco para mantê-los fora da venda.</p>
                    <details class="group">
                        <summary><x-heroicon-o-question-mark-circle class="size-5" />Onde encontro esse link?<x-heroicon-m-chevron-down class="size-4 group-open:rotate-180" /></summary>
                        <p class="notice">Na plataforma de pagamento, abra o produto, selecione a oferta e copie o link da página de pagamento. Testar abre a página sem confirmar preço, pagamento ou matrícula.</p>
                    </details>
                @endif
            </header>
            @if($errors->any())<p role="alert" class="attention">{{ $errors->first() }}</p>@endif
            @foreach($plans as $plan)
                <section wire:key="sales-plan-{{ $plan->id }}" class="overflow-hidden rounded-xl border border-(--admin-border)">
                    <div class="grid items-start gap-4 p-4 sm:grid-cols-[9.5rem_minmax(0,1fr)] sm:p-5">
                        <h3 class="text-base font-semibold sm:col-span-2">{{ $plan->name }}</h3>
                        <label>Preço no site (R$)
                            <input inputmode="decimal" wire:model.blur="rows.{{ $plan->id }}.price">
                            @error("rows.$plan->id.price")<small>{{ $message }}</small>@enderror
                        </label>
                        <label>Horas do certificado
                            <input type="number" min="1" max="100000" step="1" placeholder="Sem certificado" wire:model.blur="rows.{{ $plan->id }}.certificate_hours">
                            <small>Deixe em branco para não oferecer certificado. Vale para novas matrículas.</small>
                            @error("rows.$plan->id.certificate_hours")<small>{{ $message }}</small>@enderror
                        </label>
                        <div class="sm:col-span-2 grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-center" x-data="{ link: $wire.entangle('rows.{{ $plan->id }}.url') }">
                            <label class="col-span-2 mb-1.5" for="payment-url-{{ $plan->id }}">Link de pagamento</label>
                            <input id="payment-url-{{ $plan->id }}" type="url" placeholder="https://" x-model="link">
                            <a class="secondary ml-2" x-cloak x-show="/^https:\/\/[^@\s\\/?#]+(\/[^\s\\]*)?$/i.test(link)" :href="/^https:\/\/[^@\s\\/?#]+(\/[^\s\\]*)?$/i.test(link) ? link : null" target="_blank" rel="noopener noreferrer">Testar <x-heroicon-m-arrow-top-right-on-square class="size-4" /></a>
                            @error("rows.$plan->id.url")<small class="col-span-2 mt-1 text-red-700 dark:text-red-300">{{ $message }}</small>@enderror
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-x-4 border-t border-(--admin-border) bg-(--admin-row-hover) px-4 py-2 sm:px-5">
                        <p class="max-w-2xl text-(--admin-muted)">{{ $automatic[$plan->id] && $plan->status==='active' && $course->status==='published'?'Matrícula automática configurada.':($connections->isEmpty()?'Matrícula automática não configurada. Após receber o pagamento, matricule o aluno manualmente.':($plan->paymentOfferMappings->isEmpty()?'Falta vincular uma oferta.':'Publicação ou ativação pendente.')) }}</p>
                        <a class="shrink-0" href="{{ \App\Filament\Pages\PartnerPayments::getUrl(['plan'=>$plan->id]) }}">{{ $connections->isEmpty()?'Conectar plataforma':($plan->paymentOfferMappings->isEmpty()?'Vincular oferta':'Gerenciar integração') }} <x-heroicon-m-arrow-right class="size-4" /></a>
                    </div>
                </section>
            @endforeach
            @unless(app(\App\Services\CertificateTemplateResolver::class)->configured($course->school))
                <p class="attention">{{ \App\Services\CoursePublishing::TEMPLATE_WARNING }}
                    <a class="underline" href="{{ \App\Filament\Resources\Schools\SchoolResource::getUrl('certificate-template', ['record' => $course->school]) }}">Configurar modelo</a>
                </p>
            @endunless
            <a @class(['max-sm:w-full', 'primary' => $course->plans->isEmpty(), 'secondary' => $course->plans->isNotEmpty()]) href="{{ \App\Filament\Resources\Courses\CourseResource::plansUrl($course) }}"><x-heroicon-o-pencil-square class="size-5" />{{ $course->plans->isEmpty()?'Criar primeiro plano':'Editar planos' }}</a>
            @if($versions->isNotEmpty())
                <details class="group"><summary>Versões anteriores <x-heroicon-m-chevron-down class="size-4 group-open:rotate-180" /></summary>
                @foreach($versions as $version)
                    <p class="flex flex-wrap items-center justify-between gap-2 py-2">{{ $version->title }} · {{ $version->created_at }} <button class="secondary" wire:click="restore({{ $version->id }})" wire:confirm="Substituir esta versão para os alunos?">Restaurar</button></p>
                @endforeach
                </details>
            @endif
            @if($plans->isNotEmpty())
                <p class="notice flex gap-2"><x-heroicon-o-information-circle class="mt-0.5 size-5 shrink-0" />Confira se o preço é o mesmo na página de pagamento. Editar aqui não altera o valor externo.</p>
            @endif
            @if($errors->has('duplicates') || $duplicates)<label class="flex items-center gap-2"><input type="checkbox" wire:model="duplicates"> Conferi os links repetidos.</label>@endif
            @if($reviewed)
                <h2>Confira antes de publicar</h2>
                @foreach($course->plans as $plan)
                    @if($plan->checkout_url || $plan->status==='active')<p>{{ $plan->name }} · {{ $plan->formattedPrice() }} · {{ $plan->delivery_info }}</p>@endif
                @endforeach
                <p>{{ $delivery ? 'Envio de acesso configurado.' : 'Configure o envio de acesso antes de matricular alunos.' }} Cada nova matrícula usa {{ $course->course_licenses_count }} {{ $course->course_licenses_count === 1 ? 'crédito' : 'créditos' }}.</p>
                @if($balance<$course->course_licenses_count)<p class="attention">Vendas indisponíveis. A página poderá ser publicada, mas faltam créditos para novas matrículas.</p>@endif
            @endif
            <div class="flex flex-col gap-3 border-t border-(--admin-border) pt-5 sm:flex-row sm:justify-end">
                <button class="secondary" wire:click="save(true)">Salvar e sair</button>
                @if($reviewed)
                    <button class="primary" wire:click="publish" wire:loading.attr="disabled">{{ $course->status==='published'?'Ativar planos com link':'Publicar curso' }}</button>
                @else
                    <button class="{{ $course->plans->isEmpty() ? 'secondary' : 'primary' }}" wire:click="save" wire:loading.attr="disabled">{{ $plans->isEmpty() ? 'Revisar publicação' : 'Salvar e continuar' }} <x-heroicon-m-arrow-right class="size-4" /></button>
                @endif
            </div>
        </section>
    @endif
</div>
</x-filament-panels::page>
