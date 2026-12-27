<x-filament-panels::page>
    <div class="partner workspace">
        <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
            @foreach ([
                ['Cursos no catálogo', $catalogCount, 'heroicon-o-academic-cap'],
                ['Parceiras ativas', $partnerCount, 'heroicon-o-building-office-2'],
                ['Pacotes publicados', $packageCount, 'heroicon-o-shopping-bag'],
                ['Créditos entregues por compra', $purchasedCredits, 'heroicon-o-circle-stack'],
            ] as [$label, $value, $icon])
                <div class="panel flex flex-col gap-2">
                    <div class="flex items-center justify-between gap-2">
                        <strong class="text-3xl tracking-tight tabular-nums">{{ number_format($value, 0, ',', '.') }}</strong>
                        <x-filament::icon :icon="$icon" class="size-6 shrink-0 text-primary-600 dark:text-primary-400"/>
                    </div>
                    <p class="text-sm font-medium text-(--admin-muted)">{{ $label }}</p>
                </div>
            @endforeach
        </div>
        @unless ($packagesUrl)
            <section id="licenciamento" class="attention scroll-mt-24 space-y-1" role="status">
                <h2>Configurar licenciamento e pacotes de créditos</h2>
                @if ($school->status !== 'active')
                    <p>A escola oficial está inativa. Reative a escola para gerenciar o catálogo.</p>
                @elseif (! $enabled)
                    <p>O licenciamento está desligado neste ambiente. Ative EDUFLOW_LICENSING_ENABLED e aplique a configuração no servidor.</p>
                @else
                    <p>Em Licenciamento piloto, marque <strong>Habilitar escola como produtora</strong> e salve. Isso libera o cadastro de pacotes e a publicação no catálogo.</p>
                @endif
                @if ($enabled || $school->status !== 'active')
                    <a href="{{ $settingsUrl }}">Configurar escola oficial <x-heroicon-m-arrow-right class="size-4"/></a>
                @endif
            </section>
        @endunless
        <div class="grid items-start gap-5 xl:grid-cols-3">
            <section class="panel xl:col-span-2">
                <div class="flex flex-wrap items-center justify-between gap-3 pb-4">
                    <h2>Cursos modelo</h2>
                    @if ($createUrl)
                        <a class="primary max-sm:w-full" href="{{ $createUrl }}"><x-heroicon-m-plus class="size-5"/>Criar curso modelo</a>
                    @endif
                </div>
                <p class="pb-4 text-sm text-(--admin-muted)">Cursos atualizados recentemente. Você pode disponibilizar conteúdo para as parceiras sem publicar para alunos.</p>
                @forelse ($courses as $course)
                    <div class="flex flex-wrap items-center gap-x-4 border-t border-(--admin-border) py-2">
                        <a class="me-auto text-left" href="{{ \App\Filament\Resources\Courses\CourseResource::getUrl('edit', ['record' => $course]) }}">{{ $course->title }}</a>
                        @if ($listed->contains($course->id))
                            <x-filament::badge color="success">No catálogo</x-filament::badge>
                        @else
                            <x-filament::badge color="gray">{{ $course->status === 'archived' ? 'Arquivado' : 'Fora do catálogo' }}</x-filament::badge>
                        @endif
                        @if ($packagesUrl && !$course->course_licenses_exists)
                            <a class="text-sm" href="{{ \App\Filament\Resources\Courses\CourseResource::getUrl('licensing', ['record' => $course]) }}">Licenciamento <x-heroicon-m-chevron-right class="size-4"/></a>
                        @endif
                    </div>
                @empty
                    <p class="notice">Crie o primeiro curso e adicione uma aula ou apostila para iniciar o catálogo.</p>
                @endforelse
                <a class="mt-3 text-sm" href="{{ $coursesUrl }}">Ver todos os cursos <x-heroicon-m-arrow-right class="size-4"/></a>
            </section>
            <div class="space-y-5">
                <section class="panel space-y-2">
                    <h2>Pacotes de créditos</h2>
                    @if ($packagesUrl)
                        <p class="text-sm text-(--admin-muted)">Prepare seus pacotes mesmo antes de concluir a configuração de vendas.</p>
                        <a class="secondary w-full" href="{{ $packagesUrl }}#pacote">Criar pacote</a>
                        @if ($pending)
                            <details class="group">
                                <summary class="text-sm"><x-heroicon-o-chevron-down class="size-4 group-open:rotate-180"/>Verificações pendentes ({{ count($pending) }})</summary>
                                <ul class="list-disc space-y-1 ps-5 text-sm">
                                    @foreach ($pending as $check)<li>{{ $check }}</li>@endforeach
                                </ul>
                            </details>
                        @endif
                        <a href="{{ $packagesUrl }}" class="text-sm">Gerenciar pacotes <x-heroicon-m-arrow-right class="size-4"/></a>
                    @else
                        <a href="#licenciamento">Ver configuração pendente</a>
                    @endif
                </section>
                @if ($partnersUrl)
                    <section class="panel space-y-2">
                        <h2>Escolas parceiras</h2>
                        <p class="text-sm text-(--admin-muted)">Consulte saldos, ajuste créditos ou entre em suporte para ajudar uma escola.</p>
                        <a href="{{ $partnersUrl }}" class="text-sm">Gerenciar parceiras <x-heroicon-m-arrow-right class="size-4"/></a>
                    </section>
                @endif
            </div>
        </div>
    </div>
</x-filament-panels::page>
