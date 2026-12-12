{{ $school->name }}

{{ $title }}

@isset($greeting)
{{ $greeting }}

@endisset
{{ $intro }}

@isset($course)
Seu curso: {{ $course }}
Seu plano: {{ $plan }}

@endisset
@isset($code)
Seu código: {{ $code }}

@endisset
@isset($url)
{{ $action }}: {{ $url }}

@endisset
@isset($steps)
{{ $stepsTitle }}
@foreach ($steps as $step)
{{ $loop->iteration }}. {{ $step }}
@if ($loop->iteration === 2 && isset($password))
Seu e-mail: {{ $email }}
Senha temporária: {{ $password }}
@endif
@endforeach

@endisset
@if (!empty($warning))
Atenção: {{ $warning }}

@endif
@if (!empty($note))
{{ $note }}

@endif
@if ($helpUrl)
{{ $helpTitle }}
Toque abaixo para falar com a nossa equipe.
PEDIR AJUDA PELO WHATSAPP: {{ $helpUrl }}

@endif
{{ $school->name }} — {{ $footer }}.
