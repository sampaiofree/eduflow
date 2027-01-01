<!doctype html>
<html lang="pt-BR" class="credit-sales">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Créditos globais para escolas parceiras · {{ $brand }}</title>
    <meta name="description" content="Venda cursos com a marca da sua escola. Conheça o catálogo da {{ $brand }}, compare os pacotes de créditos globais e veja como matricular seus alunos.">
    <meta property="og:title" content="Créditos globais · {{ $brand }}">
    <meta property="og:description" content="Um único saldo para matricular alunos nos cursos que sua escola escolher. Conheça o catálogo e os pacotes.">
    <meta property="og:image" content="{{ asset('creditos-globais.webp') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="antialiased">
    <a class="skip-link" href="#inicio">Pular para o conteúdo</a>
    <header class="border-b border-slate-200">
        <div class="page-width flex min-h-18 items-center justify-between gap-3 md:min-h-21">
            <a href="#inicio" class="inline-flex items-center gap-2 text-2xl font-extrabold tracking-tight">
                <x-heroicon-o-book-open class="size-8 stroke-2 text-brand-ink" aria-hidden="true" />
                {{ $brand }}
            </a>
            <nav aria-label="Créditos globais" class="hidden gap-8 text-sm font-semibold text-slate-600 md:flex">
                <a class="hover:text-brand-ink" href="#catalogo">Catálogo</a>
                <a class="hover:text-brand-ink" href="#como-funciona">Como funciona</a>
                <a class="hover:text-brand-ink" href="#planos">Pacotes</a>
                <a class="hover:text-brand-ink" href="#duvidas">Dúvidas</a>
            </nav>
            <a class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-slate-300 px-4 text-sm font-semibold hover:bg-slate-50"
                href="{{ route($loggedIn ? 'filament.admin.pages.dashboard' : 'global-credits.login') }}">
                {{ $loggedIn ? 'Meu painel' : 'Entrar' }}
                <x-heroicon-m-arrow-up-right class="size-4" aria-hidden="true" />
            </a>
        </div>
    </header>

    <main id="inicio">
        <section class="page-width grid items-center gap-9 pt-10 pb-15 md:grid-cols-2 md:gap-12 md:py-16 lg:gap-18 lg:py-20">
            <div>
                <p class="eyebrow">Créditos globais</p>
                <h1 class="text-[clamp(2.35rem,11vw,4.5rem)] leading-[1.03] font-extrabold tracking-[-.06em] md:text-[clamp(2.4rem,5.4vw,4.5rem)]">
                    Venda cursos<br>com a marca da<br><span class="text-brand-ink">sua escola.</span>
                </h1>
                <p class="mt-6 max-w-lg text-lg leading-relaxed text-slate-600 lg:text-xl">
                    Escolha cursos prontos, defina seus preços e use o mesmo saldo para matricular alunos em todo o catálogo.
                </p>
                <div class="mt-8 flex flex-wrap items-center gap-x-6 gap-y-3">
                    <a href="#planos" class="button-primary max-sm:w-full">Ver pacotes de créditos <x-heroicon-m-arrow-right class="size-5" aria-hidden="true" /></a>
                    <a href="#catalogo" class="inline-flex min-h-11 items-center justify-center gap-2 font-semibold hover:text-brand-ink max-sm:w-full">
                        Explorar cursos <x-heroicon-m-arrow-down class="size-4" aria-hidden="true" />
                    </a>
                </div>
            </div>
            <div class="relative ml-4 md:ml-0">
                <img src="{{ asset('creditos-globais.webp') }}" alt="Gestora de escola trabalhando no notebook"
                    class="aspect-[5/4] w-full rounded-3xl rounded-tr-[24%] object-cover md:aspect-square lg:aspect-[6/5]" fetchpriority="high">
                <div class="absolute -bottom-4 -left-4 flex items-center gap-3 rounded-2xl bg-white p-4 pr-6 shadow-xl shadow-slate-950/15 sm:bottom-7 md:-left-7">
                    <span class="grid size-12 place-items-center rounded-xl bg-blue-50 text-brand-ink">
                        <x-heroicon-o-circle-stack class="size-7" aria-hidden="true" />
                    </span>
                    <p class="text-sm text-slate-600"><strong class="block text-xl font-bold tracking-tight text-slate-950">1 crédito</strong>por matrícula em um curso</p>
                </div>
            </div>
        </section>

        <section id="catalogo" class="bg-slate-50 py-14 sm:py-20" x-data="{
            query: '',
            normalize(value) { return value.trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '') },
            matches(title) { return this.normalize(title).includes(this.normalize(this.query)) },
        }">
            <div class="page-width">
                <div class="flex flex-wrap items-end justify-between gap-6">
                    <div>
                        <p class="eyebrow">Catálogo de cursos</p>
                        <h2>O que sua escola pode vender</h2>
                        <p class="mt-4 text-slate-600">Adicionar cursos à sua escola não consome créditos.</p>
                    </div>
                    @if($offers->isNotEmpty())
                        <label class="relative w-full sm:max-w-72" x-cloak>
                            <span class="sr-only">Buscar curso pelo nome</span>
                            <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-3.5 left-4 size-5 text-slate-500" aria-hidden="true" />
                            <input type="search" x-model="query" placeholder="Buscar curso pelo nome"
                                class="h-12 w-full rounded-xl border border-slate-300 bg-white pr-4 pl-12 placeholder:text-slate-500">
                        </label>
                    @endif
                </div>
                @if($offers->isNotEmpty())
                    @php($palettes = array_keys(\App\Services\CourseCover::PALETTES))
                    <div class="mt-9 grid gap-6 sm:grid-cols-2 lg:grid-cols-3" x-ref="courses">
                        @foreach($offers as $offer)
                            @php($items = $counts->get($offer->id, collect()))
                            @php($lessons = (int) $items->firstWhere('type', 'video')?->quantity)
                            @php($materials = (int) $items->firstWhere('type', 'pdf')?->quantity)
                            <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white" data-title="{{ $offer->sourceCourse->title }}" x-show="matches($el.dataset.title)">
                                <div class="relative">
                                    @include('public.cover-design', [
                                        'design' => $offer->commercial_template['course']['cover_design'] ?? [
                                            ...\App\Services\CourseCover::DEFAULT_DESIGN,
                                            'palette' => $palettes[$loop->index % count($palettes)],
                                        ],
                                        'coverTitle' => $offer->sourceCourse->title,
                                        'coverSummary' => \App\Services\CourseCover::summary($lessons, $items->sum('modules')),
                                    ])
                                    @if($covers[$offer->id] ?? null)
                                        <img src="{{ $covers[$offer->id] }}" alt="" loading="lazy" class="absolute inset-0 size-full bg-white object-cover" x-on:error="$el.remove()">
                                    @endif
                                </div>
                                <div class="p-5">
                                    <h3 class="text-xl font-bold tracking-tight">{{ $offer->sourceCourse->title }}</h3>
                                    @if(filled($offer->summary))
                                        <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $offer->summary }}</p>
                                    @endif
                                    <div class="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-sm font-medium">
                                        @if($lessons)
                                            <span class="inline-flex items-center gap-2"><x-heroicon-o-play-circle class="size-5 text-brand-ink" aria-hidden="true" />{{ $lessons }} {{ $lessons === 1 ? 'aula' : 'aulas' }}</span>
                                        @endif
                                        @if($materials)
                                            <span class="inline-flex items-center gap-2"><x-heroicon-o-document-text class="size-5 text-brand-ink" aria-hidden="true" />{{ $materials }} {{ $materials === 1 ? 'apostila' : 'apostilas' }}</span>
                                        @endif
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                    <p role="status" class="py-8 text-center text-slate-600" x-cloak x-show="query && !Array.from($refs.courses.children).some(course => matches(course.dataset.title))">
                        Nenhum curso encontrado. <button type="button" class="font-semibold text-brand-ink underline" @click="query = ''">Limpar busca</button>
                    </p>
                @else
                    <p class="mt-8 text-slate-600">O catálogo está em atualização. Volte mais tarde para conferir os cursos disponíveis.</p>
                @endif
            </div>
        </section>

        <section id="como-funciona" class="page-width grid items-center gap-10 py-16 lg:grid-cols-2 lg:gap-20 lg:py-24">
            <div>
                <p class="eyebrow">Como funciona</p>
                <h2>Um saldo para todos os seus cursos</h2>
                <p class="mt-5 leading-relaxed text-slate-600">
                    Os créditos globais ficam na carteira da escola. Você decide quais cursos oferecer e só usa o saldo ao fazer uma nova matrícula.
                </p>
                <ol class="mt-8 grid gap-6">
                    <li class="flex gap-4">
                        <x-heroicon-o-squares-2x2 class="size-7 shrink-0 text-brand-ink" aria-hidden="true" />
                        <div><h3 class="text-lg font-bold">Escolha o conteúdo</h3>
                            <p class="mt-1 text-slate-600">Adicione cursos ao painel, venda cada um separadamente ou monte um combo.</p></div>
                    </li>
                    <li class="flex gap-4">
                        <x-heroicon-o-swatch class="size-7 shrink-0 text-brand-ink" aria-hidden="true" />
                        <div><h3 class="text-lg font-bold">Prepare sua página de venda</h3>
                            <p class="mt-1 text-slate-600">Aplique a identidade da escola, revise os planos e configure os preços e o pagamento antes de publicar.</p></div>
                    </li>
                    <li class="flex gap-4">
                        <x-heroicon-o-academic-cap class="size-7 shrink-0 text-brand-ink" aria-hidden="true" />
                        <div><h3 class="text-lg font-bold">Matricule seus alunos</h3>
                            <p class="mt-1 text-slate-600">Cada nova matrícula usa um crédito por curso oficial distinto incluído no produto. Acompanhe tudo no extrato da escola.</p></div>
                    </li>
                </ol>
            </div>
            <aside class="rounded-3xl bg-[#102442] p-6 text-white sm:p-10">
                <h3 class="flex items-center gap-3 font-semibold text-blue-200"><x-heroicon-o-wallet class="size-7" aria-hidden="true" />Exemplo de uso</h3>
                <p class="mt-6 text-3xl font-bold tracking-tight">10 créditos iniciais</p>
                <dl class="mt-6 divide-y divide-white/15 border-y border-white/15">
                    <div class="flex justify-between gap-4 py-5"><dt>1 matrícula em um curso</dt><dd class="shrink-0 font-semibold">−1 crédito</dd></div>
                    <div class="flex justify-between gap-4 py-5"><dt>1 matrícula em um combo de 3 cursos</dt><dd class="shrink-0 font-semibold">−3 créditos</dd></div>
                </dl>
                <div class="mt-7 flex gap-1.5" aria-hidden="true">
                    @for($unit = 1; $unit <= 10; $unit++)
                        <span class="h-3 flex-1 rounded-sm {{ $unit <= 6 ? 'bg-teal-300' : 'bg-white/20' }}"></span>
                    @endfor
                </div>
                <p class="mt-4 text-2xl font-bold tracking-tight text-teal-200">Restam 6 créditos</p>
                <p class="mt-3 text-sm leading-relaxed text-blue-100">Você pode fazer mais 6 matrículas em cursos individuais ou 2 matrículas em combos de 3 cursos.</p>
            </aside>
        </section>

        @include('public.global-credit-packages')

        <section id="duvidas" class="page-width grid gap-8 py-16 lg:grid-cols-[1fr_2fr] lg:gap-16 lg:py-24">
            <div>
                <p class="eyebrow">Perguntas frequentes</p>
                <h2>Antes de comprar</h2>
                @if($school->supportWhatsapp())
                    <div class="mt-6">@include('public.support-link')</div>
                @endif
            </div>
            <div class="divide-y divide-slate-200 border-y border-slate-200">
                <details>
                    <summary>Preciso de uma escola cadastrada?</summary>
                    @if($directCheckout)
                        <p>Você pode comprar antes de cadastrar sua escola. Após a aprovação, abra o link enviado ao e-mail da compra, informe o nome da escola e crie uma senha. Se já tiver conta, entre com ela para confirmar o destino dos créditos.</p>
                    @else
                        <p>Sim. A compra é para quem administra uma escola parceira habilitada na {{ $brand }}.
                            @if($registrationOpen)
                                <a class="font-semibold text-brand-ink underline" href="{{ route('partner.create') }}">Crie sua escola grátis</a>. Após a confirmação, você entra na escola para escolher os cursos. Pode comprar créditos depois.
                            @else
                                Se ainda não tiver acesso, solicite o cadastro à equipe da {{ $brand }}.
                            @endif
                        </p>
                    @endif
                </details>
                <details>
                    <summary>Como recebo os créditos?</summary>
                    <p>Após a aprovação do pagamento, abra o link de ativação enviado ao e-mail da compra. Se administrar várias escolas, escolha a que receberá o saldo. Confirme a ativação e consulte a seção Créditos no painel da escola.</p>
                    <p>O link vale por 30 minutos. Se vencer, abra o convite e solicite o reenvio. Você também pode receber um aviso pelo WhatsApp, mas a ativação é feita pelo link do e-mail.</p>
                </details>
                <details>
                    <summary>Posso dividir um pacote entre cursos ou escolas?</summary>
                    <p>O saldo pertence a uma única escola. Você pode distribuí-lo entre os cursos e combos disponíveis para ela, conforme as matrículas acontecem.</p>
                </details>
                <details>
                    <summary>O que muda se o plano liberar só parte do curso?</summary>
                    <p>O custo considera todos os cursos oficiais distintos vinculados ao produto, mesmo com acesso parcial. Repetir aulas da mesma origem ou incluir materiais próprios não aumenta o custo. Reenviar o acesso da mesma matrícula também não usa outro crédito.</p>
                </details>
                <details>
                    <summary>Os créditos vencem?</summary>
                    <p>Cada pacote tem a validade indicada na compra, contada a partir da ativação. O sistema usa primeiro os créditos que vencem antes. Comprar outro pacote não prorroga o anterior.</p>
                </details>
                <details>
                    <summary>O que acontece se o saldo acabar?</summary>
                    <p>Os alunos já matriculados mantêm o acesso adquirido. Para concluir novas matrículas, reponha o saldo até cobrir todos os cursos do produto.</p>
                </details>
                <details>
                    <summary>Recupero créditos se cancelar uma matrícula?</summary>
                    <p>
                        @if($policy['enabled'] && $policy['limit'] > 0)
                            Para os pacotes desta página, cancele a matrícula
                            {{ $policy['days'] ? 'em até '.$policy['days'].($policy['days'] === 1 ? ' dia' : ' dias') : 'no mesmo dia' }}
                            para recuperar créditos elegíveis. Cada crédito pode voltar ao saldo até {{ $policy['limit'] }} {{ $policy['limit'] === 1 ? 'vez' : 'vezes' }}.
                            @if($policy['block_certificate']) Se o aluno já emitiu o certificado, o crédito não volta ao saldo. @endif
                            Suspender a matrícula não devolve créditos.
                        @else
                            Para estes pacotes, cancelar ou suspender uma matrícula não devolve os créditos ao saldo.
                        @endif
                    </p>
                </details>
            </div>
        </section>
    </main>
    <footer class="border-t border-slate-200">
        <div class="page-width flex flex-wrap items-center justify-between gap-6 py-8">
            <div class="flex flex-wrap items-center gap-x-5 gap-y-3 text-sm text-slate-600">
                <strong class="text-lg tracking-tight text-slate-950">{{ $brand }}</strong>
                <a class="hover:underline" href="{{ $school->effectiveTermsUrl() }}">Termos de uso</a>
                <a class="hover:underline" href="{{ $school->effectivePrivacyUrl() }}">Privacidade</a>
            </div>
            <a href="#planos" class="inline-flex min-h-11 items-center gap-2 font-semibold text-brand-ink">Ver pacotes <x-heroicon-m-arrow-up class="size-4" aria-hidden="true" /></a>
        </div>
    </footer>
</body>
</html>
