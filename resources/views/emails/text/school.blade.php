{{ $school->name }}

{{ $title }}

@isset($greeting)
{{ $greeting }}

@endisset
{{ $intro }}

@if (!empty($courses))
Cursos liberados:
@foreach ($courses as $item)
{{ $item['course'] }} — {{ $item['plan'] }}
@endforeach

@elseif (isset($course))
Seu curso: {{ $course }}
Seu plano: {{ $plan }}

@endif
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
{{ $passwordLabel }}: {{ $password }}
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
