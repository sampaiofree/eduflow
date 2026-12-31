<x-filament-panels::page>
<div class="partner workspace">
    @if($errors->any())<p class="attention flex flex-wrap items-center justify-between gap-2" role="alert">{{ $errors->first() }}</p>@endif
    @if($courses->isNotEmpty() && ! app(\App\Services\CertificateTemplateResolver::class)->configured($school))
        <div class="attention flex flex-wrap items-center justify-between gap-2" role="status">
            {{ \App\Services\CoursePublishing::TEMPLATE_WARNING }}
            <a class="secondary" href="{{ \App\Filament\Resources\Schools\SchoolResource::getUrl('certificate-template', ['record' => $school]) }}">Configurar modelo <x-heroicon-m-arrow-right class="size-4" /></a>
        </div>
    @endif
    @if($pending)
        <div class="attention flex flex-wrap items-center justify-between gap-2">{{ $pending }} compra(s) aguardando acesso. <a class="secondary" href="{{ \App\Filament\Pages\PartnerPayments::getUrl() }}">Revisar compra <x-heroicon-m-arrow-right class="size-4" /></a></div>
    @endif
    @foreach($failed as $item)
        <div class="attention flex flex-wrap items-center justify-between gap-2">Acesso criado. Não conseguimos enviar o e-mail. {{ $item->lead->name }} <button class="secondary" wire:click="resend({{ $item->id }})">Reenviar acesso</button></div>
    @endforeach
    @if($courses->contains(fn($course)=>$course->status==='published' && $course->unavailable==='Créditos insuficientes'))
        <p class="attention flex flex-wrap items-center justify-between gap-2">Faltam créditos para novas vendas. <a class="secondary" href="{{ \App\Filament\Pages\PartnerCredits::getUrl() }}">Ver créditos</a></p>
    @endif
    <div class="grid gap-4 md:grid-cols-2">
        <div class="panel flex flex-col items-start gap-3">
            <div class="flex items-center gap-4">
                <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-blue-50 text-blue-700 dark:bg-blue-400/10 dark:text-blue-300"><x-heroicon-o-circle-stack class="size-6" /></span>
                <div>
                    <p class="font-medium text-(--admin-muted)">Créditos disponíveis</p>
                    <strong class="text-3xl tracking-tight tabular-nums">{{ $balance }}</strong>
                </div>
            </div>
            @if($expiry)<small>Próximo vencimento em {{ \Illuminate\Support\Carbon::parse($expiry,'UTC')->setTimezone('America/Sao_Paulo')->subSecond()->format('d/m/Y') }}</small>@endif
            <a class="mt-auto" href="{{ \App\Filament\Pages\PartnerCredits::getUrl() }}">Ver extrato e benefícios <x-heroicon-m-arrow-right class="size-4" /></a>
        </div>
        <div class="panel flex flex-col items-start gap-3">
            <div class="flex items-center gap-4">
                <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-400/10 dark:text-emerald-300"><x-heroicon-o-academic-cap class="size-6" /></span>
                <div>
                    <p class="font-medium text-(--admin-muted)">Matrículas neste mês</p>
                    <strong class="text-3xl tracking-tight tabular-nums">{{ $month->except('cancelled')->sum() }}</strong>
                </div>
            </div>
            <small>{{ $month['cancelled']??0 }} canceladas</small>
            <a class="mt-auto" href="{{ \App\Filament\Resources\Leads\LeadResource::getUrl() }}">Ver matrículas <x-heroicon-m-arrow-right class="size-4" /></a>
        </div>
    </div>
    <section class="panel">
        <div class="flex flex-wrap items-center justify-between gap-3 pb-4">
            <h2>Meus cursos</h2>
            <a class="primary max-sm:w-full" href="{{ \App\Filament\Pages\PartnerCatalogPage::getUrl() }}">
                <x-heroicon-m-plus class="size-5" />{{ $courses->isEmpty() ? 'Escolher cursos' : 'Adicionar curso' }}
            </a>
        </div>
        @forelse($courses as $course)
            <div class="grid items-center gap-3 border-t border-(--admin-border) py-4 last:pb-0 sm:grid-cols-[1fr_auto] xl:grid-cols-[2fr_1fr_auto]">
                <div class="flex items-center gap-4">
                    <div class="w-24 shrink-0 overflow-hidden rounded-lg">
                        @if($course->coverDesign())
                            @include('public.cover-design', ['design' => $course->coverDesign(), 'coverTitle' => $course->title, 'coverSummary' => \App\Services\CourseCover::summary($course->cover_lessons, $course->cover_modules)])
                        @else
                            <img class="aspect-video w-full object-cover" alt="" src="{{ route('preview.asset',[$course,'cover',0]) }}">
                        @endif
                    </div>
                    <strong>{{ $course->title }}</strong>
                </div>
                <div>
                    @if($course->status==='published')
                        <span class="badge success">Publicado</span>
                        @if($course->unavailable)<p>Vendas indisponíveis · {{ $course->unavailable }}</p>@endif
                    @else
                        <span class="badge">Rascunho</span>
                    @endif
                </div>
                <div class="flex flex-col gap-2 sm:col-span-2 sm:flex-row sm:justify-end xl:col-span-1">
                    @if($course->licensing_import_pending)
                        <a class="secondary" href="{{ \App\Filament\Pages\PartnerCatalogPage::getUrl() }}">{{ $imports->get($course->id)==='failed'?'Tentar novamente':'Acompanhar importação' }}</a>
                    @else
                        @if($course->status==='published')
                            <button class="secondary" x-on:click="navigator.clipboard.writeText(@js(route('public.course',[$school->slug,$course->slug]))).then(()=> $el.textContent='Link copiado')">Copiar link</button>
                        @endif
                        <a class="secondary" href="{{ \App\Filament\Pages\PartnerSalesPage::getUrl(['course'=>$course->id]) }}">{{ $course->status==='published'?'Configurar vendas':'Continuar configuração' }}</a>
                    @endif
                </div>
            </div>
        @empty
            <p class="notice">Sua escola já tem nome. Escolha cursos para preparar as primeiras vendas sem usar créditos.</p>
        @endforelse
        {{ $courses->links() }}
    </section>
    <p class="panel flex flex-wrap items-center justify-between gap-x-4 py-2 font-medium">Link de acesso dos alunos <a class="min-w-0" href="{{ route('student.login',$school->slug) }}">{{ route('student.login',$school->slug) }} <x-heroicon-m-arrow-right class="size-4 shrink-0" /></a></p>
</div>
</x-filament-panels::page>
