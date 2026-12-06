# Arquitetura e interfaces atuais

**Revisão:** 30/11/2026. **Base:** código local, migrations, dependências instaladas e rotas registradas. [Índice](../README.md) · [Especificação](../produto/especificacao.md).

## 1. Stack e organização

Monólito Laravel com Blade, Tailwind, Alpine e módulos JavaScript, sem SPA separada. O painel é Filament; o frontend público usa templates próprios. MySQL é a configuração local padrão; testes PHP usam SQLite em memória. Cache, sessões e fila são configurados para banco no exemplo de ambiente. O locale é pt-BR e o fuso da aplicação é `America/Sao_Paulo`.

| Dependência | Versão encontrada | Fonte |
|---|---|---|
| PHP | Ambiente de projeto 8.5; requisito direto `^8.3` | [Composer](../../composer.json) e orientação do projeto. |
| Laravel | 13.44.1 | `composer show --direct`. |
| Filament | 5.12.0 | `composer show --direct`. |
| Flysystem AWS S3 | 3.35.3 | `composer show --direct`. |
| Pest / plugin Laravel | 5.3.7 / 5.0.1 | `composer show --direct`. |
| Pint | 1.32.3 | `composer show --direct`. |
| Vite / Tailwind | 8.4.0 / 4.3.5 | [Lockfile JS](../../package-lock.json). |
| Alpine / PDF.js | 3.17.5 / 6.5.438 | Lockfile JS. |
| Lucide / Inter | 1.83.0 / 5.3.0 | Lockfile JS. |
| Plyr | 3.7.8, carregado por CDN | [Player](../../resources/js/lesson-player.js), fora do lockfile npm. |

Use PHP 8.5 e Node 22.13+ compatível com os lockfiles para a operação descrita aqui. A lista registra o estado revisado, não fixa novas dependências. Consulte as versões instaladas antes de usar APIs.

| Camada | Responsabilidade |
|---|---|
| `app/Filament` | Recursos, formulários, ações, subpáginas e widgets administrativos. |
| `app/Http` | Rotas públicas, prévia, arquivos, cadastro, rastreamento e contexto administrativo. |
| `app/Models` e `app/Policies` | Entidades, relações, validações de modelo e autorização. |
| `app/Services` | Regras de gravação, publicação, importação, duplicação, acesso, rastreamento e mídias. |
| `resources/views/public` | Componentes e composição pública. |
| `resources/js` / `resources/css` | Leitores, navegação, cadastro, Pixel, imagens e estilos. |
| `database/migrations` / `database/seeders` | Evolução do schema e cadastros iniciais. |
| `tests/Feature` / `tests/JavaScript` | Cobertura de domínio, interfaces e lógica do navegador. |

## 2. Dados e serviços

A estrutura abaixo vem das migrations; não é uma declaração de que todas já rodaram em produção. Consulte [migrations](../../database/migrations) para colunas e índices completos.

| Entidade/tabela | Papel e relações principais |
|---|---|
| `users`, `school_user` | Administradores, status, superadmin e vínculo com escolas. |
| `schools` | Marca, contatos, avisos, padrões, Pixel/token e configuração de consentimento. |
| `school_storage_settings` | Configuração R2 única por escola, credenciais criptografadas, versão e validação. |
| `courses` | Produto, slug por escola, status, layouts, captação, textos, revisão comercial e referências de planos recomendado/barra. |
| `modules` | Grupo opcional por escola, curso e tipo de conteúdo. |
| `contents` | Apostila/aula, acesso, formato, versão, mídia, status e ordem. `is_free` permanece compatível com `access_level`; público e reservado são não pagos. |
| `content_pages` | Páginas WebP/miniaturas de apostila visual, dimensões, nome original e ordem. FK composta vincula conteúdo e escola. |
| `certificates`, `certificate_plan` | Modelos de certificado, galeria, requisitos e associação com planos do mesmo curso. |
| `plans` | Preço em centavos, benefícios, checkout/entrega externos, status e ordem. |
| `content_imports` | Token de lote, hash de payload e quantidade para impedir repetição de importação. |
| `leads` | Nome/WhatsApp por escola, primeira origem, autorização comercial, versão do aviso e último acesso. |
| `lead_course_interests` | Interesse único por lead/curso, com atribuição. |
| `lead_access_tokens` | Hash do token de acesso, expiração e campo de revogação. |
| `analytics_events` | Evento deduplicado por escola/UUID, curso, hash de sessão, assunto, elegibilidade e origem. |

