# Arquitetura e interfaces atuais

**Revisão:** 12/12/2026. **Base:** código local, migrations, configurações, dependências instaladas e rotas registradas. [Índice](../README.md).

## 1. Stack

Monólito Laravel com Blade, Alpine, módulos JavaScript e Tailwind. O painel Filament tem tema próprio em resources/css/filament/admin/theme.css. MySQL é o padrão do exemplo local; os testes PHP usam SQLite em memória. Locale pt-BR e fuso America/Sao_Paulo.

| Dependência | Versão encontrada / fonte |
|---|---|
| PHP | 8.5.1 no CLI local; requisito direto ^8.3 no Composer |
| Laravel | 13.44.1, composer show --direct |
| Filament | 5.12.0, composer show --direct |
| Flysystem AWS S3 | 3.35.3, composer show --direct |
| Pest / plugin Laravel | 5.3.7 / 5.0.1 |
| Pint | 1.32.3 |
| Vite / Tailwind | Consulte package-lock.json; requisitos ^8.0.0 / ^4.0.0 |
| Alpine / Lucide / Inter | Requisitos ^3.17.5 / ^1.83.0 / ^5.3.0 em package.json |
| QR Code | chillerlan/php-qrcode, dependência transitiva registrada em composer.lock |
| Plyr | 3.7.8 por CDN no player |

PDF.js não está no package.json/lockfile nem tem módulo de leitor ativo. O tipo pdf e trechos legados no backend não representam suporte operacional a PDFs.

## 2. Dados e serviços

| Entidades/tabelas | Responsabilidade |
|---|---|
| users, school_user | Administração, status e vínculos autorizados |
| schools | Marca, legais/FAQ, layouts, Meta, SMTP, Chait, credencial API e modelo padrão de certificado |
| school_storage_settings | R2 por escola, versão/validação, segredos criptografados e public_url opcional |
| courses | Produto, apresentação/captação, layouts, nome para certificados, barra e revisão comercial |
| modules, contents, content_pages | Agrupamento, acesso, mídia e páginas WebP/original/miniatura/versão leve de leitura |
| plans, content_plan | Oferta e conteúdos pagos que concede |
| certificates, certificate_plan | Demonstração, configuração de emissão e direitos por plano |
| leads | Identidade escolar gratuita e autenticável, e-mail, hash de senha e desafio de recuperação |
| lead_course_interests, lead_access_tokens | Interesse/cadastro e credencial gratuita por escola ou curso |
| enrollments | Matrícula, status, origem/referência externa e resultados de envio |
| enrollment_webhooks | Credencial, teste, mapeamento e diagnóstico |
| payment_offer_mappings | Código externo único por escola, plataforma informativa e plano interno |
| enrollment_webhook_purchases | Compra recebida, ofertas, resultados e pendências de processamento |
| issued_certificates | Rascunho/documento único por certificado e lead, snapshots, CPF criptografado, token e imagens definitivas |
| analytics_events | Eventos deduplicados, atribuição, assunto e metadados |
| content_imports | Idempotência dos lotes de importação |

Não há tabela students: Lead autentica no guard student, separado do guard web administrativo. Matrícula não é pedido financeiro e não registra liquidação de pagamento. A descrição das tabelas vem das migrations, sem afirmar sua aplicação em produção.

| Serviços | Papel |
|---|---|
| SchoolContext, AdministratorWriter | Contexto e gestão administrativa |
| CourseRecordWriter, CoursePublishing, CourseOrdering | Gravação, publicação, vínculos e ordenação |
| ContentImport, FaqImport, CourseDuplication | Importações revisadas e duplicação com remapeamento |
| CourseAccess, CourseData | Tokens gratuitos, sessão de aluno, união dos direitos e dados de renderização |
| EnrollmentWriter | Matrícula manual/API/webhook, identidade, idempotência, revogação e reenvio |
| EnrollmentWebhookSettings, EnrollmentWebhookPayload, PaymentOfferWriter | Teste/mapeamento de JSON e associação de ofertas |
| SchoolIntegrationSettings, SchoolIntegrationConnections, SchoolTransactionalEmail | Configuração/teste por escola e entrega SMTP/Chait |
| EnrollmentChaitDelivery | Payload criptografado, tentativas, diagnóstico e reconciliação |
| PlanUpsell, PlanContentTotals | Comparação de ofertas e totais reais por plano |
| CertificateTemplateResolver, SchoolCertificateTemplateSettings, CertificateCurriculum | Modelos escolares/personalizados e programa |
| CertificateIssuer, CertificateRenderer, CertificateMedia, IssuedCertificateStatus | Conferência, renderização GD/QR, arquivos criptografados e status |
| SchoolStorageSettings, SchoolStorage, CourseFiles, MaterialPages, CoverVariants | R2, caminhos autorizados, páginas e variantes |
| CourseTracking | Consentimento, eventos, UTMs e Meta Lead |

