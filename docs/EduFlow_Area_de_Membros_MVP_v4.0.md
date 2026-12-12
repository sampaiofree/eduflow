# EduFlow — Área de membros

> **Revisão de implementação — 12/12/2026: Área de membros implementada.** Há guard student separado, login e recuperação por código, troca inicial de senha, Meus Cursos, união dos direitos por plano, mídia paga, matrícula manual/API, SMTP e Chait. Webhooks de múltiplas ofertas e reprocessamento também existem.
>
> A situação da seção 2 registra uma inspeção anterior e não o estado atual. Código local: app/Services/EnrollmentWriter.php, app/Services/CourseAccess.php e app/Http/Controllers/StudentAccessController.php. As propostas e critérios abaixo permanecem como histórico de requisitos; não são uma lista de trabalho ausente. Consulte a [especificação atual](produto/especificacao.md), o [painel](produto/painel-administrativo.md), a [arquitetura](tecnico/arquitetura.md) e as [pendências](pendencias.md). Esta revisão é estática, sem execução de testes ou validação de produção.

## Planejamento original preservado

## Anexo funcional e técnico v4.0 | MVP

**Data:** 08/12/2026  
**Projeto piloto:** CR Cursos  
**Destinatário:** desenvolvedor responsável pelo EduFlow  
**Base:** especificação v3.0, anexo administrativo v3.1, Design System v1.0 e inspeção parcial do repositório `sampaiofree/eduflow`, branch `main`.  
**Status:** decisões funcionais consolidadas na conversa de planejamento; detalhes de implementação indicados como propostas técnicas. Não houve alteração de código nem homologação da aplicação.

## 1. Objetivo e controle de escopo

Acrescentar uma área de membros ao EduFlow com o menor esforço possível, aproveitando a aplicação de conversão educacional já existente. A mesma página, o mesmo cadastro de curso, os mesmos conteúdos e os mesmos componentes visuais atendem visitantes e alunos. A diferença é determinada pela autenticação e pelos direitos de acesso, não por um segundo painel de estudos.

Este anexo substitui exclusivamente as restrições anteriores que impediam autenticação de alunos, matrícula, liberação de conteúdo pago e integração de matrícula. As demais decisões da plataforma pública, identidade multi-escola e administração permanecem válidas, respeitando as evoluções já implementadas no código.

**Entregar:** autenticação de aluno; matrícula manual e por API; conteúdos por plano; tela simples Meus Cursos; identificação de planos adquiridos; envio de acesso por e-mail e WhatsApp; configurações de integração por escola.

**Não entregar:** dashboard pedagógico, progresso individual, conclusão de aulas, avaliações, provas, emissão automática de certificados, hospedagem própria de vídeo, checkout interno, pedidos, gestão financeira, desconto de upgrade, cálculo de diferenças, integrações específicas com gateways ou automações de marketing adicionais. A compra permanece externa.

## 2. Situação verificada no código

A leitura foi feita no repositório, não em um banco de dados de produção. Os nomes abaixo foram encontrados na branch `main`.

| Componente | Situação encontrada | Alteração necessária |
|---|---|---|
| `leads` / `Lead` | Identidade por escola e `whatsapp_normalized`; índice único composto; model Eloquent sem autenticação | Reutilizar como identidade de aluno, acrescentar credenciais |
| `lead_course_interests` | Registra interesse/cadastro por curso | Preservar; não confundir com matrícula |
| `lead_access_tokens` / `CourseAccess` | Tokens de captação com escopo de escola/curso | Preservar acesso gratuito; nunca reconhecer como login pago |
| `contents` / `Content` | `access_level`: `public`, `registered`, `paid`; campo legado `is_free` sincronizado | Reutilizar níveis; associar conteúdos pagos a planos e permitir mídia paga |
| `plans` / `Plan` | Ofertas existentes e certificados associados | Reutilizar como direito de acesso; sem novo tipo de produto |
| `CourseRecordWriter` / `CoursePublishing` | Limpam URLs/arquivos de conteúdos pagos e restringem formato de apostilas | Revisar validações, persistência e publicação sem quebrar catálogo legado |
| `PublicCourseController` / `CourseData` | Renderização central de cursos, abas, ofertas, variantes e leitores | Acrescentar contexto de aluno/matrículas aos componentes existentes |
| `PublicAssetController` / `SchoolStorage` | Entrega de imagens e URLs do R2 por escola | Reutilizar o armazenamento atual e autorizar a mídia paga nas rotas do EduFlow |
| `config/auth.php` / `routes/web.php` | Guard administrativo `web`; rotas públicas de curso sem middleware de sessão | Criar guard de aluno e rotas de membros com sessão; preservar rotas públicas |
| `app/Filament/Resources/Leads`, `Schools`, `Courses` | Recursos administrativos existentes | Estender recursos e formulários, sem segundo painel administrativo |

O formato atual de apostila em imagens (`material_format = images`, `content_pages`) deve ser mantido. Não reintroduzir PDF tradicional ou reconstruir PDF.js como parte deste MVP. O campo `pdf_path` legado, por si só, não prova que a entrega de PDF está operacional.

## 3. Cadastro, autenticação e estados de acesso

### 3.1 Identidade única: aproveitar `leads`

