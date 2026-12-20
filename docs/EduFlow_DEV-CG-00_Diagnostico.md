# EduFlow · DEV-CG-00 — Diagnóstico de créditos globais e gestão de parceiros

**Data** — 20 de dezembro de 2026  
**Referência** — [PDR de créditos globais e gestão de parceiros](EduFlow_PDR_Creditos_Globais_e_Gestao_de_Parceiros_v1.0.md), seção 9.

## 1. Revisão e ambiente

- O código analisado corresponde a `5028dbc90199af7e14405acbb2eba0b79bdd779e`. Durante o diagnóstico, o PDR foi incorporado em `06e7058`. A comparação `git diff --name-status 5028dbc HEAD` indica somente a adição do PDR.
- Versões instaladas: PHP 8.5.1, Laravel 13.44.1, Filament 5.12.0, Pest 5.3.7 e Pint 1.32.3.
- Inventário realizado pelo Laravel Boost no banco MySQL `eduflow`, da aplicação com ambiente `local`, por meio de consultas `SELECT`. A origem comercial dos registros locais não foi identificada.
- Os testes usaram SQLite em memória, dados de factories, armazenamento simulado e fila simulada quando pertinente. A evidência de SMTP verificado foi representada pelo marcador do cadastro nos testes.
- As ações desta etapa se limitaram a diagnóstico, testes e este registro. O inventário de produção e a homologação externa do provedor continuam pendentes.

## 2. Reprodução isolada

O arquivo [`tests/Feature/GlobalCreditsBaselineTest.php`](../tests/Feature/GlobalCreditsBaselineTest.php) contém dois testes de caracterização do comportamento anterior aos créditos globais.

| Passo | Evidência observada no teste |
|---|---|
| Criar escola oficial, superadm e escola parceira com saldo zero | Identidade oficial registrada explicitamente e escola parceira sem licença, compra ou lote. |
| Criar origem em rascunho sem planos | Aula e apostila paga publicadas pelo `CourseRecordWriter`; mídia considerada utilizável por `LicensedCourseComposition::usable(..., true)`. |
| Tentar publicar o curso para alunos | Recusa de publicação, pois conteúdo premium exige ao menos um plano ativo. A rota pública retorna 404. |
| Salvar oferta de licenciamento com todos os itens | Os dois itens ficam autorizados na configuração da oferta. |
| Tentar publicar a oferta, com SMTP verificado e vendas ligadas, sem pacotes | `ValidationException` em `LicensingOfferWriter::publish()` e notificação no Filament. A oferta permanece desativada. |
| Abrir painel da parceira e tentar importar | Catálogo vazio, ação de importação ausente. A tentativa pelo servidor com identificador da oferta retorna 404 por ausência de uma `SchoolLicense`. |
| Verificar efeitos persistidos | Zero planos, pacotes, pedidos, licenças, importações, lotes, unidades e matrículas. Nenhum curso na parceira e nenhum job enfileirado. |
| Testar controle com pacote gratuito elegível e SMTP sem verificação | Publicação continua bloqueada. Depois da verificação simulada, publica a oferta e mantém a origem fechada para alunos. |
| Pausar vendas com oferta publicada | A oferta some do catálogo e a página comercial retorna 404. O estado persistido da oferta permanece ativo. |
| Configurar somente pacote pago com provedor sem homologação | O pacote fica excluído dos elegíveis. |

O primeiro impedimento da jornada do PDR está na publicação da oferta, depois de os conteúdos já estarem prontos. O segundo está na aquisição do direito de importação.

Os testes existentes de [`LicenseImportTest.php`](../tests/Feature/LicenseImportTest.php) demonstram que uma licença ativa criada como fixture, sem lote, permite importar materiais protegidos, mesmo a saldo zero. Isso delimita a mudança necessária para DEV-CG-02 ao provisionamento desse vínculo e à aplicação das novas restrições.

### Resultado dos testes

