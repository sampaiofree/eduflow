@extends('public.student-layout', ['authenticated' => true])

@php
    $isIssued = isset($issued);
    $title = $isIssued ? $issued->certificate_title_snapshot : 'Gerar certificado';
    $study = $isIssued ? [] : ['studentSchool' => $school->slug, 'course' => $course->slug];
    $parameters = $isIssued ? ['studentSchool' => $school->slug, 'issuedCertificate' => $issued->id] : $study;
@endphp

@section('content')
    <div class="grid gap-6">
        <a class="student-secondary w-fit justify-start px-0" href="{{ $isIssued ? route('student.courses', $school->slug) : route('student.study.course', $study + ['tab' => 'certificados']) }}">
            {{ $isIssued ? '← Meus Cursos' : '← Certificado' }}
        </a>
        <header class="student-welcome"><span class="student-welcome-icon" aria-hidden="true"><i data-lucide="award"></i></span><div class="grid gap-2">
            @if($isIssued && $issued->status === 'issued')
                <p class="font-semibold text-brand-ink">Seu certificado foi emitido!</p>
            @endif
            <h1 class="text-2xl font-extrabold sm:text-3xl">{{ $title }}</h1>
            <p class="text-sm text-slate-600">{{ $isIssued ? 'Emitido em '.$issued->issued_at->timezone(config('app.timezone'))->format('d/m/Y') : $course->effectiveCertificateTitle().(isset($enrollment) ? ' · '.$enrollment->certificate_hours.($enrollment->certificate_hours === 1 ? ' hora' : ' horas') : '') }}</p>
        </div></header>
        @if($isIssued && $issued->status === 'disabled')
            <p role="status" class="student-panel">Certificado desativado. As imagens e os downloads estão indisponíveis.</p>
        @elseif(isset($unavailable))
            <div role="status" class="student-panel grid gap-3">
                <h2 class="text-lg font-bold">Emissão indisponível</h2>
                <p>{{ $unavailable }}</p>
                @if($school->supportWhatsapp())
                    <p class="text-sm text-slate-600">Para orientação, entre em contato com a escola pelo botão Ajuda.</p>
                @endif
            </div>
        @elseif($isIssued)
            <section class="student-panel grid gap-6" aria-label="Certificado emitido">
                @include('public.student-certificate-preview')
            </section>
            <section class="student-panel grid gap-3" x-data="{ copied: false, manual: false }" aria-labelledby="verification-title">
                <h2 id="verification-title" class="text-xl font-bold">Verificação do certificado</h2>
                <p class="text-sm text-slate-600">Qualquer pessoa com este link poderá consultar seu nome e os dados de certificação. Compartilhe somente quando desejar.</p>
                <label for="verification-link" class="text-sm font-medium">Link público de verificação</label>
                <div class="flex flex-col gap-3 sm:flex-row">
                    <input id="verification-link" class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm" readonly value="{{ $issued->verificationUrl() }}" x-ref="link">
                    <button x-cloak type="button" class="student-secondary border border-slate-300" x-on:click="copied = false; manual = false; try { await navigator.clipboard.writeText($refs.link.value); copied = true } catch { $refs.link.focus(); $refs.link.select(); manual = true }">Copiar link</button>
                </div>
                <p x-cloak x-show="copied" role="status" class="text-sm text-brand-ink">Link copiado.</p>
                <p x-cloak x-show="manual" role="status" class="text-sm text-slate-600">Selecione e copie o link acima manualmente.</p>
                <noscript><p class="text-sm text-slate-600">Selecione e copie o link acima para compartilhar.</p></noscript>
            </section>
        @else
            <div class="grid items-start gap-6 lg:grid-cols-2" x-data="{ dirty: @js($errors->hasAny(['cpf', 'show_cpf', 'start_date', 'completion_date', 'student_name', 'name_acknowledged'])), showCpf: @js((bool) old('show_cpf', $record->show_cpf)), sending: false }">
                <section class="student-panel grid min-w-0 gap-5" aria-labelledby="conference-data-title">
                    <div class="grid gap-2">
                        <h2 id="conference-data-title" class="text-xl font-bold">1. Confira seus dados</h2>
                        <p class="text-sm text-slate-600">Confira o nome e as datas. Após a emissão, os dados ficam definitivos.</p>
                    </div>
                    <noscript><p class="rounded-lg bg-blue-50 p-3 text-sm text-blue-900">Salve e atualize a prévia antes de confirmar a emissão. A emissão usa os dados salvos, e não alterações pendentes neste formulário.</p></noscript>
                    <div class="grid gap-2">
                        <p class="text-sm text-slate-600">Nome no certificado</p>
                        <p class="font-semibold">{{ $record->student_name }}</p>
                        @if(! $record->name_changed_once)
                            <details class="grid gap-3" @if($errors->has('student_name') || $errors->has('name_acknowledged')) open @endif>
                                <summary class="w-fit cursor-pointer text-sm font-semibold text-brand-ink underline">Alterar nome</summary>
                                <form class="mt-3 grid gap-3 text-sm" x-on:input="dirty = true" x-on:change="dirty = true" method="POST" action="{{ route('student.study.certificates.name', $parameters) }}">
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
                                    <button type="submit" class="student-primary w-full">Salvar nome</button>
                                </form>
                            </details>
                        @else
                            <p class="text-sm text-slate-600">A alteração de nome já foi usada.</p>
                        @endif
                    </div>

                    <form class="grid gap-3 border-t border-slate-200 pt-4 text-sm" method="POST" action="{{ route('student.study.certificates.save', $parameters) }}" x-on:input="dirty = true" x-on:change="dirty = true">
                        @csrf
                        <input type="hidden" name="show_cpf" value="0">
                        {{--
                        <label class="flex items-start gap-2 font-medium">
                            <input class="mt-1" type="checkbox" name="show_cpf" value="1" x-model="showCpf" @checked((bool) old('show_cpf', $record->show_cpf))>
                            <span>Mostrar CPF no certificado</span>
                        </label>
                        <label class="grid gap-1 font-medium" x-show="showCpf">
                            CPF
                            <input name="cpf" inputmode="numeric" autocomplete="off" maxlength="14" value="{{ $record->show_cpf ? $record->cpf : '' }}" class="w-full rounded-lg border border-slate-300 px-3 py-2" :disabled="!showCpf" :required="showCpf">
                        </label>
                        --}}
                        <label class="grid gap-1 font-medium">
                            Data de início
                            <input name="start_date" type="date" required value="{{ old('start_date', $start) }}" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        </label>
                        <label class="grid gap-1 font-medium">
                            Data de conclusão
                            <input name="completion_date" type="date" required value="{{ old('completion_date', $completion) }}" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        </label>
                        <button type="submit" class="student-primary w-full">Salvar e atualizar prévia</button>
                    </form>
                </section>
                <section class="student-panel grid min-w-0 gap-5" aria-labelledby="conference-preview-title">
                    <h2 id="conference-preview-title" class="text-xl font-bold">2. Confira seu certificado</h2>
                    <p class="text-sm text-slate-600">Confira a frente e o verso, quando disponível. Toque na imagem para ampliar.</p>
                    @include('public.student-certificate-preview')
                    <form class="grid gap-3 border-t border-slate-200 pt-4 text-sm" x-on:submit="if (dirty || sending) { $event.preventDefault() } else { sending = true }" x-on:pageshow.window="sending = false" method="POST" action="{{ route('student.study.certificates.issue', $parameters) }}">
                        @csrf
                        <input type="hidden" name="revision" value="{{ $revision }}">
                        <p>Após a emissão, os dados ficam definitivos. Qualquer pessoa com o link de verificação poderá ver seu nome e os dados de certificação.</p>
                        <div id="certificate-issuance-warning" class="grid gap-2 rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-950">
                            <p class="font-bold">Confira tudo antes de gerar: a emissão é única.</p>
                            <p>Revise seu nome completo, o nome do certificado, as datas e os demais dados na prévia. Cada aluno pode emitir um único certificado por curso. Após a emissão, os dados e a carga horária são definitivos, mesmo se você adquirir outro plano.</p>
                        </div>
                        <p x-cloak x-show="dirty" role="status" class="font-medium text-brand-ink">Salve e atualize a prévia para confirmar os dados alterados.</p>
                        <label class="flex items-start gap-2">
                            <input class="mt-1" type="checkbox" name="confirmed" value="1" required :disabled="dirty" aria-describedby="certificate-issuance-warning">
                            <span>Conferi os dados, declaro que as datas e a conclusão correspondem ao meu estudo e estou ciente da verificação pública, da emissão única e de que uma nova emissão exigirá novo pagamento.</span>
                        </label>
                        <button type="submit" class="student-primary w-full disabled:opacity-50" :disabled="dirty || sending" :aria-busy="sending"><span x-text="sending ? 'Emitindo certificado…' : 'Gerar meu certificado'">Gerar meu certificado</span></button>
                    </form>
                </section>
            </div>
        @endif
    </div>
@endsection
