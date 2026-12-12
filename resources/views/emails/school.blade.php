<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $subject }}</title>
</head>
<body style="margin:0;padding:0;background-color:#F5F7FA;color:#0F172A;font-family:Arial,Helvetica,sans-serif;">
    <div style="display:none;max-height:0;overflow:hidden;mso-hide:all;">{{ $preheader }}</div>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#F5F7FA;">
        <tr><td align="center" style="padding:24px 8px;">
            <!--[if mso]><table role="presentation" width="560" align="center"><tr><td><![endif]-->
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;table-layout:fixed;background-color:#FFFFFF;border:1px solid #E2E8F0;border-radius:12px;">
                <tr><td align="center" style="padding:24px 16px;background-color:{{ $school->primary_color }};color:{{ $primaryForeground }};border-radius:12px 12px 0 0;">
                    @if ($logoUrl)
                        <img src="{{ $logoUrl }}" alt="{{ $school->name }}" width="160" style="display:block;width:auto;max-width:160px;max-height:70px;height:auto;margin:0 auto 12px;border:0;">
                    @endif
                    <p style="margin:0;font-size:24px;line-height:1.3;font-weight:bold;overflow-wrap:anywhere;">{{ $school->name }}</p>
                </td></tr>
                <tr><td style="padding:24px 16px;font-size:18px;line-height:1.5;word-wrap:break-word;overflow-wrap:anywhere;">
                    <h1 style="margin:0 0 20px;color:{{ $brandInk }};font-size:26px;line-height:1.25;text-align:center;">{{ $title }}</h1>
                    @isset($greeting)<p style="margin:0 0 8px;font-weight:bold;">{{ $greeting }}</p>@endisset
                    <p style="margin:0 0 20px;">{{ $intro }}</p>
                    @if (!empty($courses))
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-bottom:20px;background-color:#EFF6FF;border-radius:10px;table-layout:fixed;">
                            <tr><td style="padding:16px;overflow-wrap:anywhere;"><strong style="color:{{ $brandInk }};">Cursos liberados</strong>
                                @foreach ($courses as $item)
                                    <p>{{ $item['course'] }} — {{ $item['plan'] }}</p>
                                @endforeach
                            </td></tr>
                        </table>
                    @elseif (isset($course))
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-bottom:20px;background-color:#EFF6FF;border-radius:10px;table-layout:fixed;">
                            <tr><td style="padding:16px;overflow-wrap:anywhere;"><strong style="color:{{ $brandInk }};">Seu curso: {{ $course }}</strong><br>Seu plano: {{ $plan }}</td></tr>
                        </table>
                    @endif
                    @isset($code)
                        <div style="padding:20px 8px;margin-bottom:20px;text-align:center;background-color:#EFF6FF;border-radius:10px;">
                            <span style="font-size:16px;">Seu código</span><br>
                            <strong style="font-size:36px;letter-spacing:4px;color:{{ $brandInk }};">{{ $code }}</strong>
                        </div>
                    @endisset
                    @isset($url)
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-bottom:24px;">
                            <tr><td align="center" bgcolor="{{ $school->cta_color }}" style="border-radius:8px;">
                                <a href="{{ $url }}" style="display:block;padding:16px 12px;border:1px solid {{ $school->cta_color }};border-radius:8px;background-color:{{ $school->cta_color }};color:{{ $ctaForeground }};font-size:18px;line-height:1.4;font-weight:bold;text-decoration:none;mso-padding-alt:16px;">{{ $action }}</a>
                            </td></tr>
                        </table>
                    @endisset
                    @isset($steps)
                        <h2 style="margin:0 0 16px;color:{{ $brandInk }};font-size:22px;line-height:1.3;">{{ $stepsTitle }}</h2>
                        <ol style="margin:0 0 20px;padding-left:28px;">
                            @foreach ($steps as $step)
                                <li style="padding-left:4px;margin-bottom:14px;">
                                    {{ $step }}
                                    @if ($loop->iteration === 2 && isset($password))
                                        <div style="margin-top:12px;padding:14px;background-color:#EFF6FF;border-radius:8px;overflow-wrap:anywhere;word-break:break-all;">
                                            Seu e-mail:<br><strong>{{ $email }}</strong><br>
                                            Sua senha temporária:<br><strong>{{ $password }}</strong>
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    @endisset
                    @if (!empty($warning))
                        <p style="margin:0 0 16px;padding:16px;background-color:#FFF7E6;border-radius:8px;"><strong>Atenção:</strong> {{ $warning }}</p>
                    @endif
                    @if (!empty($note))
                        <p style="margin:0 0 20px;padding:16px;background-color:#EFF6FF;border-radius:8px;">{{ $note }}</p>
                    @endif
                    @isset($url)
                        <p style="margin:0 0 24px;font-size:16px;">Se o botão não abrir, use este link:<br><a href="{{ $url }}" style="color:{{ $brandInk }};word-break:break-all;">{{ $url }}</a></p>
                    @endisset
                    @if ($helpUrl)
                        <div style="border-top:1px solid #E2E8F0;padding-top:20px;text-align:center;">
                            <h2 style="margin:0 0 8px;color:{{ $brandInk }};font-size:22px;">{{ $helpTitle }}</h2>
                            <p style="margin:0 0 16px;">Toque abaixo para falar com a nossa equipe.</p>
                            <a href="{{ $helpUrl }}" style="display:block;padding:14px 10px;border:2px solid {{ $brandInk }};border-radius:8px;color:{{ $brandInk }};font-size:17px;line-height:1.5;font-weight:bold;text-decoration:none;">PEDIR AJUDA PELO WHATSAPP</a>
                        </div>
                    @endif
                </td></tr>
                <tr><td align="center" style="padding:16px;background-color:#F5F7FA;color:#475569;font-size:16px;line-height:1.5;">{{ $school->name }} — {{ $footer }}.</td></tr>
            </table>
            <!--[if mso]></td></tr></table><![endif]-->
        </td></tr>
    </table>
</body>
</html>