| Execução | Resultado |
|---|---|
| `GlobalCreditsBaselineTest.php` | 2 testes, 51 asserções |
| Linha de base + `LicenseImportTest`, `LicensingOfferTest`, `ExclusiveLicensingTest`, `LicenseCreditLedgerTest`, `LicensedEnrollmentTest`, `LicensingPaymentTest`, `LicenseActivationTest`, `LicensingJourneyTest` | 44 testes, 457 asserções, todos aprovados |
| `vendor/bin/pint --dirty --format agent` | Aprovado |

Os testes novos caracterizam os bloqueios de hoje. DEV-CG-01 deverá atualizar as expectativas relativas à publicação e ao catálogo para as regras T01–T04. DEV-CG-02 deverá atualizar a expectativa relativa à importação sem licença anterior. T36 permanece como aceite da jornada global a implementar.

## 3. Inventário somente leitura

### Escolas, catálogo e conteúdo no banco local

| Indicador | CR Cursos (ID 1) | EduFlow (ID 2) |
|---|---:|---:|
| Estado | Ativa | Ativa |
| Identidade oficial por `platform_settings.official_school_id` | Sim | Não |
| `operating_mode` | Nulo | `licensed` |
| Cursos originais | 1 | 0 |
| Cursos derivados | 0 | 0 |
| Planos ativos | 3 | 0 |
| Ofertas próprias | 1 | 0 |
| Licenças adquiridas | 0 | 0 |
| Matrículas registradas | 0 | 0 |
| Marcador de R2 verificado | Sim | Não configurado |

Na CR Cursos, o curso ID 1, Auxiliar Administrativo, está publicado, tem três planos ativos e ainda possui `first_published_at` nulo. Há 12 aulas e 9 apostilas publicadas. A oferta ID 1 está desativada, com seleção `all`, 21 registros de itens, dos quais três estão incluídos e sem retirada registrada. Os outros 18 têm `withdrawn_at` preenchido. Essa contagem descreve o estado persistido antes de uma nova sincronização. A usabilidade das mídias desse curso e a disponibilidade externa do R2 não foram verificadas.

Existe um pacote específico pago de 10 créditos, versão 1, habilitado no cadastro e sem `published_at`. A produtora está habilitada. O SMTP está desligado e sem verificação. A configuração local registra licenciamento, vendas, importações e novas matrículas habilitados, com homologação paga desabilitada. Há zero mapeamentos financeiros de licenciamento.

### Compromissos e histórico financeiro

| Indicador | Total local |
|---|---:|
| `school_licenses`, `course_licenses`, `licensed_contents` | 0 em cada |
| Produtos com mais de uma origem | 0 |
| `licensing_orders`, `licensing_order_items`, `licensing_order_reversals` | 0 em cada |
| `license_credit_lots`, `license_credit_units`, `license_credit_entries` | 0 em cada |
| `license_credit_uses`, `license_credit_debts` | 0 em cada |
| Matrículas e certificados emitidos registrados | 0 em cada |
| `licensing_events`, `licensing_claims`, `licensing_free_redemptions` | 0 em cada |
| `licensing_imports`, `enrollment_webhook_purchases` | 0 em cada |
| Jobs aguardando execução ou com falha | 0 em cada |

A consulta posterior aos testes confirmou as contagens originais de escolas, cursos, planos, pacotes, licenças, pedidos, unidades e matrículas. Não há compromissos de créditos específicos identificados nesse ambiente. A escola EduFlow é um exemplo de parceira que precisa aparecer na futura gestão mesmo sem vínculos. A oferta e o pacote de CR Cursos precisam conservar seus registros históricos e passar por habilitação global explícita.

### Consultas de referência

As consultas abaixo permitem repetir os principais indicadores em outra conexão autorizada somente para leitura. A sincronização de itens, a conciliação de créditos e o processamento de filas podem gerar gravações e devem ficar fora do inventário.