Não existem entidades de aluno, matrícula, pedido, pagamento ou certificado emitido. `recommended_plan_id` no curso é a fonte da recomendação, sem booleano duplicado em cada plano. `bar_plan_id` é independente; ausente/inativo usa primeiro plano ativo.

```mermaid
erDiagram
    USERS ||--o{ SCHOOL_USER : autoriza
    SCHOOLS ||--o{ SCHOOL_USER : vincula
    SCHOOLS ||--o| SCHOOL_STORAGE_SETTINGS : configura
    SCHOOLS ||--o{ COURSES : publica
    COURSES ||--o{ MODULES : agrupa
    COURSES ||--o{ CONTENTS : apresenta
    MODULES o|--o{ CONTENTS : organiza
    CONTENTS ||--o{ CONTENT_PAGES : contem
    COURSES ||--o{ CERTIFICATES : anuncia
    COURSES ||--o{ PLANS : oferece
    CERTIFICATES ||--o{ CERTIFICATE_PLAN : participa
    PLANS ||--o{ CERTIFICATE_PLAN : inclui
    SCHOOLS ||--o{ LEADS : capta
    LEADS ||--o{ LEAD_ACCESS_TOKENS : recebe
    LEADS ||--o{ LEAD_COURSE_INTERESTS : demonstra
    COURSES ||--o{ LEAD_COURSE_INTERESTS : desperta
    COURSES ||--o{ ANALYTICS_EVENTS : observa
```

| Serviços | Responsabilidade |
|---|---|
| `SchoolContext`, `AdministratorWriter` | Contexto autorizado, contas e preservação do último superadmin. |
| `CourseRecordWriter`, `CoursePublishing`, `CourseOrdering` | Validação/gravação, invariantes de publicação e ordenação por grupo. |
| `ContentImport`, `CourseDuplication` | Revisão e idempotência de importação; cópias independentes com remapeamento e compensação de arquivos. |
| `CourseAccess`, `CourseData` | Resolução pública, tokens, materiais/ofertas disponíveis e dados/abas para renderização. |
| `SchoolStorageSettings`, `SchoolStorage`, `CourseFiles` | Teste de R2, discos por escola, validação de caminhos/uploads e operação de mídia. |
| `MaterialPages`, `CourseImageEncoder`, `CoverVariants` | Páginas preparadas, WebP/miniaturas e variantes responsivas. |
| `VideoUrl`, `BrandColor`, `CourseTracking` | Provedores permitidos, cores derivadas, consentimento, eventos, UTMs e envio de Lead. |

Operações de mídia/gravação usam transações e serialização por escola. O banco não torna o R2 transacional; falhas têm compensação dos objetos já escritos e limpeza posterior. Logs registram operações de curso, registros, contas e exportação sem expor as credenciais.

## 3. Rotas e interfaces

Estas são rotas implementadas em [web.php](../../routes/web.php), conferidas com `php artisan route:list --except-vendor --no-interaction`. São interfaces web existentes; não foi criada uma API pública versionada nesta revisão.

