@if($courses->isNotEmpty())
    <section id="como-funciona" class="page-width grid gap-9 py-14 sm:py-20 lg:grid-cols-2 lg:items-center lg:gap-16">
        <div>
            <p class="eyebrow">Como funciona</p>
            <h2>Como começar a estudar</h2>
            <ol class="mt-8 grid gap-6">
                @foreach([
                    ['Conheça o curso', 'Veja o que você vai aprender. Quando houver uma aula grátis, aproveite para experimentar.'],
                    ['Confira as opções de acesso', 'Na página do curso, veja o que está incluído em cada opção antes de fazer sua matrícula.'],
                    ['Entre na área do aluno', 'Após a liberação da matrícula, use o botão de acesso do aluno para continuar seus estudos.'],
                ] as [$step, $detail])
                    <li class="flex gap-4">
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand/7 text-lg font-bold text-brand-ink" aria-hidden="true">{{ $loop->iteration }}</span>
                        <div>
                            <h3 class="text-lg font-bold tracking-tight">{{ $step }}</h3>
                            <p class="mt-1 leading-relaxed text-slate-600">{{ $detail }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
        </div>
        @if($certificatePreview)
            <div id="certificado" class="rounded-3xl bg-brand/5 p-6 sm:p-9">
                <a href="{{ $certificatePreview['url'] }}" class="group block">
                    <img class="mx-auto mb-7 w-full max-w-sm rounded-lg shadow-lg" src="{{ $certificatePreview['image_url'] }}" alt="Modelo do certificado de {{ $certificatePreview['course_title'] }}" loading="lazy">
                    <h3 class="text-2xl font-bold tracking-tight">Certificado de {{ $certificatePreview['hours'] }} {{ $certificatePreview['hours'] === 1 ? 'hora' : 'horas' }}</h3>
                    <p class="mt-2 leading-relaxed text-slate-600">Exemplo do curso {{ $certificatePreview['course_title'] }}. A carga horária depende do plano escolhido.</p>
                    <span class="mt-4 inline-flex items-center gap-2 font-semibold text-brand-ink group-hover:underline">Ver modelo e condições <x-heroicon-m-arrow-right class="size-5" /></span>
                </a>
            </div>
        @else
            <div class="rounded-3xl bg-brand p-7 text-(--brand-foreground) sm:p-10">
                <x-heroicon-o-academic-cap class="size-12" aria-hidden="true" />
                <h3 class="mt-5 text-3xl font-bold tracking-tight">Já tem matrícula?</h3>
                <p class="mt-3 leading-relaxed">Acesse sua área do aluno para encontrar os cursos em que você já está matriculado.</p>
                <a class="mt-6 inline-flex min-h-12 items-center gap-3 rounded-xl bg-white px-5 py-3 font-bold text-brand-ink hover:bg-slate-50" href="{{ $loginUrl }}">
                    Entrar como aluno <x-heroicon-m-arrow-right class="size-5" />
                </a>
            </div>
        @endif
    </section>

    @if($testimonials)
        <section class="bg-slate-50 py-14 sm:py-20">
            <div class="page-width">
                <p class="eyebrow">Depoimentos</p>
                <h2>O que dizem os alunos</h2>
                <div @class(['mt-8 grid gap-5', 'md:grid-cols-2' => count($testimonials) > 1, 'lg:grid-cols-3' => count($testimonials) > 2])>
                    @foreach($testimonials as $testimonial)
                        @include('public.testimonial')
                    @endforeach
                </div>
            </div>
        </section>
    @endif
@endif

<section id="duvidas" class="page-width grid gap-7 py-12 sm:py-16 lg:grid-cols-[2fr_3fr] lg:gap-16">
    <div>
        <p class="eyebrow">Perguntas frequentes</p>
        <h2>Ficou com dúvidas?</h2>
        @if($school->supportWhatsapp())
            <a href="https://wa.me/{{ $school->supportWhatsapp() }}" target="_blank" rel="noopener noreferrer" class="button-primary mt-6">
                <x-heroicon-o-chat-bubble-left-right class="size-5" aria-hidden="true" /> Falar pelo WhatsApp
            </a>
        @endif
    </div>
    <div class="divide-y divide-slate-200 border-y border-slate-200">
        @forelse($school->faq ?? [] as $entry)
            <details>
                <summary>{{ $entry['question'] }}</summary>
                <div class="space-y-3 leading-relaxed text-slate-600 [&_a]:underline">{!! \Illuminate\Support\Str::markdown($entry['answer'], ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>
            </details>
        @empty
            <details>
                <summary>Posso estudar pelo celular?</summary>
                <p>Sim. Abra a página da escola pelo navegador do celular ou do computador com acesso à internet.</p>
            </details>
            <details>
                <summary>Como vejo o conteúdo de um curso?</summary>
                <p>Abra o curso no <a class="font-semibold text-brand-ink underline" href="#cursos">catálogo</a> para consultar os materiais e as opções de acesso disponíveis.</p>
            </details>
            <details>
                <summary>Já tenho matrícula. Onde encontro meus cursos?</summary>
                <p>Entre na <a class="font-semibold text-brand-ink underline" href="{{ $loginUrl }}">área do aluno</a> com os dados da sua matrícula. Se esqueceu a senha, use a opção de recuperação na tela de entrada.</p>
            </details>
        @endforelse
    </div>
</section>
