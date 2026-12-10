@php
    $isIssued = isset($issued);
    $title = $isIssued ? $issued->certificate_title_snapshot : 'Gerar certificado';
    $colors = app(\App\Services\BrandColor::class);
    $brandInk = $colors->onSurface($school->primary_color);
    $ctaForeground = $colors->foreground($school->cta_color);
    $study = $isIssued ? [] : ['studentSchool' => $school->slug, 'course' => $course->slug];
    $parameters = $isIssued ? ['studentSchool' => $school->slug, 'issuedCertificate' => $issued->id] : $study + ['certificate' => $certificate->id];
@endphp
<!DOCTYPE html>
<html lang="pt-BR" style="--school-primary: {{ $school->primary_color }}; --school-primary-ink: {{ $brandInk }}; --school-cta: {{ $school->cta_color }}; --cta-foreground: {{ $ctaForeground }};">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} · {{ $school->name }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 text-slate-900 antialiased">
    <main class="mx-auto grid max-w-5xl gap-6 px-5 py-8 sm:py-12">
        <a class="w-fit text-sm font-semibold text-brand-ink hover:underline" href="{{ $isIssued ? route('student.courses', $school->slug) : route('student.study.course', $study + ['tab' => 'certificados']) }}">
            {{ $isIssued ? '← Meus Cursos' : '← Certificados' }}
        </a>
        <header class="grid gap-2">
            <p class="text-sm font-semibold text-brand-ink">{{ $school->name }}</p>
            <h1 class="text-3xl font-bold">{{ $title }}</h1>
            <p class="text-sm text-slate-600">{{ $isIssued ? 'Emitido em '.$issued->issued_at->timezone(config('app.timezone'))->format('d/m/Y') : $certificate->title }}</p>
        </header>

        @if($errors->any())
            <ul role="alert" class="space-y-1 rounded-lg bg-red-50 p-4 text-sm text-red-900">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        @if($isIssued && $issued->status === 'disabled')
            <p role="status" class="rounded-lg border border-slate-200 bg-white p-5">Certificado desativado. As imagens e os downloads estão indisponíveis.</p>
        @elseif(isset($unavailable))
            <p role="status" class="rounded-lg border border-slate-200 bg-white p-5">{{ $unavailable }}</p>
        @else
            <div @class(['grid gap-6', 'lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)]' => ! $isIssued])>
                <div class="grid content-start gap-5">
                    @foreach(['front' => 'Frente', 'back' => 'Verso'] as $side => $label)
                        @continue($side === 'back' && ! ($isIssued ? $issued->back_image_path : $certificate->template_back_path))
                        <figure class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 sm:p-5" x-data="{ failed: false }">
                            <figcaption class="font-semibold">{{ $label }}</figcaption>
                            <img class="w-full rounded-md border border-slate-200"
                                src="{{ route($isIssued ? 'student.certificates.image' : 'student.study.certificates.preview', $parameters + ['side' => $side]) }}"
                                alt="{{ $isIssued ? $label.' do certificado emitido' : 'Prévia da '.strtolower($label).' do certificado' }}"
                                x-on:error="failed = true">
                            <p x-cloak x-show="failed" class="text-sm text-slate-600" role="status">Não foi possível carregar a imagem. Confira os dados ou tente atualizar a página.</p>
                            @if($isIssued)
                                <a class="w-fit font-semibold text-brand-ink underline" href="{{ route('student.certificates.download', $parameters + ['side' => $side]) }}">Baixar {{ strtolower($label) }}</a>
                            @endif
                        </figure>
                    @endforeach
                </div>

                @if($isIssued)
                    <section class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-5" x-data="{ copied: false }">
                        <label for="verification-link" class="font-semibold">Link público de verificação</label>
                        <div class="flex flex-wrap gap-3">
                            <input id="verification-link" class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm" readonly value="{{ $issued->verificationUrl() }}" x-ref="link">
                            <button type="button" class="button-primary" @click="try { await navigator.clipboard.writeText($refs.link.value); copied = true } catch { $refs.link.select() }">Copiar link</button>
                        </div>
                        <p x-cloak x-show="copied" role="status" class="text-sm text-brand-ink">Link copiado.</p>
                    </section>
                @else
                    <section class="grid content-start gap-5 rounded-2xl border border-slate-200 bg-white p-5 sm:p-6" x-data="{ dirty: @js($errors->hasAny(['cpf', 'start_date', 'completion_date'])), showCpf: @js((bool) old('show_cpf', $record->show_cpf)) }">
                        <div class="grid gap-2">
                            <p class="text-sm text-slate-600">Nome no certificado</p>
                            <p class="font-semibold">{{ $record->student_name }}</p>
                            @if(! $record->name_changed_once)
                                <details class="grid gap-3" @if($errors->has('student_name') || $errors->has('name_acknowledged')) open @endif>
                                    <summary class="w-fit cursor-pointer text-sm font-semibold text-brand-ink underline">Alterar nome</summary>
                                    <form class="mt-3 grid gap-3 text-sm" method="POST" action="{{ route('student.study.certificates.name', $parameters) }}">
                                        @csrf
                                        <p>Você pode alterar seu nome neste certificado uma vez. Confira a grafia antes de salvar. A reemissão para correção não é automática.
                                            @if($enrollment->plan?->price_cents !== null)
                                                O preço cadastrado do plano {{ $enrollment->plan->name }} é {{ $enrollment->plan->formattedPrice() }} e serve como referência.
                                            @endif
                                        </p>
                                        <label class="grid gap-1 font-medium" for="student-name">Nome completo</label>
                                        <input id="student-name" name="student_name" autocomplete="name" maxlength="255" required value="{{ old('student_name', $record->student_name) }}" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                                        <label class="flex items-start gap-2">
                                            <input class="mt-1" type="checkbox" name="name_acknowledged" value="1" required>
                                            <span>Entendi que posso salvar uma única alteração de nome.</span>
                                        </label>
                                        <button type="submit" class="w-fit font-semibold text-brand-ink underline">Salvar nome</button>
                                    </form>
                                </details>
                            @else
                                <p class="text-sm text-slate-600">A alteração de nome já foi usada.</p>
                            @endif
                        </div>

                        <form class="grid gap-3 border-t border-slate-200 pt-4 text-sm" method="POST" action="{{ route('student.study.certificates.save', $parameters) }}" @input="dirty = true">
                            @csrf
                            <label class="flex items-start gap-2 font-medium">
                                <input class="mt-1" type="checkbox" name="show_cpf" value="1" x-model="showCpf" @checked($record->show_cpf)>
                                <span>Mostrar CPF no certificado</span>
                            </label>
                            <label class="grid gap-1 font-medium" x-show="showCpf" x-cloak>
                                CPF
                                <input name="cpf" inputmode="numeric" autocomplete="off" maxlength="14" value="{{ $record->show_cpf ? $record->cpf : '' }}" class="w-full rounded-lg border border-slate-300 px-3 py-2" :disabled="!showCpf" :required="showCpf">
                            </label>
                            <label class="grid gap-1 font-medium">
                                Data de início
                                <input name="start_date" type="date" required value="{{ old('start_date', $start) }}" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                            </label>
                            <label class="grid gap-1 font-medium">
                                Data de conclusão
                                <input name="completion_date" type="date" required value="{{ old('completion_date', $completion) }}" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                            </label>
                            <button type="submit" class="w-fit font-semibold text-brand-ink underline">Salvar e atualizar prévia</button>
                        </form>

                        <form class="grid gap-3 border-t border-slate-200 pt-4 text-sm" method="POST" action="{{ route('student.study.certificates.issue', $parameters) }}">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $revision }}">
                            <p>Após a emissão, os dados ficam definitivos. Qualquer pessoa com o link de verificação poderá ver seu nome e os dados de certificação.</p>
                            <p x-cloak x-show="dirty" role="status" class="font-medium text-brand-ink">Salve e atualize a prévia para confirmar os dados alterados.</p>
                            <label class="flex items-start gap-2">
                                <input class="mt-1" type="checkbox" name="confirmed" value="1" required :disabled="dirty">
                                <span>Confirmo os dados, declaro que as datas e a conclusão correspondem ao meu estudo e estou ciente da verificação pública.</span>
                            </label>
                            <button type="submit" class="button-primary disabled:opacity-50" :disabled="dirty">Gerar meu certificado</button>
                        </form>
                    </section>
                @endif
            </div>
        @endif
    </main>
</body>
</html>