Não criar tabela `students`. A mesma pessoa pode ser lead de captação e, após a primeira matrícula, tornar-se aluno autenticável. Manter um cadastro por escola e WhatsApp normalizado, aproveitando a restrição única já existente.

O formulário público atual permanece **exatamente como está**: nome e WhatsApp, sem e-mail, senha ou login obrigatório. O token existente continua liberando exclusivamente conteúdo gratuito após cadastro conforme as regras atuais do curso.

A matrícula paga acrescenta e-mail e credenciais quando ainda não existirem. O WhatsApp continua obrigatório, e o e-mail passa a ser obrigatório na ativação da conta paga. Não alterar consentimento de marketing por causa da matrícula.

### 3.2 Estados e autorização

| Estado | `public` | `registered` | `paid` |
|---|---|---|---|
| Visitante | Sim | Conforme regra pública atual do curso | Não |
| Lead com token de captação válido | Sim | Conforme regra atual de captação | Não |
| Aluno autenticado | Sim | Sim, no curso em que tem matrícula ativa; demais cursos seguem as regras de captação atuais | Somente se houver matrícula ativa em plano que contém o item |

O token de captação, mesmo quando aponta para um `lead_id` que possui matrícula, não é prova de identidade para acesso pago. O direito pago exige sessão autenticada com senha, escola correta e matrícula válida para o item. Não transformar automaticamente o cookie de captação em sessão de aluno. O login administrativo continua independente.

### 3.3 Login, senha e recuperação

Uma tela de login por escola, com logo e cores existentes, um campo **E-mail ou WhatsApp**, um campo **Senha**, botão Entrar e opção Esqueci minha senha. Usar a mesma senha para os dois identificadores; normalizar WhatsApp com a lógica já existente em `CourseAccess::whatsapp()` e e-mail de modo consistente. O código é exclusivo da recuperação de senha. O cadastro público permanece como está.

- Guard de sessão próprio para alunos, por exemplo `student`, com provider que usa `Lead` adaptado para autenticação. Guard administrativo `web` preservado. Model deve ocultar senha, token e dados secretos na serialização; atribuição de credenciais apenas por serviço autorizado.
- Login sempre delimitado pela escola obtida da rota. Verificar escopo da escola em toda rota de membro; não aceitar um usuário de outra escola só porque existe sessão.
- Usar hash de senha do Laravel, CSRF, regeneração de sessão após login, logout por POST, limitação de tentativas e mensagens que não revelem existência de conta.
- Novo aluno: gerar senha inicial aleatória criptograficamente segura. O primeiro login ativa a senha, que passa a valer para os próximos acessos. O aluno pode alterá-la em **Meus Cursos**, confirmando a senha atual. A troca invalida a senha anterior, o desafio de recuperação e as demais sessões do aluno. Compras posteriores preservam a senha.
- Recuperação exclusivamente por código numérico de seis dígitos. O aluno informa e-mail ou WhatsApp em **Esqueci minha senha** e recebe o mesmo código pelos canais habilitados da escola, e-mail e WhatsApp via Chait, com envio independente. Em **Redefinir senha**, o aluno informa o código e a nova senha. As mensagens contêm o código e sua validade, sem link de redefinição.
- Gerar o código de forma criptograficamente segura e guardar seu hash em um desafio vinculado à conta e à escola. O código é de uso único, expira em 10 minutos e perde a validade após cinco tentativas incorretas. A emissão de um novo código invalida o anterior. Limitar as solicitações, responder de forma genérica e consumir o desafio na mesma transação que altera a senha.
- Se o e-mail não estiver disponível ou a primeira comunicação falhar, permitir ação administrativa controlada de reemissão de acesso, invalidando a credencial temporária anterior, sem apagar matrículas. Não exibir senhas atuais ao administrador.

**Prazo para o primeiro login com a senha inicial** de 24 horas. Após esse prazo, uma senha inicial que ainda não foi usada exige recuperação ou reemissão. Campo `remember_token` somente se houver uso efetivo de login persistente.

### 3.4 Identificação na matrícula

Buscar por escola, e-mail normalizado e WhatsApp normalizado, dentro de uma transação. Se o cadastro encontrado possui apenas dados de captação, completar com os dados de compra quando a identificação for consistente. Se ambos apontarem para registros distintos ou divergirem dos identificadores já vinculados a uma conta ativada, rejeitar a operação para revisão administrativa; não fundir contas nem substituir contato ou senha automaticamente. A identidade fornecida pela integração deve vir de origem confiável, nunca de um formulário público que solicita matrícula.

A criação via API pode ocorrer mesmo quando nunca houve cadastro gratuito. Os campos obrigatórios legados `consent_recorded_at`, `notice_version`, `last_seen_at` e `commercial_contact_allowed` devem ser tratados explicitamente: não inventar aceite de termos ou consentimento comercial; manter contato comercial desabilitado sem autorização e adaptar nulabilidade/semântica dos metadados de captação quando não aplicáveis à criação por compra. Registrar a origem e os dados efetivamente recebidos; preservar o histórico de captação existente.

## 4. Modelagem mínima

Manter nomes de tabelas e campos em inglês, seguindo o código atual. **Duas novas tabelas de negócio:** `enrollments` e `content_plan`. A infraestrutura já existente de filas, cache, sessão e recuperação pode ser aproveitada; não criar cadastro paralelo de estudantes.