```sql
SELECT p.official_school_id, s.name, s.status, s.operating_mode,
       s.licensing_producer_enabled, s.smtp_enabled,
       (s.smtp_verified_at IS NOT NULL) AS smtp_verified
FROM platform_settings p LEFT JOIN schools s ON s.id=p.official_school_id;

SELECT s.id, s.operating_mode, s.status,
    (SELECT COUNT(*) FROM courses c WHERE c.school_id=s.id) AS courses,
    (SELECT COUNT(*) FROM school_licenses l WHERE l.licensee_school_id=s.id) AS licenses,
    (SELECT COUNT(*) FROM enrollments e WHERE e.school_id=s.id) AS enrollments
FROM schools s ORDER BY s.id;

SELECT id, offer_id, version, quantity, is_free, enabled,
       (published_at IS NOT NULL) AS published FROM licensing_packages;
SELECT included, (withdrawn_at IS NOT NULL) AS withdrawn, COUNT(*) AS total
FROM licensing_items GROUP BY included, (withdrawn_at IS NOT NULL);
SELECT state, COUNT(*) AS total FROM licensing_order_items GROUP BY state;
SELECT state, COUNT(*) AS total FROM licensing_events GROUP BY state;
SELECT state, COUNT(*) AS total FROM licensing_imports GROUP BY state;
SELECT state, COUNT(*) AS total FROM license_credit_units GROUP BY state;
SELECT resolution, COUNT(*) AS total FROM license_credit_debts GROUP BY resolution;
SELECT e.status, COUNT(*) AS total,
    SUM(EXISTS(SELECT 1 FROM license_credit_uses u WHERE u.enrollment_id=e.id)) AS with_credit_use
FROM enrollments e GROUP BY e.status;
```

## 4. Mapa das dependências atuais

| Área | Dependência encontrada |
|---|---|
| Identidade e autorização | `SchoolCapabilities::officialSchoolId()` resolve a referência persistida. `LicensingContext::producer()` combina contexto, atividade, flag e superadm. `LicensingOfferPolicy` aplica a regra no servidor. |
| Edição e venda direta | `CourseRecordWriter::save()` permite publicar itens em origem em rascunho. `CoursePublishing::publish()` valida a publicação do curso e seus planos independentemente da configuração de oferta. |
| Oferta e catálogo | `ManageLicensing` chama `LicensingOfferWriter::save()` e `publish()`. O primeiro sincroniza itens; o segundo exige SMTP verificado, itens e pacote elegível, publica pacotes e ativa a oferta. `items()` sincroniza e retira itens indisponíveis durante a consulta. |
| Elegibilidade comercial | `LicensingOfferWriter::available()` exige oferta ativa, origem não arquivada, `LicensingSettings::allowsNewSales()`, SMTP e pacote publicado elegível. `paidReady()` exige homologação, configuração financeira, checkout e mapeamento do webhook. |
| Vitrine e ativos | `MyLicenses::getViewData()` usa `available()` para o catálogo oficial. `LicensingOfferController`, `PublicAssetController` e `LicensingClaimController` usam `publicOffer()`. `LicenseActivation::paidPackageAvailable()` combina a disponibilidade da oferta com a do pacote. |
| Compra e direito de acesso | `LicenseActivation::requestFree()` cria pedido gratuito específico. `grantVerified()` cria/reutiliza `SchoolLicense` após a confirmação e chama `CreditLedger::grant()`. `LicensingPaymentEvents` e `PaymentOfferWriter` aceitam hoje destinação ligada ao pacote específico. O resgate por documento é limitado por oferta. |
| Importação | `MyLicenses::license()` resolve ID de `SchoolLicense` dentro da escola atual. `LicenseImport::prepare()` recebe essa licença e valida atividade, permissão de importação e dívida. `run()` revalida ator, licença, vínculos e revisões na conclusão, com cópia de apostilas protegida por `LicensedMaterialMedia`. |
| Vínculos e composição | `CourseLicense` mantém associação permanente. `LicenseImport::assertDestination()` veda origem nova após primeira matrícula. `CourseDuplication` preserva os vínculos. `LicensedCourseComposition` valida origem oficial, material utilizável e item pago por plano. |
| Saldo, capacidade e matrícula | `LicenseBalance::capacity()` usa o menor saldo disponível entre as licenças do produto. `EnrollmentWriter::store()` centraliza criação manual, API e webhook, com trava da escola e do curso e idempotência. `CreditLedger::consume()` seleciona uma unidade por licença vinculada. `PublicCourseController` e `PlanUpsell` usam a capacidade na venda. |
| Administração e conciliação | `Licensees` parte das licenças vendidas. `CreditLedger` suspende/reabilita licença e congela/descongela prazos específicos. `ReconcileLicensingCredits` reconhece expirações e compara extrato e unidades. `ReconcileLicensingOperations` e `LicensingPilotReport` operam sobre o histórico específico. |