## 3. Rotas

Conferidas com php artisan route:list --except-vendor --no-interaction: 72 rotas da aplicação exibidas. A tabela agrupa famílias; consulte [web.php](../../routes/web.php) e [api.php](../../routes/api.php) para todas as restrições.

| Método e caminho | Interface |
|---|---|
| GET / | Entrada geral |
| GET /up | Health check do framework |
| GET /{school}/{course}/{tab?}/{content?} | Curso; apostilas, aulas, certificados, planos, apresentacao e estudar |
| GET /{school}/legal/termos ou /privacidade | Textos legais |
| GET /{school}/{course}/arquivo/{kind}/{id} | Logo, capa, modelo demonstrativo ou foto de depoimento; pdf não é aceito pelo filtro da rota |
| GET /{school}/{course}/apostilas/{content}/paginas/{page} | Página WebP autorizada |
| POST /{school}/{course}/apostilas/{content}/falha | Diagnóstico de leitura |
| GET /{school}/{course}/cadastro/validacao e POST /cadastro | Desafio CSRF e cadastro gratuito |
| GET /{school}/{course}/rastreamento/validacao e POST /rastreamento | Desafio e preferência |
| POST /{school}/{course}/eventos | Coleta permitida |
| GET /{school}/{course}/planos/{plan}/ir | Saída para checkout externo |
| GET /{school}/{course}/apresentacao/planos/{plan}/ir | Saída da vitrine |
| GET e POST /{school}/{course}/planos/{plan}/upsell | Oferta e confirmação de escolha |
| GET e POST /{studentSchool}/login | Autenticação de aluno |
| POST /{studentSchool}/logout | Encerrar sessão |
| GET e POST /{studentSchool}/alterar-senha | Troca inicial/pessoal |
| GET e POST /{studentSchool}/esqueci-minha-senha e /redefinir-senha | Recuperação por código |
| GET /{studentSchool}/meus-cursos | Cursos e certificados do aluno |
| GET /{studentSchool}/meus-cursos/{course}/{tab?}/{content?} | Ambiente autenticado |
| GET /{studentSchool}/meus-cursos/{course}/apostilas/{content}/paginas/{page} | Imagem de conteúdo autorizado por matrícula |
| GET/POST /{studentSchool}/meus-cursos/{course}/certificados/{certificate}/... | Conferir, salvar, alterar nome, prévia e emitir |
| GET /{studentSchool}/meus-certificados/{issuedCertificate} | Documento finalizado |
| GET /{studentSchool}/meus-certificados/{issuedCertificate}/imagem/{side} ou /download/{side} | PNG privado; front/back |
| GET /verificar-certificado/{schoolId}/{token} | Registro público ativo; token hexadecimal de 64 caracteres |
| POST /api/v1/enrollments | Matrícula por Bearer token escolar |
| POST /api/v1/webhooks/enrollment/{key} | Matrícula por evento mapeado |
| POST /admin/context | Contexto autorizado |
| GET /admin/preview/... | Curso, páginas e modelos, com autenticação administrativa |

Os recursos Filament incluem cursos, escolas/armazenamento/integrações/webhooks/modelo escolar, administradores, leads/detalhe e certificados emitidos.

## 4. Contratos de matrícula

A API exige Authorization: Bearer ef_<64 caracteres hexadecimais>. O banco guarda seu hash. Campos: name, email, whatsapp, course_id, plan_id, source e external_reference. source não aceita manual. A escola é determinada pelo token; curso publicado e plano ativo precisam pertencer a ela.

Retorna enrollment_id, lead_id, status e created: HTTP 201 na criação e 200 na repetição idêntica; credencial inválida 401, recurso indisponível 404, conflito de referência 409, validação 422 e limite 429. O limite por escola é 60 chamadas/minuto, além do throttle de rota 120/minuto.

O webhook usa chave opaca de 64 caracteres na URL, hash persistido e HTTPS em produção. Recebe objeto JSON de até 128 KiB, 20 níveis e 500 campos. O mapa resolve nome, e-mail, WhatsApp, oferta escalar/lista e referência opcional de transação.

Teste captura o evento sem matrícula. Operação consulta os códigos mapeados e pode criar várias matrículas, agrupando a comunicação inicial. Persiste ofertas não vinculadas/indisponíveis para reprocessamento: complete retorna 201/200; partial retorna 207; pending retorna 422. Conflitos retornam 409; falha temporária, 503 com Retry-After.

O campo payment_platform é descritivo e não muda a resolução do código único por escola. Não há filtro nativo de pagamento aprovado/reembolso nem verificação de assinatura específica de provedor: a integração externa precisa enviar o evento destinado a conceder acesso.