### 4.1 Alterações em `leads`

| Campo | Regra |
|---|---|
| `school_id`, `name`, `whatsapp_normalized` | Existentes; preservar |
| `email` | Novo, nullable para leads; obrigatório na ativação paga; normalizado; único por escola quando preenchido |
| `password` | Novo, nullable; hash, nunca texto puro |
| `must_change_password` | Booleano legado, com padrão `false`; marca a senha inicial que aguarda o primeiro login |
| `temporary_password_expires_at` | Nullable; prazo para o primeiro login com a senha inicial, limpo após a ativação |
| `password_reset_challenge` | Nullable; guarda identificador, hash do código, datas de emissão e expiração e contagem de tentativas |
| `remember_token` | Opcional, somente se utilizado |

Preservar `unique(school_id, whatsapp_normalized)` e adicionar `unique(school_id, email)`. Revisar dados legados antes de criar índices ou normalizar valores. Manter os campos de captação e atribuição existentes.

### 4.2 `enrollments` — nova

| Campo | Regra |
|---|---|
| `id` | Chave primária |
| `school_id` | FK escola; derivada da autorização, não confiada ao cliente |
| `lead_id` | FK `leads` |
| `course_id` | FK `courses` |
| `plan_id` | FK `plans`, obrigatório |
| `status` | `active` ou `revoked` |
| `source` | Origem estável, por exemplo `manual` ou identificador da integração externa |
| `external_reference` | Identificador estável da compra; obrigatório para API, nullable no cadastro manual |
| `revoked_at` | Nullable |
| `created_at`, `updated_at` | Timestamps |

Um aluno pode ter vários planos do mesmo curso e vários cursos da mesma escola. Os direitos são a união das matrículas ativas, sem hierarquia entre planos. Índices para consulta por escola, lead, curso, status e plano; unicidade de `(school_id, source, external_reference)` quando a referência estiver presente. Todas as relações devem pertencer à mesma escola e o plano ao curso escolhido. Utilizar FKs e validação transacional de consistência, com restrições compostas quando viáveis.

**Proposta técnica:** uma matrícula por compra externa (inclusive se ocorrer recompra do mesmo plano com outra referência). Isso possibilita revogar uma compra sem retirar direitos concedidos por outra. No cadastro manual, impedir concessões ativas manuais duplicadas para o mesmo aluno/curso/plano. Não criar tabela de pedidos ou guardar preço, cartão ou informação financeira para esse propósito. Referências revogadas não devem reativar por reenvio atrasado da mesma compra.

### 4.3 `content_plan` — nova

| Campo | Regra |
|---|---|
| `school_id` | FK escola |
| `course_id` | FK curso |
| `content_id` | FK conteúdo |
| `plan_id` | FK plano |

Chave única composta `(content_id, plan_id)`. Ambos os registros devem pertencer ao mesmo curso/escola. Relações Eloquent `Content::plans()` e `Plan::contents()`, seguindo o padrão existente `certificate_plan`.

### 4.4 Relações

```mermaid
erDiagram
    SCHOOLS ||--o{ LEADS : possui
    SCHOOLS ||--o{ COURSES : possui
    COURSES ||--o{ PLANS : oferece
    COURSES ||--o{ CONTENTS : contem
    LEADS ||--o{ ENROLLMENTS : recebe
    COURSES ||--o{ ENROLLMENTS : vincula
    PLANS ||--o{ ENROLLMENTS : concede
    CONTENTS ||--o{ CONTENT_PLAN : associa
    PLANS ||--o{ CONTENT_PLAN : libera
```

## 5. Conteúdos, planos e direitos

### 5.1 Cadastro administrativo

No formulário de apostila ou videoaula, manter as opções já existentes: Público (`public`), Após cadastro (`registered`) e Pago (`paid`). Ao selecionar Pago, mostrar campo de seleção múltipla **Planos que liberam este conteúdo**, limitado aos planos do mesmo curso, e permitir cadastrar a mídia utilizando os formulários e armazenamento atuais.

Um conteúdo pode integrar vários planos. Não deduzir automaticamente direitos por preço, posição, nome ou plano recomendado. Exemplo: uma aula de fundamentos pode pertencer aos três planos; uma aula avançada, somente ao Profissional e Completo. O plano mais caro não inclui automaticamente os conteúdos de outro: o administrador define as associações.

Preservar a importação de títulos pagos sem mídia como prévias comerciais, caso já utilizada. Para efetivamente liberar um conteúdo, é necessário que exista mídia válida, conteúdo publicado e associação ao plano. Item legado sem associação ou sem mídia não libera acesso e deve receber aviso administrativo. Não apagar títulos, não atribuir todos os conteúdos a todos os planos e não alterar automaticamente direitos comerciais durante a migração. Antes de matricular alunos em um plano, revisar a entrega correspondente e alertar sobre itens incompletos; não vender novamente uma entrega indisponível como se estivesse pronta. Conteúdo não disponível temporariamente deve mostrar orientação clara, não oferecer recompra de um plano já adquirido.

### 5.2 Regra central de acesso

Reutilizar `CourseAccess` (ou extrair serviço equivalente de autorização). Todas as telas, assets, fragmentos e player devem consumir uma única decisão de acesso. Para `paid`, validar:

1. Escola ativa, curso permitido e conteúdo publicado do mesmo curso/escola.
2. Sessão de aluno autenticado para aquela escola.
3. Existe matrícula ativa do aluno no curso com `plan_id` associado ao conteúdo em `content_plan`.
4. Mídia disponível e válida para entrega.

Separar direito de acesso de disponibilidade de mídia, para não confundir item indisponível com item não adquirido. Consultar matrículas e relações em lote na listagem; evitar N+1. Não confiar em `is_free`, `lead_id` de cookie, parâmetros do cliente ou cadeados de interface como autorização. Manter `access_level` como fonte de verdade para o nível de acesso e preservar a sincronização do campo legado.

### 5.3 Entrega e autorização da mídia paga

Manter a lógica atual do R2 e a configuração de armazenamento por escola. A autorização de mídia paga aplica-se às rotas do EduFlow.

- Manter apostilas visuais e player existentes. Permitir mídia paga no writer, formulário, importação/edição pertinente e validação de publicação.
- Servir páginas pagas pelo endpoint autenticado do EduFlow, que revalida a matrícula e a versão a cada requisição, inclusive nas variantes de leitura e detalhe. As URLs geradas pelo leitor para essas páginas apontam para o EduFlow.
- Usar `Cache-Control: private, no-store` na entrega de mídia paga pelo EduFlow. A revogação e a mudança de conteúdo público para pago passam a valer nas novas requisições às rotas da aplicação.
- O acesso direto aos objetos continua determinado pela configuração vigente do bucket. Se o bucket estiver público, a autorização do EduFlow se limita às requisições que passam pela aplicação. URLs de origem já distribuídas seguem sujeitas à configuração do armazenamento e do cache.
- Não enviar link ou embed de vídeo pago ao navegador de usuário não autorizado. YouTube não listado e links compartilháveis não oferecem proteção integral contra redistribuição; usar as restrições do provedor quando disponíveis. Não prometer DRM.
- Atualizar prévias administrativas e duplicação de cursos para remapear `content_plan` e mídias com segurança; não copiar alunos, matrículas ou credenciais. Não permitir acesso a rascunho por aluno.

## 6. Experiência do aluno

### 6.1 Meus Cursos

Após o login, abrir **Meus Cursos**. A tela mostra a identidade da escola e lista os cursos publicados com matrícula ativa, um item por curso, com o nome e a ação **Acessar curso**. Quando há um único curso disponível, a lista exibe esse curso. Quando nenhum curso está disponível, a tela mostra o estado vazio. Dentro do curso, oferecer retorno a **Meus Cursos** e saída da conta.

### 6.2 Mesmo ambiente de estudos

Reutilizar componentes existentes de apostilas, módulos, aulas, player, certificados, planos e navegação. Não criar outro catálogo nem duplicar templates. Ao acessar pela área de membros, abrir diretamente o ambiente de estudo, sem página de apresentação comercial, formulário de captação ou avisos para se cadastrar. Preservar apresentação e fluxo comercial para visitantes.

| Elemento | Visitante/lead | Aluno com matrícula ativa no curso |
|---|---|---|
| Acesso a mídia | Regras de captação existentes | Regras de matrícula |
| Conteúdo pago não adquirido | Cadeado | Cadeado, continua visível |
| Clique em conteúdo pago não adquirido | Planos, quando ofertas disponíveis | Planos, com opção de adquirir outros planos |
| Aba Planos | Página pública, acessível sem cadastro mesmo sem planos ativos | Disponível; marcar todos os planos adquiridos |
| Barra comercial fixa | Regra atual | Oculta |
| Formulário/avisos de cadastro | Regra atual | Ocultos |
| Certificados | Modelos e ofertas existentes | Reutilizar modelos e requisitos; sem emissão automática |
| Rastreamento | Preservar regras de consentimento | Não contar consumo de estudo como visita comercial; cliques reais em checkout de outros planos podem ser registrados como upgrade, respeitando consentimento |

A página **Planos** de um curso publicado em uma escola ativa permanece pública em qualquer configuração de captação. Sem ofertas ativas, abre normalmente e informa **“Este curso ainda não tem planos disponíveis.”** As rotas de checkout de planos ativos com URL válida encaminham qualquer visitante à compra, independentemente de cadastro. A opção **Após cadastro** continua controlando a exibição das ofertas nos pontos da vitrine que seguem essa configuração.

O plano adquirido deve apresentar rótulo **Adquirido** ou equivalente e não oferecer botão de compra daquele mesmo plano. Demais planos ativos continuam compráveis com o checkout e preço já cadastrados. Não criar desconto, saldo, crédito, hierarquia ou URL de upgrade específica. Não obrigar compra por preço maior: o aluno pode adquirir qualquer plano ativo que ainda não possui. Se todos estiverem adquiridos, manter identificação e remover CTAs de recompra.

Certificados continuam modelos de certificação, não documentos emitidos. Pode-se identificar benefícios contemplados por planos adquiridos, mas não declarar conclusão ou certificação emitida. Preservar requisitos existentes e atualizar as mensagens de entrega externa quando o conteúdo efetivamente for entregue pelo EduFlow.

