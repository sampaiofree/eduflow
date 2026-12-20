# EduFlow · Implementação do licenciamento exclusivo

**Data:** 20 de dezembro de 2026  
**Referência:** [PDR de licenciamento exclusivo](EduFlow_PDR_Licenciamento_Exclusivo_v1.0.md) e [linha de base DEV-EF-00](EduFlow_DEV-EF-00_Diagnostico.md).

## Entregas e evidências

| Etapa | Implementação | Evidência local |
|---|---|---|
| DEV-EF-01 | Migration aditiva, identidade oficial única em `platform_settings`, classificação de escolas, `SchoolCapabilities` e autorização contextual. | Registro concorrente no MariaDB, teste de exclusividade, flag independente e migração do legado. |
| DEV-EF-02 | Gestão de ofertas, pacotes, vitrine e créditos condicionada à identidade oficial. Vendas ao aluno e licenciamento independentes no editor. | Oferta gratuita em curso de origem em rascunho, rota do aluno indisponível, catálogo filtrado e arquivamento da origem testados. |
| DEV-EF-03 | Novas escolas licenciadas por padrão, catálogo disponível antes da aquisição, criação original reservada à escola oficial. | Convite gratuito e titularidade, seleção de escola, catálogo sem licença e rota de criação recusada. |
| DEV-EF-04 | Origem oficial validada na preparação e na confirmação da cópia, duplicação restrita, complementos e proveniência no editor. | Cópia protegida no destino, recuperação de tentativa interrompida, atualização explícita, repetição e novas intenções de importação. |
| DEV-EF-05 | `LicensedCourseComposition` valida cada plano ativo, publicação, associação em lote, checkout, upsell e nova matrícula. Acesso adquirido é protegido contra perda de conteúdo pago vinculado. | Primeiro plano manual, amostra licenciada, plano B sem conteúdo válido, desvinculação recusada, matrícula repetida e checkout de plano inválido testados. |
| DEV-EF-06 | Motor de créditos existente reutilizado. Operação de créditos centralizada, novos itens financeiros bloqueados durante pausa, reprocessamento e estornos preservados. Indicadores por escola e licença. | Jornada gratuita, exemplo obrigatório Administrativo/Excel, concorrência real no banco, débito único, pausa de vendas, nova linha e estorno simulados. |
| DEV-EF-07 | Migração e proteção contra reversão destrutiva ensaiadas, regressão do modo anterior isolada, build e conferência visual. | Migração aplicada no banco local, verificações SQLite/MariaDB, JavaScript, Pint e layouts responsivos. Homologação externa pendente. |

### Arquivos principais

- Identidade, autorização e migração — `app/Services/SchoolCapabilities.php`, `app/Services/SchoolContext.php`, `app/Models/School.php`, `app/Models/User.php`, `app/Policies/{Course,School,SchoolLicense,LicensingOffer}Policy.php`, `database/migrations/2026_12_20_105314_add_exclusive_licensing_identity.php`.
- Painel — páginas `CreateCourse`, `ListCourses`, `EditCourse`, `MyLicenses`, `Licensees`, seletor de escola, relação de conteúdos e criação de escola. A seção existente de licenciamento continua atendendo o fornecedor oficial.
- Oferta e aquisição — `LicensingSettings`, `LicensingContext`, `LicensingOfferWriter`, `LicenseActivation`, `PaymentOfferWriter` e `LicensingPaymentEvents`.
- Cópia e publicação — `LicenseImport`, `CourseDuplication`, `LicensedCourseComposition`, `CoursePublishing`, `CourseRecordWriter`.
- Admissão comercial — `EnrollmentWriter`, `LicenseBalance`, `PlanUpsell`, `PublicCourseController`, `PublicTrackingController` e `plan-checkout.blade.php`.
- Operação — `ConfigureLicensingSchool`, `LicensingPilotReport`, `ReconcileLicensingOperations`, `.env.example`.
- Testes — `ExclusiveLicensingTest`, jornadas de licenciamento, aquisição, importação, pagamento e concorrência executadas em modo exclusivo e com regressão anterior isolada. O modo anterior é uma configuração injetada somente pelos testes e não está disponível para abrir o SaaS no ambiente operacional.

## Configuração local autorizada

**Atualização posterior:** por solicitação explícita do usuário, a escola **CR Cursos** (`cr-cursos`, ID 1) passou a ser a escola oficial no ambiente local. A troca foi realizada em transação auditada, após confirmar a ausência de cursos e obrigações de licenciamento na identidade anterior e a elegibilidade da CR Cursos. A escola EduFlow (ID 2) foi preservada como licenciada, sem cursos. O curso, os planos e a oferta existentes na CR Cursos permaneceram vinculados a ela. A habilitação operacional da CR Cursos foi conferida e seu SMTP ainda aguarda verificação. A configuração inicial abaixo permanece como registro histórico.

O usuário decidiu criar uma escola oficial dedicada com nome **EduFlow** e slug `eduflow`. A migration foi aplicada exclusivamente na base de desenvolvimento local `eduflow`, com `APP_ENV=local`. A escola criada recebeu o ID 2, e a referência única da plataforma aponta para esse ID. A modalidade efetiva oficial deriva dessa referência.

| Indicador | Escola anterior ID 1 | EduFlow oficial ID 2 |
|---|---:|---:|
| Cursos | 1 | 0 |
| Planos | 3 | 0 |
| Ofertas de licenciamento | 1 | 0 |
| Matrículas | 0 | 0 |
| Classificação | Pendente | Oficial |
| Flag operacional de produtora | Habilitada anteriormente, sem capacidade exclusiva | Desabilitada |

