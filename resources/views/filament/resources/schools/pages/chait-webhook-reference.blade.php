@php
    $fields = [
        ['event', 'string', 'Tipo do evento; use para direcionar o fluxo no Chait.', 'Todos'],
        ['event_id', 'string', 'Identificador do evento.', 'Todos'],
        ['whatsapp', 'string', 'WhatsApp normalizado do aluno; no teste, o valor é fictício.', 'Todos'],
        ['code', 'string', 'Código de recuperação de senha. Preserve os zeros à esquerda.', 'Recuperação'],
        ['expires_in_minutes', 'number', 'Validade do código de recuperação, em minutos: 10.', 'Recuperação'],
        ['school', 'string', 'Nome da escola.', 'As duas matrículas'],
        ['student_id', 'number', 'Identificador do aluno.', 'As duas matrículas'],
        ['name', 'string', 'Nome do aluno.', 'As duas matrículas'],
        ['email', 'string ou null', 'E-mail do aluno; pode ser null quando não informado.', 'As duas matrículas'],
        ['course', 'string', 'Nome do curso.', 'As duas matrículas'],
        ['plan', 'string', 'Nome do plano.', 'As duas matrículas'],
        ['login_url', 'string', 'Link de acesso ao portal do aluno.', 'As duas matrículas'],
        ['temporary_password', 'string', 'Senha temporária para o primeiro acesso.', 'Matrícula de novo aluno'],
    ];
@endphp

<div class="min-w-0 space-y-6 text-sm text-gray-700 dark:text-gray-300">
    <section class="space-y-3" aria-labelledby="chait-mapping-heading">
        <h3 id="chait-mapping-heading" class="font-semibold text-gray-950 dark:text-white">Como mapear os campos</h3>
        <ol class="list-decimal space-y-2 ps-5">
            <li>Cole a URL do Chait no EduFlow e clique em <strong>Salvar webhook</strong>. O teste usa a URL salva.</li>
            <li>Coloque o webhook em modo <strong>Teste</strong> no Chait.</li>
            <li>Clique em <strong>Testar webhook</strong> no EduFlow.</li>
            <li>Use a captura no Chait para mapear os 13 campos e configure condições pelo campo <code>event</code> para direcionar cada fluxo.</li>
        </ol>
        <p>O teste reúne todos os campos em um único envio com dados fictícios. Mesmo usando <code>event: student.password_reset</code>, esse exemplo completo serve somente para mapeamento e não representa um evento real de recuperação. Nenhuma matrícula ou credencial de acesso é criada.</p>
        <p>O teste pode ser enviado com a integração desativada. Há um limite de três testes por minuto por escola. O EduFlow confirma o teste quando o Chait responde com HTTP 200 e <code>status: received</code>.</p>
    </section>

    <section class="space-y-3" aria-labelledby="chait-events-heading">
        <h3 id="chait-events-heading" class="font-semibold text-gray-950 dark:text-white">Eventos reais</h3>
        <ul class="list-disc space-y-2 ps-5">
            <li><code>student.password_reset</code> — Recuperação de senha: 5 campos (<code>event</code>, <code>event_id</code>, <code>whatsapp</code>, <code>code</code> e <code>expires_in_minutes</code>).</li>
            <li><code>student.enrolled</code> — Matrícula de novo aluno: 11 campos (todos da legenda, exceto <code>code</code> e <code>expires_in_minutes</code>).</li>
            <li><code>student.enrollment_added</code> — Nova matrícula de aluno existente: 10 campos (os mesmos de <code>student.enrolled</code>, sem <code>temporary_password</code>, pois o aluno já possui credenciais).</li>
        </ul>
        <p>Campos exclusivos de outros eventos estarão ausentes nos envios reais. Configure cada mensagem usando apenas os campos do evento correspondente.</p>
    </section>

    <section class="min-w-0 space-y-3" aria-labelledby="chait-fields-heading">
        <h3 id="chait-fields-heading" class="font-semibold text-gray-950 dark:text-white">Legenda dos 13 campos</h3>
        <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700" role="region" aria-labelledby="chait-fields-heading" tabindex="0">
            <table class="w-full min-w-2xl text-start text-sm">
                <thead class="bg-gray-50 text-gray-950 dark:bg-gray-800 dark:text-white">
                    <tr>
                        <th scope="col" class="px-4 py-3 text-start font-semibold">Campo</th>
                        <th scope="col" class="px-4 py-3 text-start font-semibold">Tipo</th>
                        <th scope="col" class="px-4 py-3 text-start font-semibold">Descrição</th>
                        <th scope="col" class="px-4 py-3 text-start font-semibold">Eventos reais</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                    @foreach ($fields as [$name, $type, $description, $events])
                        <tr>
                            <th scope="row" class="px-4 py-3 text-start font-normal"><code>{{ $name }}</code></th>
                            <td class="whitespace-nowrap px-4 py-3">{{ $type }}</td>
                            <td class="px-4 py-3">{{ $description }}</td>
                            <td class="px-4 py-3">{{ $events }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="min-w-0 space-y-3" aria-labelledby="chait-example-heading">
        <h3 id="chait-example-heading" class="font-semibold text-gray-950 dark:text-white">Exemplo JSON do teste completo</h3>
        <p>Este é o payload enviado pelo botão de teste. O telefone, a senha e o link são fictícios.</p>
        <pre class="overflow-x-auto rounded-lg bg-gray-50 p-4 text-xs text-gray-950 dark:bg-gray-800 dark:text-gray-100" tabindex="0"><code>{{ json_encode($testPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) }}</code></pre>
    </section>
</div>