**Proposta de ciclo de vida:** inativar um plano comercial retira sua oferta de novas compras, sem revogar direitos já concedidos; exibir plano inativo adquirido quando relevante, sem CTA. Impedir exclusão física de plano/curso com matrículas vinculadas; alertar sobre alteração de associações que remove direitos existentes. A revogação é explícita na matrícula. Cursos/escolas despublicados/inativos continuam inacessíveis por segurança; a operação deve preservar cursos vendidos publicados ou revisar essa regra antes de despublicar. Não criar versionamento de benefícios no MVP.

### 6.3 Rotas e sessões

Rotas sugeridas (nomes adaptáveis ao código):

```text
GET  /{school}/login
POST /{school}/login
POST /{school}/logout
GET  /{school}/esqueci-minha-senha
POST /{school}/esqueci-minha-senha
GET  /{school}/redefinir-senha
POST /{school}/redefinir-senha
GET  /{school}/alterar-senha
POST /{school}/alterar-senha
GET  /{school}/meus-cursos
GET  /{school}/meus-cursos/{course}/{tab?}/{content?}
GET  /{school}/meus-cursos/{course}/apostilas/{content}/paginas/{page}
```

Rotas ilustrativas, não obrigação de criar controllers ou templates duplicados. Recomenda-se separar as rotas autenticadas das rotas públicas existentes (atualmente sem `StartSession`), reaproveitando `renderCourse`, dados e views. Registrar rotas reservadas antes das genéricas e impedir colisão de slugs `login`, `logout`, `meus-cursos` e demais prefixos internos. Garantir que links, retorno, player, fragmentos e checkout preservem o contexto autenticado. Rotas de estudo exigem sessão e matrícula ativa; rotas públicas continuam com seus tokens de captação e sem exigir login. O aluno logado que chega por URL pública pode receber um atalho/redirecionamento para o ambiente de estudo, mas isso não pode transformar cookie de captação em autenticação paga nem exigir sessão de todos os visitantes. Não alterar performance do caminho público sem necessidade.

## 7. Administração de matrículas

Aproveitar o recurso existente de Leads, acrescentando uma seção ou relação **Matrículas** no detalhe do contato, com curso, plano, status, origem e data. Pode ser acessível pela mesma listagem de leads/alunos, sem criar dashboard. Ação de matrícula manual: localizar/criar contato, exigir nome, e-mail, WhatsApp, selecionar curso e plano da escola e confirmar. Usar o mesmo serviço de matrícula da API. Ação Revogar acesso, com confirmação; reativação manual controlada e auditável. Ação Reemitir acesso para credencial temporária perdida/expirada, quando necessário.

Não permitir que administrador de uma escola veja ou altere alunos, matrículas, integrações ou conteúdos de outra. Não aceitar o `school_id` enviado pelo navegador como autorização. Não remover leads com matrículas por rotinas antigas de exclusão em lote; revisar as ações de exclusão e retenção, preservar integridade e atender solicitações legítimas de privacidade por procedimento controlado.

## 8. API de matrícula

Integração genérica para ser chamada pela plataforma de pagamento ou automação confiável quando houver compra confirmada. Não pressupor que todo gateway consegue enviar exatamente o JSON do EduFlow; se necessário, um adaptador externo transforma o evento em chamada à API. Nenhum adaptador específico está incluído neste MVP.

### 8.1 Contrato proposto

```http
POST /api/v1/enrollments
Authorization: Bearer <TOKEN_DA_ESCOLA>
Content-Type: application/json
```

```json
{
  "name": "Maria Silva",
  "email": "maria@example.com",
  "whatsapp": "5527999999999",
  "course_id": 12,
  "plan_id": 3,
  "source": "plataforma_pagamento",
  "external_reference": "VENDA-123456"
}
```

Campos de exemplo, não dados reais. `source` identifica a integração dentro da escola; deve ser estável e validado. `external_reference` deve identificar univocamente a compra ou item de compra daquela origem, não um evento aleatório a cada tentativa. A escola é resolvida pelo token, nunca pelo corpo da requisição. Token de entrada de alta entropia, escopo por escola, armazenado como hash, rotacionável e revogável no painel. A API não retorna senha nem dados secretos.

Resposta ilustrativa de criação (`201`):

```json
{
  "enrollment_id": 501,
  "lead_id": 123,
  "status": "active",
  "created": true
}
```

Repetição idêntica retorna o mesmo registro (`200`, `created: false`), sem novo envio de senha ou criação de matrícula. Se os dados de identificação, curso ou plano forem incompatíveis com a referência já utilizada, retornar conflito (`409`); dados inválidos (`422`), token inválido (`401`), recursos fora do escopo (`404` ou erro genérico sem vazamento), limite de chamadas (`429`). Não liberar acesso com compra pendente ou recusada. A origem autenticada é responsável por chamar apenas após confirmação real. Não registrar `Purchase` como evento inferido de clique.

### 8.2 Revogação

Disponibilizar ação de revogação manual desde o MVP. Para permitir que a integração também revogue em reembolso/cancelamento, propõe-se endpoint idempotente simples (mesmo token e escopo):

```http
POST /api/v1/enrollments/revoke
```

```json
{
  "source": "plataforma_pagamento",
  "external_reference": "VENDA-123456"
}
```

