<x-filament-panels::page>
<div class="partner workspace">
    @if($errors->any() && !$errors->has('document'))<p class="attention flex flex-wrap items-center justify-between gap-2" role="alert">{{ $errors->first() }}</p>@endif
    @if($pending)
        <div class="attention flex flex-wrap items-center justify-between gap-2">{{ $pending }} compra(s) aguardando acesso. <a class="secondary" href="{{ \App\Filament\Pages\PartnerPayments::getUrl() }}">Revisar compra <x-heroicon-m-arrow-right class="size-4" /></a></div>
    @endif
    @foreach($failed as $item)
        <div class="attention flex flex-wrap items-center justify-between gap-2">Acesso criado. Não conseguimos enviar o e-mail. {{ $item->lead->name }} <button class="secondary" wire:click="resend({{ $item->id }})">Reenviar acesso</button></div>
    @endforeach
    @include('filament.partner-support')
    @if($welcome)
        @include('filament.partner-welcome-credits')
    @elseif($needsCredits)
        <p class="attention flex flex-wrap items-center justify-between gap-2">Faltam créditos para novas vendas. <a class="secondary" href="{{ \App\Filament\Pages\PartnerCredits::getUrl() }}">Ver créditos <x-heroicon-m-arrow-right class="size-4" /></a></p>
    @endif
    <section class="panel">
        <div class="flex flex-wrap items-center justify-between gap-3 pb-4">
            <h2>Meus cursos</h2>
            <a @class(['max-sm:w-full', 'primary' => $courses->isEmpty(), 'secondary' => $courses->isNotEmpty()]) href="{{ \App\Filament\Pages\PartnerCatalogPage::getUrl() }}">
                <x-heroicon-m-plus class="size-5" />{{ $courses->isEmpty() ? 'Escolher cursos' : 'Adicionar curso' }}
            </a>
        </div>
        @if($published->contains('has_pix', true) || (!$deliveryReady && $published->isNotEmpty()))
            <details class="group mb-3">
                <summary><x-heroicon-o-question-mark-circle class="size-5" />Como liberar o acesso após a venda?<x-heroicon-m-chevron-down class="size-4 group-open:rotate-180" /></summary>
                <p class="notice">Confirme o recebimento no banco ou na plataforma de checkout e confira as matrículas. Para o Pix, verifique o valor no extrato mesmo que tenha recebido o comprovante. Se o aluno ainda não tiver acesso, use <strong>Matricular aluno</strong> no topo desta página e selecione o plano comprado. @unless($deliveryReady) Em <strong>Alunos e matrículas</strong>, abra as matrículas do aluno, confirme sua identidade e use <strong>Gerar código de acesso</strong>. Envie o código ao WhatsApp cadastrado do aluno. @endunless</p>
            </details>
        @endif
        @forelse($courses as $course)
            @php($publishedCourse = $course->status === 'published')
            @php($share = $publishedCourse && !$course->unavailable && $course->has_checkout)

            <div wire:key="dashboard-course-{{ $course->id }}" class="grid items-center gap-3 border-t border-(--admin-border) py-4 last:pb-0 sm:grid-cols-[minmax(0,1fr)_auto]">
                <div class="flex items-center gap-4">
                    <div class="w-24 shrink-0 overflow-hidden rounded-lg">
                        @if($course->coverDesign())
                            @include('public.cover-design', ['design' => $course->coverDesign(), 'coverTitle' => $course->title, 'coverSummary' => \App\Services\CourseCover::summary($course->cover_lessons, $course->cover_modules)])
                        @else
                            <img class="aspect-video w-full object-cover" alt="" src="{{ route('preview.asset',[$course,'cover',0]) }}">
                        @endif
                    </div>
                    <strong class="min-w-0">{{ $course->title }}</strong>
                </div>
                <div>
                    @if($course->status==='published')
                        <span class="badge success">Publicado</span>
                        @if($course->unavailable)
                            <p class="mt-1 text-sm text-amber-800 dark:text-amber-300">Vendas indisponíveis · {{ $course->unavailable }}</p>
                        @elseif(!$course->has_checkout)
                            <p class="mt-1 text-sm text-(--admin-muted)">{{ $course->has_manual_plan ? 'Matrícula manual' : 'Ative um plano para vender.' }}</p>
                        @endif
                    @else
                        <span class="badge">Rascunho</span>
                    @endif
                </div>
                <div class="flex flex-col gap-2 sm:col-span-2 sm:flex-row sm:flex-wrap sm:justify-end">
                    @if($course->licensing_import_pending)
                        <a class="secondary" href="{{ \App\Filament\Pages\PartnerCatalogPage::getUrl() }}">{{ $imports->get($course->id)==='failed'?'Tentar novamente':'Acompanhar importação' }}</a>
                    @else
                        <a @class(['primary' => !$publishedCourse || (!$course->has_checkout && !$course->has_manual_plan), 'secondary' => $publishedCourse && ($course->has_checkout || $course->has_manual_plan)])
                            href="{{ \App\Filament\Pages\PartnerSalesPage::getUrl(['course'=>$course->id]) }}">{{ $publishedCourse ? 'Configurar vendas' : 'Continuar configuração' }}</a>
                        @if($publishedCourse && ($deliveryReady || $school->supportWhatsapp()))
                            @php($publicUrl = route('public.course', [$school->slug, $course->slug]))
                            <a class="secondary" href="{{ $publicUrl }}" target="_blank" rel="noopener noreferrer">
                                Abrir página<span class="sr-only"> de {{ $course->title }} em outra aba</span><x-heroicon-m-arrow-top-right-on-square class="size-4" />
                            </a>
                            <div class="flex flex-col gap-2" x-data="{
                                copied: false, manual: false,
                                async copy() {
                                    try {
                                        await navigator.clipboard.writeText(this.$refs.url.value)
                                        this.copied = true
                                        this.manual = false
                                        setTimeout(() => this.copied = false, 3000)
                                    } catch {
                                        this.manual = true
                                        this.$nextTick(() => this.$refs.url.select())
                                    }
                                }
                            }">
                                <button type="button" class="{{ $share ? 'primary' : 'secondary' }}" x-on:click="copy()"
                                    x-tooltip="{ content: 'Copiar o endereço público do curso para compartilhar', theme: $store.theme }">
                                    <x-heroicon-m-link class="size-4" />
                                    <span aria-live="polite" x-text="copied ? 'Link copiado' : 'Copiar link'">Copiar link</span>
                                    <span class="sr-only"> de {{ $course->title }}</span>
                                </button>
                                <label x-show="manual" x-cloak class="text-sm">Selecione e copie o link
                                    <input x-ref="url" readonly value="{{ $publicUrl }}" x-on:focus="$el.select()">
                                </label>
                            </div>
                        @endif
                    @endif
                </div>
            </div>
        @empty
            <p class="notice">Sua escola já tem nome. Escolha cursos para preparar as primeiras vendas sem usar créditos.</p>
        @endforelse
        {{ $courses->links() }}
    </section>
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
    <p class="panel flex flex-wrap items-center justify-between gap-x-4 py-2 font-medium">Link de acesso dos alunos <a class="min-w-0" href="{{ route('student.login',$school->slug) }}">{{ route('student.login',$school->slug) }} <x-heroicon-m-arrow-right class="size-4 shrink-0" /></a></p>
</div>
</x-filament-panels::page>