## 5. Autorização e arquivos

O guard student usa sessão e versão do hash de senha. O middleware exige troca inicial. CourseAccess reúne os planos de matrículas ativas e consulta content_plan/certificate_plan; todas as concessões são delimitadas por escola e curso. Token gratuito não substitui login.

Cookies de captação duram 365 dias; o nome inclui o curso quando há apresentação. Rastreamento tem cookie escolar separado. Fluxos de aluno/admin iniciam sessão; GETs públicos no grupo explícito de rotas removem middleware de sessão/CSRF. POSTs web utilizam CSRF; a API usa credencial própria.

R2 usa disco construído por escola. public_url é opcional e permite URLs diretas para imagens no fluxo público; membros usam endpoints autorizados. URLs públicas conhecidas continuam sujeitas ao acesso e cache do bucket. Imagens servidas pelo backend têm revalidação: private, no-cache, max-age=0, must-revalidate. Não documentar cache privado fixo de sete dias como regra atual do endpoint.

Certificados de emissão usam arquivos .enc, criptografados com a chave da aplicação, para templates e PNGs definitivos. A entrega autorizada descriptografa e responde private, no-store. O CPF também é criptografado no banco. APP_KEY é necessária para restauração.

O emissor usa lock por certificado/aluno e revalida a conferência antes do commit final. Snapshot de escola/curso/título/horas/programa/modelo preserva o documento. O R2 não participa da transação SQL; objetos não referenciados dependem da limpeza.

## 6. Filas, manutenção e segurança

Jobs: SendMetaLead, SendEnrollmentNotice e SendStudentRecoveryCode. A comunicação exige worker e configuração escolar dos canais. Chait distingue aceitação/início de fluxo de entrega confirmada; reenvio automático transitório depende de EDUFLOW_CHAIT_IDEMPOTENCY_CONFIRMED, false por padrão.

[Agendamento](../../routes/console.php): eduflow:prune-files diário; eduflow:reconcile-enrollment-notices a cada minuto, ambos sem sobreposição. A limpeza considera referências atuais, inclusive modelos/emissões. Não há retenção automática de leads/eventos/tokens.

Comandos também incluem eduflow:optimize-covers, eduflow:optimize-material-pages e eduflow:retain-vite-assets. O último exige disco de arquivo configurado; o nome padrão vite-assets não está definido no config/filesystems.php local.

Policies, contexto, validação de relações, limites, CSRF, escaping, validação de MIME/provedor e controles de saída externa apoiam a segurança. Não substituem auditoria ou homologação real. A revisão não executou testes nem alterou lógica.


## Licenciamento de cursos (MVP, entrega local de 19/12/2026)

O [planejamento e quadro de evidências](../EduFlow_Licenciamento_MVP_v1.0.txt) descreve o módulo, fechado por padrão. `LicensingSettings` concentra as permissões das novas vendas, importações e matrículas. `LicensingContext` restringe escola e papel. `LicensingOfferWriter` mantém catálogo, versões, teto de gratuidade e disponibilidade da página. `school_licenses` e `course_licenses` persistem relações permanentes. `license_credit_lots`, `license_credit_units`, `license_credit_uses`, `license_credit_entries` e `license_credit_debts` implementam estoque, extrato, recuperação e compensação. `EnrollmentWriter::store` consome o crédito de cada licença no mesmo commit da matrícula. A chave manual idempotente e a primeira matrícula persistem mesmo após cancelamento.

`LicenseActivation` provisiona conta/escola após convite de e-mail verificado, com digest temporário e documento protegido. `LicensingPaymentEvents` integra o endpoint atual com o adaptador financeiro sintético do apêndice, HMAC SHA-256 do corpo no cabeçalho `X-EduFlow-Signature`, identidade de conta por escola e idempotência por transação e item. O provedor deve ser homologado antes de liberar o checkout pago. As matrículas legadas preservam seu mapeamento original.

A cópia entre escolas usa `LicenseImport`, `CopyLicensedCourse` e `LicensedMaterialMedia`: manifesto criptografado, caminhos autorizados, armazenamento próprio, WebP protegido e revalidação antes de materializar. As tarefas `eduflow:reconcile-licensing-credits` e `eduflow:reconcile-licensing-operations` reconciliam o extrato e retomam efeitos persistidos. `eduflow:backfill-first-enrollment` preenche marcadores ausentes sem alterar registros existentes.

Para ensaio isolado, o `LicensingDemoSeeder` só aceita APP_ENV=testing e banco `eduflow_licensing_test`. O teste de concorrência usa uma instância MariaDB separada com o mesmo nome, EDUFLOW_LICENSING_CONCURRENCY_TESTS=1 e socket local. As flags estão documentadas em `.env.example` e permanecem fechadas até autorização e homologação.