Revogar somente a matrícula correspondente. Outras matrículas permanecem válidas. Repetição é segura; não reativar automaticamente a mesma referência. Se cancelamento chegar antes da criação, retornar conflito/registro não encontrado e exigir reconciliação pela integração externa; não considerar esse cancelamento processado com sucesso. A operação deve reenviar ou conciliar eventos fora de ordem. Não criar sistema de estados de pagamento.

### 8.3 Processamento

Validar token, escola, curso/plano, origem, referência, e-mail e telefone. Usar transação, índice único e tratamento de concorrência; localizar/criar lead e matrícula, preparar credencial inicial somente se a conta ainda não tiver senha; confirmar transação; acionar notificações. Reenvio simultâneo não pode gerar credenciais diferentes nem duplicar matrícula. Falhas de identificação não podem conceder acesso parcialmente.

## 9. Integrações por escola

No painel administrativo existente, criar guia/seção **Integrações**, no contexto da escola selecionada. Duas configurações de comunicação e uma configuração mínima para a API de matrícula. Não criar painel ou tabela de integrações genérico. Armazenar os campos na tabela `schools` (ou reaproveitar mecanismo equivalente existente sem aumentar o número de entidades de negócio).

### 9.1 Integração de e-mail

| Campo proposto | Finalidade |
|---|---|
| `smtp_enabled` | Ativar envio |
| `smtp_host` | Servidor SMTP |
| `smtp_port` | Porta |
| `smtp_username` | Usuário |
| `smtp_password` | Segredo criptografado |
| `smtp_encryption` | Segurança do transporte, compatível com a versão do mailer |
| `mail_from_address` | E-mail remetente |
| `mail_from_name` | Nome do remetente |

Ação **Enviar e-mail de teste** para destinatário informado pelo administrador. Conexão TLS validada; não desabilitar verificação de certificado. Instanciar transport/mailer por escola ou garantir restauração segura de contexto em workers persistentes; não sobrescrever configuração SMTP global de modo que outra escola receba mensagens com credenciais erradas.

### 9.2 Integração com Chat

| Campo proposto | Finalidade |
|---|---|
| `chat_enabled` | Ativar envio |
| `chat_webhook_url` | URL HTTPS do webhook da plataforma Chat |
| `chat_webhook_token` | Token opcional de autenticação, criptografado |

Ação **Testar integração**, com evento de teste e dados fictícios, sem senha real. O EduFlow envia JSON ao webhook; o Chat recebe e monta/dispara a mensagem de WhatsApp. Não integrar diretamente WhatsApp nem criar editor de mensagens/fluxos no EduFlow.

Validar destino HTTPS autorizado. Impedir SSRF (rede privada, loopback, metadata, resolução DNS insegura, redirecionamentos não autorizados) tanto no webhook quanto em conexões SMTP configuráveis. Usar timeout, limitar tamanho de resposta, restringir permissões e ocultar segredos. Como o Chat é plataforma própria, preferir uma allowlist de domínios confiáveis. Token opcional conforme contrato real do Chat; se a URL contém segredo, tratá-la também como credencial.

### 9.3 API de matrícula

Campo `enrollment_api_token_hash` ou mecanismo equivalente; ações Gerar/Rotacionar e Revogar token. Exibir token em texto somente na geração, para configuração na origem externa; não recuperá-lo depois. Sem escopos complexos ou credenciais distintas por produto no MVP.

## 10. Comunicação pós-matrícula

### 10.1 Regra aprovada

| Situação | E-mail | WhatsApp (via Chat) |
|---|---|---|
| Primeira matrícula de conta sem senha, inclusive lead já captado | Dados de acesso, senha temporária e link | Mesmos dados de acesso e mesma senha temporária |
| Nova matrícula de aluno que já possui senha | Confirmação de curso/plano e link, sem senha | Confirmação de curso/plano e link, sem senha |
| Reenvio duplicado da mesma compra | Não enviar de novo | Não enviar de novo |

Disparar os dois canais independentemente, após confirmação da transação, usando as configurações da escola. Não esperar que um canal finalize para iniciar o outro. Falha em um canal não deve impedir outro nem desfazer matrícula. Quando integração estiver desativada ou incompleta, registrar falha/aviso administrativo e permitir correção e reenvio controlado. Antes de operar em produção, testar ambos os canais. Aluno que comprou novamente nunca tem senha atual substituída automaticamente, mesmo se houver senha temporária pendente; usar recuperação ou reemissão explícita se necessária.

### 10.2 Payload sugerido para o Chat

Primeira matrícula:

```json
{
  "event": "student.enrolled",
  "event_id": "identificador-estavel-da-notificacao",
  "school": "CR Cursos",
  "student_id": 123,
  "name": "Maria Silva",
  "email": "maria@example.com",
  "whatsapp": "5527999999999",
  "course": "Auxiliar Administrativo",
  "plan": "Profissional",
  "temporary_password": "SENHA_TEMPORARIA_GERADA",
  "login_url": "https://exemplo.com/cr-cursos/login"
}
```

`student_id` representa o `leads.id`, não uma tabela nova. Para aluno existente, enviar `event: "student.enrollment_added"`, omitir `temporary_password` e manter demais dados necessários. `event_id` estável por notificação/canal permite deduplicação no Chat, inclusive em caso de timeout. Campos, autenticação e formato de resposta precisam ser conferidos com o webhook real; não foram inspecionados nesta revisão.

