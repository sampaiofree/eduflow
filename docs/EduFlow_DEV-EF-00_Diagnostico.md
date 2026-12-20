# EduFlow · DEV-EF-00 — Diagnóstico do licenciamento exclusivo

**Data:** 20 de dezembro de 2026  
**Escopo:** seção 8 do [PDR de licenciamento exclusivo](EduFlow_PDR_Licenciamento_Exclusivo_v1.0.md) e RN01–RN20 do [MVP](EduFlow_Licenciamento_MVP_v1.0.txt).

## Revisão e ambiente

- HEAD `9fc96487e92253d7482bda30c1ce21c3f29ffacd`, igual à referência do PDR. `git diff --stat 9fc9648` não apresentou mudanças no código versionado. O PDR estava presente como arquivo local ainda não versionado.
- PHP 8.5.1, Laravel 13.44.1, Filament 5.12.0, Pest 5.3.7 e Pint 1.32.3. Tailwind CSS 4 e Vite 8 declarados no `package.json`.
- Inventário realizado com consultas `SELECT` pelo Laravel Boost no banco local `eduflow`. Não houve acesso a uma base identificada como produção.
- Nenhuma migration, configuração de feature flags, integração ou comportamento da aplicação foi alterado nesta etapa.

## Inventário de impacto

| Indicador | Escola ID 1 |
|---|---:|
| Estado ativo | Sim |
| Flag de produtora | Sim |
| Administradores comuns ativos vinculados | 1 |
| Cursos originais publicados | 1 |
| Cursos derivados | 0 |
| Rascunhos de importação pendentes | 0 |
| Planos ativos | 3 |
| Planos ativos derivados sem candidato a item licenciado pago | 0 |
| Ofertas de licenciamento existentes | 1 |
| Ofertas de licenciamento ativas | 0 |
| Importações registradas | 0 |
| Pedidos e itens de aquisição | 0 |
| Matrículas | 0 |
| Licenças adquiridas / emitidas | 0 / 0 |
| Lotes gratuitos / pagos | 0 / 0 |
| Unidades disponíveis ou congeladas | 0 |
| Dívidas abertas | 0 |
| R2 verificado no cadastro | Sim |
| SMTP habilitado e verificado no cadastro | Não |
| Chait habilitado e verificado no cadastro | Não |

Não foram encontrados marcadores de primeira matrícula ausentes ou posteriores ao registro mais antigo, vínculos curso/licença com escola divergente nem proveniências de conteúdo apontando a outro curso. A ausência de matrículas e licenças limita a evidência desses controles. A verificação de R2 e entrega acima considera somente os marcadores persistidos.

A escola ID 1 possui um curso original e uma oferta. Sua flag, por si só, não determina que seja a escola oficial. Caso ela seja escolhida, o vínculo do administrador comum e a falta de SMTP verificado precisam ser analisados antes da habilitação oficial. Os três planos existentes devem permanecer associados ao curso atual. O resultado local não permite classificar escolas na base real. **Inventário e validação da identidade oficial na base real pendentes.**

### Reprodução das consultas

Executar com conexão somente leitura e selecionar IDs internos, estados e contagens. As contagens de originais e derivados usam a existência do vínculo permanente, e a contagem de planos usa apenas a presença estrutural de um candidato, porque a origem oficial ainda não está configurada e a mídia não foi consultada externamente.