A flag anterior não concede autorização de produtora fora da escola oficial. Os registros da escola anterior permaneceram associados a ela. A configuração oficial foi realizada sob autorização explícita e conferida com o comando de simulação. Nenhum curso ou licença foi transferido. As flags gerais existentes não foram modificadas. O provedor pago permanece sem verificação. O novo cadastro usa as cores padrão do sistema e ainda precisa das configurações de integração e do catálogo de origem.

## Resultados de verificação

| Verificação | Resultado |
|---|---|
| Suíte PHP SQLite isolada | 881 casos, 846 aprovados, 19 falhas, cinco erros e 11 testes de concorrência reservados para MariaDB. 6.902 asserções. |
| Comparação dos identificadores com DEV-EF-00 | Os mesmos 24 casos preexistentes. Nenhum identificador novo de falha ou erro. |
| Concorrência em MariaDB 12.2.2 com processos e dados isolados | 11 casos aprovados, 58 asserções na execução dedicada. |
| JavaScript | 63 de 63 aprovados. |
| Vite | Build aprovado. |
| Pint e `git diff --check` | Aprovados. |
| Migração | Aplicada em SQLite, MariaDB temporário e banco local. A reversão direta anterior à classificação foi testada, e o rollback que descartaria uma identidade já registrada é recusado. |

Comandos principais de reprodução em ambiente de teste isolado.

```sh
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL='' \
  CACHE_STORE=array MAIL_MAILER=array QUEUE_CONNECTION=sync SESSION_DRIVER=array \
  php -d memory_limit=1024M vendor/bin/pest --compact

php artisan test --compact tests/Feature/ExclusiveLicensingTest.php \
  tests/Feature/LicenseActivationTest.php tests/Feature/LicenseImportTest.php \
  tests/Feature/LicensingPaymentTest.php tests/Feature/LicensingJourneyTest.php

npm run test:js
npm run build
vendor/bin/pint --dirty --format agent
```

Para concorrência, usar exclusivamente uma instância MariaDB temporária isolada, com banco `eduflow_licensing_test`, o socket dessa instância, `APP_ENV=testing`, `DB_CONNECTION=mysql` e `EDUFLOW_LICENSING_CONCURRENCY_TESTS=1`. Executar `php -d memory_limit=1024M vendor/bin/pest tests/Unit/LicensingConcurrencyTest.php --compact`.

O ensaio visual usou o painel com dados sintéticos criados por `LicensingDemoSeeder`. A página Minhas licenças mostrou o catálogo oficial, cinco créditos, opções de importação, rascunho vinculado e os atalhos de configuração em 360, 390, 768 e 1366 pixels. A árvore de acessibilidade expôs a escola ativa, os links e os botões. O editor exibiu a origem e a capacidade de matrícula. Foi identificado e corrigido um erro de expressão Alpine no grupo de navegação do painel. A criação repetida foi confirmada pela ação Livewire em teste funcional. A tentativa inicial de servidor visual com recarregamento automático não preservou as variáveis de isolamento e rejeitou o login sintético; o servidor foi encerrado e substituído por um processo com variáveis dedicadas e sessões confirmadas no banco temporário. O leitor de tela real e a jornada completa de teclado ainda precisam de validação na homologação.

## Operação do piloto

- `php artisan eduflow:configure-licensing-school {id} --official` simula o registro oficial. `--apply` registra de forma transacional. Sem `--official`, simula a classificação de uma escola anterior que satisfaça os requisitos da licenciada. A classificação de escolas com originais ou origens legadas exige revisão.
- `php artisan eduflow:licensing-pilot-report` consulta indicadores de escolas distintas com licença, primeira publicação, primeira matrícula, lotes gratuitos e pagos, consumo e falhas de cópia pendentes. Os bloqueios por armazenamento e canal de entrega também recebem registros estruturados de operação. O tempo de publicação considera o novo marcador persistido e a aquisição inicial da escola.
- `php artisan eduflow:reconcile-licensing-operations` e `php artisan eduflow:reconcile-licensing-credits` mantêm os agendamentos existentes. Para conciliar um evento persistido específico, inclusive de fornecedor histórico, a operação de console aceita `--event={id}`. A admissão de novos itens continua sujeita à exclusividade e disponibilidade vigentes.
- A variável opcional `EDUFLOW_LICENSING_PILOT_EMAILS` aceita e-mails separados por vírgula para restringir novas aquisições de um piloto fechado no servidor. Uma lista configurada e vazia recusa novas aquisições. Definir a audiência antes de distribuir o link. A ausência da variável permite a aquisição pública conforme as condições operacionais.
- Em curso publicado, preservar materiais pagos já concedidos e suas associações. Alterações que possam remover esses direitos são recusadas, ainda que outro item satisfaça o mínimo comercial. Para alterações substanciais de oferta, criar novo plano e conservar o anterior.

## Situação da homologação

**Implementação e integração local concluídas.** Os testes de aquisição, entrega, R2, fila e pagamento usam dados e serviços simulados. O percurso gratuito foi reproduzido em teste de ponta a ponta, com cópia de apostila privada e recuperação de crédito. A base real de produção não foi consultada nem alterada. A identidade oficial está configurada somente na base local autorizada.

A liberação do piloto externo depende da definição de audiência, habilitação da produtora oficial, catálogo validado, SMTP e R2 reais, entrega da licenciada, conferência completa de acessibilidade e revisão do impacto dos 24 resultados anteriores. O aceite T35 exige eventos autênticos do provedor real e não foi homologado com os eventos sintéticos dos testes. Manter o provedor pago desligado até essa validação. Para pausar uma operação, usar as flags existentes, preservando a identidade oficial, o histórico e a conciliação.