### 10.3 Execução e segurança

Usar filas existentes do Laravel, jobs após commit, retries limitados, backoff e monitoramento padrão, sem criar painel de automação. A mesma senha inicial é gerada uma única vez; nunca tentar recuperar senha do hash para enviar. Caso precise atravessar a fila, proteger payload com criptografia de job e acesso restrito; não guardar texto puro em tabela, logs, jobs, `failed_jobs`, traces ou histórico permanente do Chat. Redigir segredos em erros e desabilitar logs de corpos sensíveis. O Chat deve evitar persistência desnecessária da senha. Encerrar o envio da senha inicial após o primeiro login, a troca ou o vencimento do prazo. A reemissão explícita gera nova credencial e invalida a anterior.

O envio de senha por dois canais expõe a credencial a caixas de entrada e ao histórico de mensagens. Aplicar o prazo de 24 horas para o primeiro uso, transporte seguro e proteção contra persistência da senha em texto puro.

Deduplicar notificações com chave estável por matrícula/canal usando infraestrutura existente e processamento idempotente. Não prometer entrega exatamente uma vez: SMTP não garante deduplicação quando há timeout após aceitação. O Chat deve respeitar o `event_id`. Se a fila falhar entre confirmação da matrícula e agendamento do envio, a operação deve identificar a falha e permitir reemissão manual segura; não depender de nova compra. Não criar outbox ou orquestrador complexo neste MVP, salvo impossibilidade de recuperação confiável com a infraestrutura atual.

## 11. Sequência de implementação proposta ao DEV

| Entrega | Escopo mínimo |
|---|---|
| 1. Banco e autorização | Migrations aditivas, `Lead` autenticável, relações `enrollments` e `content_plan`, guard de aluno, serviço de direitos |
| 2. Cadastro e mídia | Seleção múltipla de planos, mídia paga por rota autenticada com o R2 atual, ajustes em writer/publicação/assets/duplicação |
| 3. Matrícula e integrações | Serviço comum manual/API, token por escola, guia Integrações, SMTP, Chat e notificações em fila |
| 4. Experiência | Login, primeiro acesso, recuperação, Meus Cursos e adaptação das views de estudo/planos |
| 5. Homologação | Regressão da captação, isolamento, compra duplicada, falhas de comunicação, revogação e acesso direto a mídia |

Ordem técnica sugerida, não estimativa de prazo. Preservar dados existentes; não editar migrations históricas já executadas. Revisar código atual antes de implementar, especialmente services de autorização, writer, publicações, R2 e recursos Filament. Nenhuma credencial real deve entrar no repositório.

## 12. Critérios de aceite

| ID | Cenário | Resultado esperado |
|---|---|---|
| M01 | Visitante informa somente nome e WhatsApp | Captação e desbloqueio gratuito funcionam como antes, sem senha/e-mail |
| M02 | Lead captado compra pela API | Mesmo `lead_id`, dados complementados, matrícula e senha inicial criadas |
| M03 | Compra sem lead anterior | Lead e matrícula criados sem inventar consentimento comercial |
| M04 | E-mail e WhatsApp apontam para contas distintas | Conflito; nenhuma fusão ou liberação indevida |
| M05 | Mesmo WhatsApp/e-mail em escolas diferentes | Contas e credenciais isoladas por escola |
| M06 | Login com e-mail ou WhatsApp | Ambos autenticam a mesma conta na escola correta; sessão administrativa separada |
| M07 | Primeiro acesso com senha inicial | Acesso liberado após login dentro do prazo; a senha continua válida até troca voluntária ou recuperação |
| M08 | Recuperação de senha | Mesmo código de uso único nos canais habilitados da escola, válido por 10 minutos e até cinco tentativas incorretas; mensagens sem link de redefinição e solicitação sem enumeração de contas |
| M09 | Matrícula manual ou via API | Mesmo serviço e regras de negócio |
| M10 | Compra repetida/concorrente com mesma referência | Uma matrícula, sem regenerar senha ou duplicar notificações intencionalmente |
| M11 | API token de escola A usa curso/plano de B | Negado sem vazamento; nenhum registro parcial |
| M12 | Lead gratuito tem cookie válido e matrícula paga em seu cadastro | Cookie não libera mídia paga sem sessão autenticada |
| M13 | Aluno compra Básico | Apenas itens dos planos adquiridos desbloqueados; outros visíveis com cadeado |
| M14 | Compra posterior de outro plano | União de direitos, ambas as ofertas marcadas como adquiridas; senha preservada |
| M15 | Aluno tenta acessar diretamente URL de mídia sem direito | Negado no servidor, inclusive imagens, detalhe e vídeo |
| M16 | Leitor de apostila paga | URLs das páginas e variantes apontam para o EduFlow, com resposta privada e sem cache compartilhado |
| M17 | Revogação de uma compra/plano | Retira apenas direitos não cobertos por outras matrículas ativas |
| M18 | Reenvio atrasado de compra revogada | Não reativa matrícula automaticamente |
| M19 | Login com um, vários ou nenhum curso disponível | Abre Meus Cursos com um item por curso disponível ou com o estado vazio |
| M20 | Aluno no curso matriculado | Sem barra comercial/captação; aba Planos e cadeados permanecem; preço e checkout atuais |
| M21 | Plano inativo previamente comprado | Mantém direitos existentes, não oferece nova compra |
| M22 | Plano/conteúdo de outro curso na associação | Validação impede vínculo incorreto |
| M23 | Primeira matrícula | Mesmo acesso temporário enviado via SMTP e Chat da escola; sem senha em logs |
| M24 | Nova matrícula de aluno existente | Ambos os canais confirmam matrícula sem enviar ou alterar senha |
| M25 | SMTP falha e Chat funciona, ou inverso | Matrícula preservada e outro canal processado; falha recuperável |
| M26 | Duas escolas com SMTP/Chat distintos | Jobs não compartilham credenciais ou destinatários incorretamente |
| M27 | Webhook/SMTP aponta para endereço não autorizado | Bloqueado pela validação de destino; segredo não exposto |
| M28 | Administrador restrito tenta editar matrícula/integração de outra escola | Negado por policy/escopo, inclusive ação direta por ID |
| M29 | Curso duplicado | Associações de planos/conteúdos remapeadas; nenhum aluno, matrícula ou segredo copiado |
| M30 | Curso legado com títulos pagos sem mídia | Vitrine preservada; nenhum direito implícito; aviso para completar entrega |
| M31 | Conteúdo público convertido em pago | As rotas do EduFlow passam a exigir matrícula ativa em plano vinculado para servir a mídia |
| M32 | Fluxo público e vendas existentes | Planos abre sem cadastro e mostra uma mensagem quando não há ofertas ativas; checkout válido de plano ativo abre sem cadastro. Preservar variantes, registro, navegação e eventos comerciais |