## 5. Persistência e migração recomendada

As chaves e restrições abaixo estão nas migrations `2026_12_19_212733_create_licensing_tables.php` e `2026_12_19_220222_enforce_licensing_invariants.php`. A identidade oficial foi adicionada em `2026_12_20_105314_add_exclusive_licensing_identity.php`.

| Estrutura existente | Vínculo atual | Intervenção aditiva proposta |
|---|---|---|
| `licensing_offers` e `licensing_items` | Uma oferta por curso de origem; item único por oferta e chave de origem. O campo `enabled` combina publicação comercial e catálogo. | Campos independentes de disponibilidade e aceitação global, com vigência das restrições por origem e escola. Histórico e data de vínculo preservados. |
| `school_licenses`, `course_licenses`, `licensed_contents` | Unicidade oferta/escola licenciada, curso/licença e proveniência por origem. IDs de escola compõem as chaves estrangeiras. | Reutilizar o direito de conteúdo existente. Provisionamento idempotente por escola/oferta, sem pedido. A data do vínculo distingue derivados existentes em uma restrição parcial. |
| `licensing_packages`, `licensing_orders`, `licensing_order_items` | Pacote exige oferta; versão por oferta/chave. Item exige pedido, oferta e pacote correspondente. | Pacotes globais versionados e concessões com destino escola, distinguindo pagamento, boas-vindas e operações administrativas. Congelar condições e política por concessão. |
| `license_credit_lots`, `license_credit_units` | Lote exige licença e item de pedido único. Unidade exige lote da mesma licença; ordinal único por lote. | Carteira única por escola com lotes e unidades globais próprios, inclusive quantidade personalizada sem pacote. Manter a origem identificável de cada concessão. |
| `license_credit_uses` | Uso único por matrícula/licença com FK de escola, licença e unidade. | Registrar uso global por matrícula/origem, unidade e lote da carteira da mesma escola. Uma unidade ativa por uso, com conservação do histórico após recuperação. |
| `license_credit_debts`, `license_credit_entries` | Dívida por unidade estornada com unidade de compensação; movimentos por licença e chave de operação única. | Livro global equivalente com remoção, estorno, compensação, expiração, razão e ator. Chave de operação e impressão dos parâmetros para efeito único. |
| `licensing_free_redemptions`, `licensing_claims` | Resgate por oferta/tipo/chave protegida de documento. Convite financeiro vinculado ao pedido. | Resgate de boas-vindas único na plataforma por documento e convite de cadastro próprio com validade, destinatário e consumo único. |
| `platform_settings` | Identidade oficial persistida. | Configuração dos modos de entrada, benefício e política global versionada, com habilitação independente de catálogo, vendas e matrículas. |

A carteira global começa vazia, inclusive para a escola parceira local. As estruturas e valores específicos continuam vinculados à origem financeira histórica. Matrícula, cancelamento, recuperação e estorno devem encaminhar para a modalidade registrada no consumo ou concessão. A elegibilidade global de escola com saldos, dívidas ou matrículas específicas depende de inventário e tratamento explícito. A migração deve conservar regras de validade e compensação e ser verificável por conciliação de unidades, usos, dívidas e movimentos antes e depois. O retorno operacional utiliza controles por operação para preservar registros financeiros e o acesso adquirido.

## 6. Arquivos de DEV-CG-01 e critérios de saída