| Método e caminho | Nome/finalidade |
|---|---|
| `GET /` | `home`, página de entrada geral. |
| `GET /up` | Health check definido no bootstrap. |
| `GET /{school}/{course}/{tab?}/{content?}` | `public.course`; `tab` aceita apostilas, aulas, certificados e planos. |
| `GET /{school}/{course}/arquivo/{kind}/{id}` | `public.asset`; logo, cover, pdf e certificate. |
| `GET /{school}/{course}/apostilas/{content}/paginas/{page}` | `public.material.page`, página visual autorizada. |
| `GET /{school}/{course}/planos/{plan}/ir` | `public.checkout`, resolve plano/destino cadastrado e redireciona. |
| `GET /{school}/{course}/cadastro/validacao` | `public.registration.challenge`, obtém CSRF para cadastro. |
| `POST /{school}/{course}/cadastro` | `public.registration.store`, registra lead e token. |
| `GET /{school}/{course}/rastreamento/validacao` | `public.tracking.challenge`, obtém CSRF para preferência/eventos. |
| `POST /{school}/{course}/rastreamento` | `public.tracking.preference`, registra escolha em cookie. |
| `POST /{school}/{course}/eventos` | `public.tracking.store`, recebe eventos permitidos. |
| `POST /admin/context` | `admin.context`, muda a escola autorizada em sessão. |
| `GET /admin/preview/{course}/{tab?}/{content?}` | `preview.course`, prévia autorizada; há rotas próprias para seus arquivos/páginas. |

Os recursos Filament incluem cursos (criar/editar/importar/material), escolas (criar/editar/storage), administradores e leads (consulta). A autenticação administrativa e o perfil são fornecidos pelo painel.

### Parâmetros e contratos utilizados pelo frontend

- Links usam slugs da escola/curso; conteúdo, plano e página usam IDs delimitados pelo curso. Não aceitar um destino de checkout fornecido pelo visitante.
- `inicio` escolhe o modelo público Comercial/Minimalista. Na prévia, `planos`, `certificados` e `acesso=visitante|registrado` simulam apresentação/acesso. `certificado` seleciona o benefício a destacar nos planos.
- Arquivos de material exigem `v=file_version`. Imagens de marca/capa/certificado usam versão derivada do arquivo e da configuração R2; `largura`, `imagem` e `tamanho` selecionam variantes validadas.
- Cadastro recebe `name`, `whatsapp`, `commercial_contact_allowed` opcional, sessão/UTMs quando disponíveis. Retorna `message` e `unlocked` com contagens `pdf`/`video`, além do cookie quando um novo token é criado.
- Preferência recebe `preference=yes|no` quando há aceite obrigatório, ou `ack` no aviso informativo. Retorna HTTP 204 e cookie da escola.
- Evento recebe `event_id` UUID, `event_type`, `session` UUID, `subject` opcional e UTMs permitidas. O servidor valida o assunto e o acesso conforme o tipo; cadastro bem-sucedido é evento produzido no servidor. Sem permissão de rastreamento, o endpoint não grava o evento.
- PDFs negociam metadados JSON pelo `Accept: application/json`, retornando `url`, `expiresIn` e `filename`; os bytes usam a mesma rota autorizada, com HTTP Range (206/416). A URL de PDF não é um endereço público permanente do R2.

As páginas públicas e endpoints de acesso usam `private, no-store`. Os GETs de mídia, checkout e renderização pública não iniciam a sessão Laravel; os desafios/POSTs usam o fluxo CSRF. Há limites por minuto por escola/IP: cadastro 10, desafios 60, preferência 30 e eventos 120, em [AppServiceProvider](../../app/Providers/AppServiceProvider.php).

## 4. Arquivos, cache e acesso

Cada escola tem um bucket R2 privado validado, com prefixos `schools/{id}/brand/` e `schools/{id}/courses/`. O disco S3 é construído por escola; variáveis `AWS_*` do exemplo não substituem essa configuração. Caminhos são validados, e objetos de outra escola/curso não podem ser reivindicados por um cadastro.

Logo, capa e certificado publicados podem ser entregues pela aplicação com versão e cache privado de sete dias. Imagens sem versão/prévias podem usar URL temporária R2, com duração configurada de 600 segundos. Arquivos já cacheados ou recebidos não podem ser revogados retroativamente.