Executar testes automatizados de autorização, idempotência e isolamento; homologar manualmente em celulares e navegador interno de mensagens, com R2 e as duas integrações de comunicação reais.

## 13. Decisões técnicas propostas e pendências

As decisões abaixo detalham requisitos aprovados, mas não foram expressamente escolhidas pelo responsável: formato dos endpoints/payloads, estratégia de sessão em rotas separadas, matrícula por referência de compra, inativação comercial sem perda de direitos e tratamento de cancelamento fora de ordem. Podem ser ajustadas pelo desenvolvedor desde que preservem segurança, escopo mínimo e comportamento aprovado.

Pendências de validação: contrato da plataforma de pagamento, payload/autenticação do Chat, credenciais e conectividade SMTP por escola, entrega pelas rotas do EduFlow com o R2 configurado, proteção no provedor de vídeo, estado do banco de produção, permissões administrativas existentes e cobertura de testes. A homologação do ambiente é uma etapa separada desta especificação.

## 14. Referências do repositório consultadas

- [Repositório EduFlow — main](https://github.com/sampaiofree/eduflow/tree/main)
- [Migration de captação](https://github.com/sampaiofree/eduflow/blob/main/database/migrations/2026_11_30_100651_add_course_capture.php)
- [Migration de apresentações](https://github.com/sampaiofree/eduflow/blob/main/database/migrations/2026_12_06_123521_add_course_presentations.php)
- [Model Lead](https://github.com/sampaiofree/eduflow/blob/main/app/Models/Lead.php), [Content](https://github.com/sampaiofree/eduflow/blob/main/app/Models/Content.php), [Plan](https://github.com/sampaiofree/eduflow/blob/main/app/Models/Plan.php), [School](https://github.com/sampaiofree/eduflow/blob/main/app/Models/School.php)
- [CourseAccess](https://github.com/sampaiofree/eduflow/blob/main/app/Services/CourseAccess.php), [CourseData](https://github.com/sampaiofree/eduflow/blob/main/app/Services/CourseData.php), [CourseRecordWriter](https://github.com/sampaiofree/eduflow/blob/main/app/Services/CourseRecordWriter.php), [CoursePublishing](https://github.com/sampaiofree/eduflow/blob/main/app/Services/CoursePublishing.php), [CourseDuplication](https://github.com/sampaiofree/eduflow/blob/main/app/Services/CourseDuplication.php)
- [PublicRegistrationController](https://github.com/sampaiofree/eduflow/blob/main/app/Http/Controllers/PublicRegistrationController.php), [PublicCourseController](https://github.com/sampaiofree/eduflow/blob/main/app/Http/Controllers/PublicCourseController.php), [PublicAssetController](https://github.com/sampaiofree/eduflow/blob/main/app/Http/Controllers/PublicAssetController.php)
- [SchoolStorage](https://github.com/sampaiofree/eduflow/blob/main/app/Services/SchoolStorage.php), [SchoolStorageSetting](https://github.com/sampaiofree/eduflow/blob/main/app/Models/SchoolStorageSetting.php), [MaterialPages](https://github.com/sampaiofree/eduflow/blob/main/app/Services/MaterialPages.php)
- [Rotas web](https://github.com/sampaiofree/eduflow/blob/main/routes/web.php), [Configuração de autenticação](https://github.com/sampaiofree/eduflow/blob/main/config/auth.php)

**Regra final:** o EduFlow continua sendo uma plataforma única de conversão e entrega. Não recriar estrutura pedagógica. O núcleo da evolução é aproveitar `leads`, acrescentar matrículas e vínculos conteúdo–plano, autenticar o aluno, proteger a mídia e reutilizar as telas existentes.