```sql
SELECT s.id AS school_id, s.status, s.licensing_producer_enabled,
    (SELECT COUNT(*) FROM courses c WHERE c.school_id=s.id
        AND NOT EXISTS (SELECT 1 FROM course_licenses cl WHERE cl.course_id=c.id)) AS originals,
    (SELECT COUNT(*) FROM courses c WHERE c.school_id=s.id
        AND EXISTS (SELECT 1 FROM course_licenses cl WHERE cl.course_id=c.id)) AS derivatives,
    (SELECT COUNT(*) FROM courses c WHERE c.school_id=s.id AND c.licensing_import_pending=1) AS pending_drafts,
    (SELECT COUNT(*) FROM licensing_offers o WHERE o.producer_school_id=s.id AND o.enabled=1) AS active_offers,
    (SELECT COUNT(*) FROM enrollments e WHERE e.school_id=s.id) AS enrollments,
    (SELECT COUNT(*) FROM school_licenses l WHERE l.licensee_school_id=s.id) AS acquired,
    (SELECT COUNT(*) FROM school_licenses l WHERE l.producer_school_id=s.id) AS issued,
    (SELECT COUNT(*) FROM license_credit_units u JOIN school_licenses l ON l.id=u.license_id
        WHERE l.licensee_school_id=s.id AND u.state='available'
        AND (l.state='suspended' OR u.expires_at IS NULL OR u.expires_at>CURRENT_TIMESTAMP)) AS available_or_frozen,
    (SELECT COUNT(*) FROM license_credit_debts d JOIN school_licenses l ON l.id=d.license_id
        WHERE l.licensee_school_id=s.id AND d.resolution='open') AS open_debts
FROM schools s ORDER BY s.id;

SELECT school_id, status, COUNT(*) AS quantity FROM courses GROUP BY school_id,status;
SELECT producer_school_id, claim_state, COUNT(*) AS quantity FROM licensing_orders GROUP BY producer_school_id,claim_state;
SELECT licensee_school_id, state, COUNT(*) AS quantity FROM licensing_imports GROUP BY licensee_school_id,state;
SELECT l.licensee_school_id, b.is_free, COUNT(*) AS lots, SUM(b.initial_quantity) AS granted_units
FROM license_credit_lots b JOIN school_licenses l ON l.id=b.license_id GROUP BY l.licensee_school_id,b.is_free;

SELECT p.school_id,p.id AS plan_id,p.course_id FROM plans p
WHERE p.status='active' AND EXISTS (SELECT 1 FROM course_licenses cl WHERE cl.course_id=p.course_id)
AND NOT EXISTS (
    SELECT 1 FROM content_plan cp JOIN contents c ON c.id=cp.content_id
    JOIN licensed_contents lc ON lc.content_id=c.id JOIN course_licenses cl ON cl.id=lc.course_license_id
    WHERE cp.plan_id=p.id AND c.course_id=p.course_id AND cl.course_id=p.course_id
    AND cl.licensee_school_id=p.school_id AND c.status='published' AND c.access_level='paid'
    AND ((c.type='video' AND c.video_url IS NOT NULL AND c.video_url<>'')
        OR (c.type='pdf' AND EXISTS (SELECT 1 FROM content_pages pg WHERE pg.content_id=c.id)))
);

SELECT c.school_id,c.id AS course_id FROM courses c JOIN enrollments e ON e.course_id=c.id
GROUP BY c.school_id,c.id,c.first_enrolled_at
HAVING c.first_enrolled_at IS NULL OR c.first_enrolled_at>MIN(e.created_at);

SELECT c.school_id,c.id AS course_id FROM course_licenses cl JOIN courses c ON c.id=cl.course_id
LEFT JOIN school_licenses l ON l.id=cl.school_license_id
WHERE l.id IS NULL OR cl.licensee_school_id<>c.school_id OR l.licensee_school_id<>c.school_id;

SELECT c.school_id,c.id AS course_id FROM licensed_contents lc JOIN contents c ON c.id=lc.content_id
LEFT JOIN course_licenses cl ON cl.id=lc.course_license_id
WHERE cl.id IS NULL OR cl.course_id<>c.course_id OR lc.course_id<>c.course_id OR cl.licensee_school_id<>c.school_id;
```

## Mapa de intervenção