PDFs são servidos inline pelo backend com validação a cada requisição, inclusive intervalos Range. Páginas visuais são transmitidas pelo backend como WebP, também com acesso e versão verificados. Não há exposição permanente do bucket. Mídia paga não é entregue. Falha de R2 produz erro de mídia saneado, sem necessariamente retirar a oferta do ar.

| Limite/configuração | Padrão |
|---|---:|
| PDF / imagem | 20 MiB / 5 MiB |
| PDFs por lote / itens de texto | 20 / 500 |
| Páginas visuais / pixels / dimensão | 120 / 8.000.000 / 4096 px |
| Preparação de páginas | 120 minutos |
| URL temporária / cache de imagem pública | 600 segundos / 604800 segundos |

Valores estão em [eduflow.php](../../config/eduflow.php), além do limite temporário do [Livewire](../../config/livewire.php). A geração de imagens requer GD com WebP. A preparação de páginas é vinculada ao usuário, material/edição, escola e versão do storage; gravar uma preparação expirada ou de outro contexto é rejeitado.

O [agendador](../../routes/console.php) executa `eduflow:prune-files` diariamente, sem sobreposição, para objetos órfãos com mais de 24 horas no bucket vigente. Preserva referências de logos, capas e suas variantes, PDFs, certificados/miniaturas e páginas visuais, inclusive em rascunho. Não limpa leads, eventos nem tokens expirados: [P03](../pendencias.md#p03--retenção-e-gestão-do-ciclo-de-vida-dos-dados).

## 5. Rastreamento, filas e segurança

O cookie `eduflow_access_{school_id}` identifica acesso por cadastro; só seu hash é persistido. O cookie `eduflow_tracking_{school_id}` guarda a preferência de rastreamento. Ambos têm validade configurada de 365 dias, escopo do caminho da escola, HttpOnly e SameSite Lax; Secure acompanha a requisição HTTPS. O cadastro não libera `paid`.

Quando permitido, o frontend mantém sessão/UTMs em `sessionStorage` por escola. Eventos guardam hash de sessão e origem; as cinco UTMs completas ficam na atribuição de leads/interesses. Não há perfil de comprador. Antes do aceite obrigatório, as UTMs podem ser preservadas na navegação sem gravar atribuição; recusa as retira desse encaminhamento.

`CourseTracking::checkoutUrl` acrescenta somente UTMs permitidas ausentes no destino. As já presentes no checkout vencem; fragmento e query existentes permanecem. O evento de clique vem da interação, não de um GET especulativo da rota de saída. A compra não espera confirmação de entrega de evento.

[SendMetaLead](../../app/Jobs/SendMetaLead.php) implementa fila e payload criptografado, com três tentativas e timeout HTTP de cinco segundos. Usa o Pixel efetivo, verifica novamente o curso e usa o token correspondente. Envia `Lead` à Graph API v25.0 para lead novo, quando permitido; os dados incluem identificador de sessão em hash, user agent e cookies Meta válidos quando disponíveis, sem nome/WhatsApp do formulário. Não há `Purchase` nem integração de confirmação de pagamento.

Autorização combina conta ativa, contexto de escola, policies, escopo de consultas e pertencimento de relações. Publicação, importação, duplicação, arquivos e métricas verificam o backend. Senhas exigem 12 caracteres, letras e números; o seed não contém credencial. Há CSRF, rate limits, escaping de textos, validação de MIME e URLs/provedores permitidos. Essas medidas não equivalem a uma auditoria completa de segurança.

Backups devem abranger banco, `APP_KEY` e objetos R2 correspondentes. Perder a chave impede ler credenciais/tokens criptografados. Reverter migrations de captação pode ser recusado para preservar dados; a reversão de páginas visuais é destrutiva. A rotina de limpeza antiga desconhece `content_pages`; veja [recuperação](../operacao/deploy.md#recuperação).
