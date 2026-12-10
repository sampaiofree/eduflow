<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Verificação de certificado</title>
    @vite('resources/css/app.css')
</head>
<body class="bg-slate-50 text-slate-900 antialiased">
    <main class="mx-auto max-w-2xl px-5 py-10 sm:py-16">
        <article class="grid gap-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <header class="grid gap-2">
                <p class="text-sm font-semibold" style="color: {{ app(\App\Services\BrandColor::class)->onSurface($school->primary_color) }}">{{ $issued?->school_name_snapshot ?? $school->name }}</p>
                <h1 class="text-2xl font-bold">{{ $issued ? 'Certificado registrado pela escola' : 'Certificado não verificável' }}</h1>
            </header>
            @if($issued)
                <dl class="grid gap-x-5 gap-y-4 border-y border-slate-200 py-5 sm:grid-cols-2">
                    @foreach([
                        'Nome do titular' => $issued->student_name,
                        'Certificado' => $issued->certificate_title_snapshot,
                        'Curso' => $issued->course_title_snapshot,
                        'Carga horária declarada' => $issued->hours_snapshot.' horas',
                        'Início declarado' => $issued->start_date->format('d/m/Y'),
                        'Conclusão declarada' => $issued->completion_date->format('d/m/Y'),
                        'Emissão' => $issued->issued_at->timezone(config('app.timezone'))->format('d/m/Y'),
                    ] as $label => $value)
                        <div class="grid gap-1">
                            <dt class="text-sm text-slate-600">{{ $label }}</dt>
                            <dd class="font-medium">{{ $value }}</dd>
                        </div>
                    @endforeach
                    <div class="grid gap-1 sm:col-span-2">
                        <dt class="text-sm text-slate-600">Identificador do registro</dt>
                        <dd class="break-all font-mono text-sm">{{ $issued->verification_token }}</dd>
                    </div>
                </dl>
                <p class="text-sm text-slate-600">Esta página confirma o registro da emissão pela escola com os dados declarados pelo titular.</p>
            @else
                <p class="text-sm text-slate-600">A escola emissora está inativa.</p>
            @endif
        </article>
    </main>
</body>
</html>