| Etapa | Fluxos atuais e arquivos | Lacuna / ação proposta |
|---|---|---|
| EF-01 — Escola | `School`, `SchoolPolicy`, `SchoolContext`, `SchoolContextController`, `AdminPanelProvider`, `CreateSchool`, `EditSchool`, `LicensingSettings`, `LicensingContext` | A flag de produtora pode ser habilitada em várias escolas. A identidade oficial e a modalidade não existem. Centralizar capacidades e vincular formulários ao contexto original. |
| EF-02 — Oferta | `ManageLicensing`, `LicensingOfferWriter`, `LicensingOfferPolicy`, `LicensingPackagePolicy`, `LicensingOfferController`, `PublicAssetController`, `PaymentOfferWriter`, `ManageEnrollmentWebhooks` | A vitrine já usa chave estável e aceita curso de origem em rascunho. As operações de gestão usam a flag, sem exigir superadm em todas as entradas. Reusar a regra de disponibilidade do catálogo no link, na capa e na aquisição. |
| EF-03 — Origem do curso | `CoursePolicy::create`, `CourseResource::canCreate`, `ListCourses`, `CreateCourse::handleRecordCreation`, `LicenseActivation::activate`, `LicensingClaimController`, `MyLicenses::canAccess` | O usuário ativo pode criar produto livre mesmo com o módulo desligado. A criação administrativa de escola é feita pelo `CreateSchool` do Filament e a ativação cria escola por `School::create`. Atribuir a modalidade no servidor e oferecer catálogo mesmo sem licença. |
| EF-04 — Cópia | `MyLicenses::createFull`, `MyLicenses::importAction`, `LicenseImport::prepare/run/retry`, `CopyLicensedCourse`, `CourseDuplication::duplicate`, `LicensedMaterialMedia`, `CourseFiles`, `SchoolStorage` | Há manifesto, idempotência, vínculo permanente, validação de origem da oferta, proteção de mídia e rascunho oculto. O destino ainda pode ser um original sem oferta e a autorização da fila não conhece a modalidade. O comando `full-{licenseId}` reaproveita a mesma intenção indefinidamente. Permitir outra criação deliberada e restringir destino e duplicação. |
| EF-04/05 — Complementos e composição | `CourseRecordWriter::save/updateContentPlans/delete/duplicate/updateCourse/markPlan`, `ContentsRelationManager`, `PlansRelationManager`, `EditMaterial`, `ImportContents`, `ContentImport`, `ContentMarkdownEditor`, `Content`, `CourseRecord` | Já há controle de teto, tipo e mídia na validação. Algumas operações chamam a publicação após gravar. Incluir validação de composição por plano e dos direitos já concedidos no estado transacional final, inclusive em edição em lote. |
| EF-05 — Venda/publicação | `EditCourse` (ação de plano manual), `CoursePublishing::assertPublishable/publish/changeStatus`, `PublicCourseController`, `PublicTrackingController::checkout`, `PlanUpsell::offer`, `CourseAccess`, views públicas | R2 é exigido na publicação. A ação de plano manual cria o plano ativo antes da associação. Validação atual não exige item licenciado pago por plano. O checkout e o upsell consultam saldo do curso. Introduzir elegibilidade por plano, mantendo leitura de matrícula existente independente da nova regra comercial. |
| EF-06 — Matrícula | `EnrollmentWriter::create/createFromApi/createFromWebhook/createFromFinancialWebhook/store`, `Course::isLicensed`, `LicenseBalance::capacity/admitsNewEnrollments`, `CreditLedger::consume/recover` | Os canais convergem em `store`, cujo débito depende de existir vínculo, e cuja repetição é reconhecida antes de nova concessão. Uma licenciada sem vínculo ainda é interpretada como produto livre. Validar origem e plano sob as mesmas travas antes da concessão inédita. |
| EF-06 — Concessão e reconciliação | `LicensingPaymentEvents::receive/retry/process`, `LicenseActivation::requestFree/eligibleSchools/activate/grantVerified`, `ProcessLicensingOrder`, `SendLicensingClaim`, `CreditLedger::grant/reverse/suspend/reactivate`, `Licensees`, `SchoolLicensePolicy`, `ReconcileLicensingOperations`, `ReconcileLicensingCredits`, `BackfillFirstEnrollment` | Já existem lote, extrato, idempotência, estorno, dívida e suspensão. Separar admissão de novas vendas da liquidação de obrigações existentes, revalidar modalidade na aquisição e exclusividade na gestão, preservar a identidade histórica dos fornecedores. |

### Compatibilidade com as regras anteriores

- RN01, RN03–RN06, RN08–RN20 sustentam os serviços existentes, inclusive as configurações de escola, o vínculo permanente e o cálculo do saldo pelo menor saldo disponível entre todas as licenças do curso.
- RN02 passa a usar somente a identidade oficial, mantendo oferta, link, política e pacotes existentes. RN07 preserva seleção e material próprio dentro de derivados autorizados, com uma intenção explícita por importação. RN09/RN10 continuam considerando o vínculo integral, independentemente da seleção de plano.
- A validação EF10–EF12 precisa ocorrer no estado final de alterações em curso publicado. Em rascunho, aceitar composição parcial. A autorização de acesso dos alunos existentes permanece baseada na matrícula e nos direitos concedidos.
- O fluxo gratuito de ponta a ponta já está coberto em `LicensingJourneyTest`, com envio, armazenamento e fila simulados. O provedor de pagamento real, os serviços de entrega e o acesso ao R2 real dependem de homologação.

## Proposta de migração para DEV-EF-01

