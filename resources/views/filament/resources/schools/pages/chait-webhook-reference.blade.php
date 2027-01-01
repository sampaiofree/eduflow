@php
    $fields = [
        ['mensagem', 'string', 'Texto pronto para enviar pelo WhatsApp. Pode conter códigos ou senhas de uso pessoal.', 'Todos'],
        ['event', 'string', 'Tipo do evento; use para direcionar o fluxo no Chait.', 'Todos'],
        ['event_id', 'string', 'Identificador do evento.', 'Todos'],
        ['whatsapp', 'string', 'WhatsApp normalizado do destinatário. A amostra de mapeamento usa um telefone fictício.', 'Todos'],
        ['lead_id', 'number', 'Identificador do lead.', 'Inscrição gratuita'],
        ['course_url', 'string', 'Link público do curso no qual o lead se inscreveu.', 'Inscrição gratuita'],
        ['courses', 'array', 'Lista de cursos em compras agrupadas, com enrollment_id, course e plan em cada item.', 'Matrículas agrupadas'],
        ['code', 'string', 'Código de seis dígitos. Preserve os zeros à esquerda.', 'Recuperação, cadastro e perfil'],
        ['expires_in_minutes', 'number', 'Validade em minutos.', 'Recuperação, cadastro, perfil e créditos'],
        ['school', 'string', 'Nome da escola.', 'Inscrição gratuita, matrículas e créditos'],
        ['credits', 'number', 'Total de créditos, incluindo bônus.', 'Créditos aprovados'],
        ['bonus_credits', 'number', 'Quantidade de créditos de bônus.', 'Créditos aprovados'],
        ['student_id', 'number', 'Identificador do aluno.', 'As duas matrículas'],
        ['name', 'string', 'Nome do destinatário.', 'Inscrição gratuita, matrículas e créditos'],
        ['email', 'string ou null', 'E-mail do aluno; pode ser null quando não informado.', 'As duas matrículas'],
        ['course', 'string', 'Nome do curso.', 'Inscrição gratuita e matrículas'],
        ['plan', 'string', 'Nome do plano.', 'As duas matrículas'],
        ['login_url', 'string', 'Link de acesso ao portal do aluno.', 'As duas matrículas'],
        ['initial_password', 'string', 'Senha gerada na primeira matrícula manual. A troca é opcional.', 'Novo acesso manual'],
        ['temporary_password', 'string', 'Senha temporária de seis dígitos, válida por 24 horas. Preserve os zeros à esquerda.', 'Novo acesso automático ou reenvio com geração de senha'],
        ['recovery_url', 'string', 'Link para recuperar o acesso e definir uma senha pessoal.', 'Envio sem geração de senha'],
        ['access_instructions', 'string', 'Orientação de acesso ou ativação dos créditos.', 'Nova matrícula e créditos'],
    ];
    $descriptions = [
        'school.registration_code' => 'Após confirmar o e-mail, o responsável recebe o código de confirmação do WhatsApp.',
        'school.profile_code' => 'O responsável confirma o WhatsApp para editar o perfil ou cadastrar um novo número.',
        'school.credits_approved' => 'Pagamento aprovado pela escola oficial. O total de créditos inclui o bônus.',
        'lead.registered' => 'Lead realizou uma inscrição gratuita. Enviado somente após o formulário válido, uma vez por lead e curso.',
        'student.enrolled' => 'Na matrícula manual, a mensagem inclui a senha de acesso direto. A troca só é obrigatória quando o envio inclui uma senha temporária.',
        'student.enrollment_added' => 'Nova matrícula de aluno existente ou reenvio sem alteração da senha atual.',
        'student.password_reset' => 'Solicitação de código de recuperação.',
    ];
@endphp

<div class="min-w-0 space-y-6 text-sm text-gray-700 dark:text-gray-300">
    <section class="space-y-3" aria-labelledby="chait-mapping-heading">
        <h3 id="chait-mapping-heading" class="font-semibold text-gray-950 dark:text-white">Como mapear os campos</h3>
        <ol class="list-decimal space-y-2 ps-5">
            <li>Cole a URL do Chait no EduFlow e clique em <strong>Salvar webhook</strong>. O teste usa a URL salva.</li>
            <li>Coloque o webhook em modo <strong>Teste</strong> no Chait.</li>
            <li>Clique em <strong>Testar webhook</strong> no EduFlow.</li>
            <li>Crie um único fluxo no Chait. Mapeie <code>whatsapp</code> como destinatário e <code>mensagem</code> como texto da mensagem.</li>
            <li>Ative o webhook no Chait. Em <strong>Enviar WhatsApp de teste</strong>, informe o número e escolha um evento associado ao fluxo.</li>
        </ol>
        <p>O teste preenche a mensagem salva com dados fictícios. A página de venda de créditos também oferece um teste com campos de créditos. Mesmo usando <code>event: student.password_reset</code>, esse exemplo completo serve somente para mapeamento e não representa um evento real de recuperação. Nenhuma matrícula ou credencial de acesso é criada.</p>
        <p>O limite é de três testes por minuto por escola, mesmo com a integração desativada no EduFlow. Para mapear os campos, o Chait deve responder com HTTP 200 e <code>status: received</code>. Para um número real, HTTP 200 confirma o recebimento pelo webhook. Confira a entrega no celular.</p>
    </section>

    <section class="space-y-3" aria-labelledby="chait-events-heading">
        <h3 id="chait-events-heading" class="font-semibold text-gray-950 dark:text-white">Eventos reais</h3>
        <p>Todos os eventos já incluem o texto pronto. Use <code>event</code> apenas se quiser separar os fluxos.</p>
        @foreach ($descriptions as $event => $description)
            @php($payload = $samples[$event])
            <section class="min-w-0 space-y-3 rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                <h4 class="font-semibold text-gray-950 dark:text-white">{{ \App\Services\ChaitMessage::EVENTS[$event]['label'] }}</h4>
                <p>{{ count($payload) }} campos básicos</p>
                <p><code>{{ $event }}</code></p>
                <p>{{ $description }}</p>
                <details class="min-w-0 space-y-3">
                    <summary class="cursor-pointer font-medium">Ver campos disponíveis</summary>
                    <dl class="space-y-2">
                        @foreach ($fields as [$name, $type, $fieldDescription, $fieldEvents])
                            @if (array_key_exists($name, $payload))
                                <div><dt><code>{{ $name }}</code> — {{ $type }}</dt><dd>{{ $fieldDescription }}</dd></div>
                            @endif
                        @endforeach
                    </dl>
                    @if (str_starts_with($event, 'student.enroll'))
                        <p>Compras agrupadas também incluem <code>courses</code>: lista de objetos com <code>enrollment_id</code>, <code>course</code> e <code>plan</code>, além dos campos básicos.</p>
                    @endif
                    <pre class="overflow-x-auto rounded-lg bg-gray-50 p-4 text-xs text-gray-950 dark:bg-gray-800 dark:text-gray-100" tabindex="0"><code>{{ json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) }}</code></pre>
                </details>
            </section>
        @endforeach
        <p>Campos exclusivos de outros eventos estarão ausentes nos envios reais.</p>
    </section>

    <section class="min-w-0 space-y-3" aria-labelledby="chait-fields-heading">
        <h3 id="chait-fields-heading" class="font-semibold text-gray-950 dark:text-white">Legenda dos campos</h3>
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