| Arquivos previstos | Intervenção |
|---|---|
| `database/migrations/` (migration aditiva), `app/Models/LicensingOffer.php`, `database/factories/LicensingOfferFactory.php` | Persistir disponibilidade global independente da vitrine específica, partindo desabilitada. Manter seleção, teto, revisões e referências de origem. |
| `config/eduflow.php`, `app/Services/LicensingSettings.php`, `app/Services/LicensingOfferWriter.php` | Separar regras de catálogo, publicação da oferta específica e venda direta. Validar escola oficial, conteúdo, mídia e estado de origem. Manter SMTP, pacote e homologação como exigências das operações comerciais pertinentes. |
| `app/Services/LicensedCourseComposition.php`, `app/Services/CourseRecordWriter.php`, `app/Services/CoursePublishing.php` | Aproveitar validação de item e publicação no editor; apresentar itens em rascunho e mídia indisponível. A publicação de conteúdo selecionado deve ter confirmação própria. Verificar regressão da venda direta. |
| `app/Filament/Resources/Courses/Pages/ManageLicensing.php`, `resources/views/filament/resources/courses/pages/manage-licensing.blade.php` | Apresentar estados de licenciamento e venda direta, seleção de conteúdo e ação de disponibilizar. Ocultar configuração específica no piloto global. |
| `app/Filament/Pages/MyLicenses.php`, `resources/views/filament/pages/my-licenses.blade.php` | Consultar catálogo global sem pacote publicado e sem depender de saldo. A concessão do direito e importação serão completadas em DEV-CG-02. |
| `app/Http/Controllers/LicensingOfferController.php`, `app/Http/Controllers/PublicAssetController.php`, `app/Http/Controllers/LicensingClaimController.php`, `app/Services/LicenseActivation.php` | Verificar chamadas de disponibilidade e preservar controles da vitrine e aquisição específica durante a separação. |
| `tests/Feature/GlobalCreditsBaselineTest.php`, `LicensingOfferTest.php`, `ExclusiveLicensingTest.php`, `LicenseImportTest.php` | Atualizar expectativas de catálogo e implementar T01–T04, incluindo aula isolada, apostila isolada, mídia inválida, provedor não homologado, vendas pausadas e venda direta opcional. |

### Riscos identificados

- A mesma regra `available()` atende catálogo, capa, vitrine e aquisição. Alterá-la indiscriminadamente pode abrir uma venda ou resgate cuja integração está indisponível.
- `items()` altera `licensing_items` e pode descartar material inutilizável antes da checagem final. O catálogo global precisará identificar o item com problema e evitar efeitos de publicação do curso durante a validação.
- A retirada da oferta atual não impede importações com licença preexistente. A futura restrição deve ser aplicada no preparo, conclusão da cópia, atualização, duplicação e admissão de matrícula, mantendo o direito adquirido especificado no PDR.
- Suspender uma licença hoje congela validades específicas. Bloqueios de curso/escola no modelo global devem manter a validade do saldo global para os demais produtos.
- Usar `CreditLedger::grant()` diretamente para concessão manual exigiria item de pedido específico. A carteira própria resolve essa dependência e permite manter o histórico antigo e as condições financeiras independentes.
- A capacidade de combos muda de mínimo de saldos por licença para divisão inteira do saldo global pelo número de origens. O custo precisa continuar contando vínculos removidos do conteúdo visível e impedir admissão integral em caso de origem bloqueada.
- O banco SQLite dos testes de referência não comprova concorrência por último crédito ou corrida entre vínculo e primeira matrícula. Os testes de concorrência e conciliação das etapas futuras deverão usar banco isolado com travas reais.
- A base local não tem consumo, dívida, compras em trânsito nem matrículas anteriores. A compatibilidade com dados legados precisa de cenários sintéticos e inventário autorizado de cada ambiente antes de ativação real.

**Resultado de DEV-CG-00:** linha de base reproduzida e inventário local concluído. Os bloqueios atuais estão identificados, as intervenções de DEV-CG-01 a DEV-CG-07 permanecem como entregas do PDR.