1. Criar tabela de configuração da plataforma com chave fixa e `official_school_id` referenciando `schools` com exclusão restrita. Registrar a escola oficial em transação, rejeitando configuração conflitante. Evitar dedução por slug, posição do registro ou flag existente.
2. Adicionar `schools.operating_mode` anulável para o legado, com `licensed` como modalidade criada explicitamente pelo servidor. Reservar `independent` conforme o PDR, sem disponibilizar sua atribuição no piloto. Derivar a modalidade oficial exclusivamente da referência da plataforma.
3. Centralizar em `SchoolCapabilities` a decisão para criar original, importar, duplicar, gerenciar oferta e créditos. A gestão do fornecedor deve exigir superadministrador ativo e contexto oficial. Processos públicos e jobs devem aplicar identidade e regras de negócio sem sessão.
4. Manter `licensing_producer_enabled` como condição operacional adicional, independentemente das restrições à criação livre. Usar a mesma política de contexto nas operações Livewire e nos serviços. Gravar a modalidade no servidor, sem confiar em atributos submetidos pelo formulário.
5. Oferecer classificação auditada por IDs com simulação por padrão. Escolas anteriores com curso original ou misto exigem análise explícita. Preservar dados de cursos, matrículas, configurações, vínculos e créditos já concedidos. Nenhum débito retroativo.
6. Testar migração aditiva com escolas antigas, fornecedoras concorrentes, cursos próprios, derivados, cursos mistos, pedidos em processamento e histórico de matrícula. Testar exclusão restrita, contexto alterado em outra aba e flags desligadas. Repetir inventário e reconciliação em cópia isolada antes de liberar.

## Linha de base reproduzida

Comandos executados no HEAD de referência. SQLite em memória isolado, `APP_ENV=testing`, cache e sessão em memória, fila síncrona, transporte de e-mail em array. A primeira tentativa atingiu o limite PHP de 128 MB e foi repetida com 1 GB, sem alterar configurações do projeto.

```sh
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL='' \
  CACHE_STORE=array MAIL_MAILER=array QUEUE_CONNECTION=sync SESSION_DRIVER=array \
  php -d memory_limit=1024M vendor/bin/pest --compact --log-junit /tmp/eduflow-ef00-junit.xml
npm run test:js
```

| Verificação | Referência registrada no MVP | Execução atual |
|---|---:|---:|
| Casos PHP | 855 | 857 |
| Aprovados | 825 | 827 |
| Falhas | 19 | 19 |
| Erros | 5 | 5 |
| Concorrência ignorada no SQLite | 6 | 6 |
| Asserções | 6.709 | 6.719 |
| JavaScript | 63 aprovados | 63 aprovados |
| Concorrência em MariaDB isolado | 6 aprovados | 6 aprovados, 33 asserções |

A concorrência foi reproduzida no MariaDB 12.2.2, em instância temporária com diretório e socket próprios, porta de rede desativada e banco `eduflow_licensing_test`. Executou-se `EDUFLOW_LICENSING_CONCURRENCY_TESTS=1` com `DB_CONNECTION=mysql`, `DB_DATABASE=eduflow_licensing_test` e `DB_SOCKET` apontando para o socket temporário, usando `php -d memory_limit=1024M vendor/bin/pest tests/Unit/LicensingConcurrencyTest.php --compact`. O servidor temporário foi encerrado após os testes.

A diferença de dois casos e dez asserções é consistente com os dois cenários históricos que o registro do MVP informa ter acrescentado após a execução de 855 casos. A revisão atual reproduziu as contagens de falhas e erros documentadas; os logs históricos individuais não estão no repositório para confirmação dos identificadores. Os 24 resultados abaixo pertencem ao HEAD anterior à adaptação exclusiva. Todos os 32 testes de licenciamento não concorrentes passaram.

| Arquivo de teste | Falhas | Erros |
|---|---:|---:|
| `AdministrativeActionsTest` | 2 | 0 |
| `CertificateFlowTest` | 3 | 0 |
| `CoursePresentationTest` | 5 | 1 |
| `DemoCourseTest` | 1 | 0 |
| `PublicCourseTest` | 2 | 0 |
| `PublicPlanFooterTest` | 2 | 0 |
| `SchoolPresentationTest` | 4 | 0 |
| `IssuedCertificateTest` | 0 | 1 |
| `LeadAccessManagementTest` | 0 | 3 |

Os casos envolvem variantes antigas de apresentação, ações administrativas, certificados, rodapé, redirecionamentos e reenvio de acesso. Registrar suas ocorrências nas próximas comparações. A execução completa atual não utilizou isolamento adicional de rede do sistema operacional; a jornada de licenciamento já proíbe requisições HTTP inesperadas e usa serviços simulados.

## Pendências de homologação

- Identidade oficial e inventário da base real, incluindo escolas mistas e eventuais obrigações financeiras de outras produtoras.
- Ensaiar a migração em cópia isolada e conferir os casos T01–T36 conforme as etapas do PDR. DEV-EF-00 registra o comportamento anterior.
- Conferir serviços reais R2, SMTP/Chait e provedor financeiro, audiência do piloto, reconciliação e reversão antes da liberação comercial.
