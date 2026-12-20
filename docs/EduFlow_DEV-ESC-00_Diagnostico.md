# EduFlow · DEV-ESC-00 — Diagnóstico da experiência da escola parceira

**Data** — 20 de dezembro de 2026  
**Referências** — [PRD da experiência da escola parceira v1.0](EduFlow_PRD_Escolas_Parceiras_v1.0.md), [PDR de créditos globais](EduFlow_PDR_Creditos_Globais_e_Gestao_de_Parceiros_v1.0.md) e [diagnóstico DEV-CG-00](EduFlow_DEV-CG-00_Diagnostico.md).

## 1. Revisão e ambiente

- A revisão `06e7058bb88b366ae2b47f012abb49c006b3a46d` coincide com o `HEAD`. O histórico desde `5028dbc` contém somente a inclusão do PDR de créditos globais. A árvore já continha o PRD da escola parceira, o diagnóstico DEV-CG-00 e seus testes de referência, ainda sem commit.
- Laravel 13.44.1, Filament 5.12.0, PHP 8.5, Pest 5.3.7 e Tailwind CSS 4. A interface administrativa existente usa Filament, tema EduFlow e seletor de escola no topo.
- A linha de base foi executada com SQLite em memória, factories, R2 simulado e fila simulada. Os marcadores de verificação de SMTP pertencem exclusivamente aos dados fictícios. Os créditos do teste são específicos por licença, como exige a implementação atual.
- O inventário local foi feito pelo Laravel Boost com consultas `SELECT`. Não houve teste de R2 externo, contato com provedor de pagamento ou envio real de comunicação. Os quatro PNGs mencionados na seção 12 do PRD não estão na pasta `docs` da árvore examinada.

## 2. Jornada reproduzida

O teste [PartnerSchoolExperienceBaselineTest.php](../tests/Feature/PartnerSchoolExperienceBaselineTest.php) complementa [GlobalCreditsBaselineTest.php](../tests/Feature/GlobalCreditsBaselineTest.php). O primeiro usa duas origens em rascunho, uma apostila visual protegida e um curso exclusivamente de vídeos, com um plano comercial de origem. A escola parceira é fictícia, licenciada, sem R2, SMTP e Chait próprios e com saldo zero.

| Passo | Resultado atual observado |
|---|---|
| Disponibilizar duas origens | Para aparecerem no catálogo atual, foram preparados dois pacotes gratuitos fictícios e marcado SMTP da origem como verificado. DEV-CG-00 demonstra o bloqueio sem pacotes. |
| Entrar como parceira | O catálogo exibe Auxiliar Administrativo e Informática com **Ver oferta**. A ação de criar curso não aparece sem licença adquirida. A tentativa direta retorna 404. |
| Simular o direito de importar, sem créditos | Duas `SchoolLicense` ativas são inseridas pela factory. Nenhum pedido ou crédito é criado. A importação atual recebe um direito existente como entrada. |
| Importar as duas origens | A apostila falha com `storage_required` e mantém rascunho pendente sem conteúdo. O vídeo conclui a cópia sem R2 próprio. Repetir o mesmo identificador de intenção do vídeo reutiliza a importação. Permanecem dois rascunhos de curso e saldo zero. |
| Conferir o plano comercial | O curso de vídeos recebe conteúdo licenciado, porém nenhum plano da origem. Ainda não existe modalidade de modelo comercial autorizado. |
| Preparar plano e publicar o vídeo | Um plano ativo com checkout fictício recebe a aula licenciada paga. A publicação é recusada por falta de R2 próprio, mesmo sem arquivos. A página pública responde 404. |
| Receber amostra de webhook | Envio simulado para a rota interna de uma integração em teste retorna 200 e `test: true`. O editor universal interpreta `customer`, `items[]` e `transaction.code` com associação de produto e oferta no mesmo item. Checkout nulo é aceito na amostra. Nenhum vínculo, lead, matrícula, lançamento ou envio é criado pelo teste. |
| Preparar vínculo do plano em rascunho | `PaymentOfferWriter` rejeita plano de curso ainda não publicado. `EnrollmentWebhookSettings::activate()` rejeita sem oferta elegível; o mapeamento interpretado permanece salvo. |
| Isolar a entrega | Após configurar R2 simulado, a publicação do curso de vídeos funciona e o outro curso permanece em rascunho. Uma concessão fictícia de 10 créditos específicos é feita para o vídeo. A tentativa de matrícula manual é recusada por ausência de SMTP ou Chait verificado. O saldo permanece em 10 e nenhum uso é criado. |
| Ativar webhook | Com curso publicado e vínculo salvo, a integração universal pode ser ativada sem SMTP ou Chait próprio. A ativação exige confirmação de que o provedor envia exclusivamente compras aprovadas. |
| Evento de estado desconhecido | A mesma amostra com `status.code = SYNTHETIC_PENDING` cria uma matrícula e um uso de crédito pelo webhook ativo, apesar de não representar venda aprovada. A resposta é 201. A repetição retorna 200 com `created: false`, preserva a matrícula única e o saldo específico em 9. Os jobs de entrega são capturados pela fila falsa. |

O último resultado caracteriza uma lacuna relevante para DEV-ESC-05. O mecanismo universal confia na filtragem de eventos pelo emissor e não interpreta `status.code`. A integração de licenciamento financeiro autenticada possui fluxo próprio. A homologação da Kavoo precisa demonstrar que o novo caminho filtra eventos, reconhece a conta e autentica a origem antes de processar qualquer item.

A jornada global 10 → 9 → 8 da seção 1 continua como critério de aceite futuro. A execução atual comprova a rejeição da matrícula manual sem entrega própria, a concessão indevida de um evento inconclusivo no webhook universal e a idempotência por transação nesse cenário específico.

### Resultados de verificação

| Execução | Resultado |
|---|---|
| `PartnerSchoolExperienceBaselineTest.php` | 1 teste, 54 asserções, aprovado |
| Linha de base CG e ESC, importação, licenciamento exclusivo, jornada, R2, e-mail transacional, configuração e produtos do webhook, matrículas licenciadas e experiência atual | 117 testes, 1.192 asserções, aprovados |
| `vendor/bin/pint --dirty --format agent` | Aprovado |

A execução conjunta atingiu o limite local de memória PHP de 128 MB na primeira tentativa. A repetição com `php -d memory_limit=512M vendor/bin/pest` concluiu a suíte selecionada. Não foi necessária alteração de configuração do projeto.

## 3. Inventário local somente leitura

| Indicador | Total local |
|---|---:|
| Escolas | 2 |
| Escolas classificadas como licenciadas | 1 |
| SMTP habilitado e verificado | 0 |
| Chait habilitado e verificado | 0 |
| Configurações R2 verificadas | 1 |
| Ofertas de licenciamento habilitadas | 0 |
| Direitos em `school_licenses` | 0 |
| Unidades de crédito | 0 |
| Webhooks de matrícula | 1 |
| Webhooks ativos | 0 |
| Mapeamentos de pagamento | 0 |
| Compras por webhook | 0 |
| Matrículas | 0 |

O inventário DEV-CG-00 detalha os vínculos financeiros específicos e permanece válido para a revisão examinada. A origem dos registros locais continua sem comprovação de correspondência com produção. Não foi feita validação de integridade de objetos externos nem inventário de produção.

Após os testes, uma nova consulta confirmou os totais locais de duas escolas, um curso, um webhook, zero licenças, unidades, mapeamentos, compras e matrículas.

## 4. Confronto com as entregas de créditos globais

| Entrega CG | Situação nessa revisão | Sobreposição com a experiência parceira |
|---|---|---|
| 00 | Diagnóstico e testes de referência existentes | Reutilizar cenário, inventário e chaves de origem. |
| 01 | Disponibilidade oficial ainda depende de pacote, SMTP e vendas | ESC-03 deve usar a disponibilidade independente. A venda direta e os pacotes específicos continuam com regras próprias. |
| 02 | Direito de conteúdo ainda deriva de licença adquirida; suspensão opera por licença | ESC-01 e ESC-03 precisam do direito de importação idempotente, do vínculo permanente e dos bloqueios definitivos do PDR. |
| 03 | Lotes, unidades e extrato específicos por licença; gestão parte de licenças vendidas | ESC-06 usa carteira global e deve incluir escolas sem licenças. Medição de armazenamento possui contabilidade própria. |
| 04 | Capacidade pelo menor saldo de cada licença ligada ao curso | ESC-04, ESC-05 e ESC-06 usam custo por origem, admissão pelo saldo da escola, recuperação e dívida conforme CG-04. |
| 05 | Convite de ativação amarrado ao pedido e benefício por oferta | ESC-04 depende da escola provisionada por convite ou entrada autorizada, com nome existente e retomada sem novo benefício. |
| 06 | Compra de pacotes específicos e destino financeiro vinculados à oferta | ESC-05 usa a automação de matrículas, com finalidade separada dos pacotes de créditos. ESC-06 encaminha a compra para pacotes globais elegíveis. |
| 07 | Comandos de conciliação e suíte do licenciamento anterior; nenhuma carteira global implantada | ESC-06 combina matriz E01–E22 com T01–T36 e piloto por fluxo. |

A primeira alteração de armazenamento e a primeira alteração de entrega podem evoluir sobre os serviços existentes enquanto as entregas de créditos avançam. A experiência de catálogo sem compra e a jornada de carteira global dependem operacionalmente de CG-01 a CG-05. A exposição de compras globais depende também de CG-06. Integrar as mudanças de capacidade e publicação uma só vez nos serviços centrais evita duas implementações de admissão e custo.

## 5. Mapa de impacto para DEV-ESC-01 a 06

| Área | Caminho existente e mudança prevista |
|---|---|
| ESC-01 — Configuração | `SchoolStorage`, `SchoolStorageSettings`, `SchoolStorageSetting`, `ManageStorage` e `SchoolResource` resolvem o R2 verificado por escola. Adicionar configuração global administrada pelo Super Admin e resolução pela finalidade e referência persistida. |
| ESC-01 — Arquivos | `CourseFiles`, `CourseImageEncoder`, `CoverVariants`, `MaterialPages`, `CertificateMedia` e `CertificateIssuer` fazem upload, variantes, validação e emissão no R2 próprio. Aplicar otimização e limite de bytes somente à personalização e separar as emissões. |
| ESC-01 — Leitura e revisão | `LicenseImport` e `LicensedMaterialMedia` copiam variantes físicas criptografadas. `LicensedCourseComposition::usable`, `CourseRecordWriter`, `PublicAssetController` e `CourseDuplication` dependem de caminhos locais. Resolver mídia central após autorizar o item local; manter caminho legado e histórico de revisão. Adaptar comandos de otimização e limpeza ao modelo de referências. |
| ESC-02 — E-mail | `SchoolTransactionalEmail` já renderiza nome, logo, URL de login e contato da escola. `SchoolIntegrationConnections` exige SMTP próprio, `EnrollmentWriter` restringe matrícula licenciada manual, `SendEnrollmentNotice` restringe o envio, `StudentAccessController` e `SendStudentRecoveryCode` usam a configuração própria para recuperação. Centralizar prontidão e transporte efetivo, revisar reenvio, `MyLicenses`, `ManageIntegrations` e demais indicadores. |
| ESC-03 — Catálogo | `ManageLicensing`, `LicensingOfferWriter`, `MyLicenses`, `LicenseImport` e `LicensedCourseComposition`. Ofertas atualmente usam `available()` também em operações comerciais. Tratar catálogo sem pacote como operação própria. Manifesto atual guarda item, chave e revisão; acrescentar modo comercial e revisão autorizada do modelo, intenção por item de lote e relações locais. |
| ESC-03 — Modelo | `CourseDuplication`, `CourseRecordWriter`, `Plan`, `Certificate`, `PlanUpsell` e relações de plano/conteúdo. A duplicação atual é da mesma escola e pode carregar dados de comércio local. Criar projeção explícita autorizada para a parceira, com planos inativos sem checkout, referências remapeadas e certificado por revisar. |
| ESC-04 — Assistente | `AdminPanelProvider`, `SchoolContextController`, `SchoolContext`, `SchoolResource`, `SchoolCapabilities`, `CoursePolicy`, `SchoolPolicy`, `CourseResource` e `EditCourse`. Seletor já existe; troca retorna à lista de cursos, não ao próximo passo. O formulário já gera slug na criação, valida unicidade e mantém o slug no rename pelo formulário. Persistir andamento por escola, sugerir alternativas livres, tratar escola antiga e validar identidade de contexto em cada ação. |
| ESC-04 — Vendas | `CoursePublishing`, `CourseRecordWriter`, `EditCourse`, `PlansRelationManager`, `PlanUpsell`, `PublicCourseController` e `PublicTrackingController`. A condição atual de R2 deve ser avaliada por arquivo. Preservar estados de revisão e admissão nos serviços, permitir salvar dados incompletos e mostrar resumo real por curso. |
| ESC-05 — Pagamento | `EnrollmentWebhookController`, `EnrollmentWebhookPayload`, `EnrollmentWebhookSettings`, `EditEnrollmentWebhook`, `ManageEnrollmentWebhooks`, `PaymentOfferMapping`, `PaymentOfferWriter`, `EnrollmentWriter`. Já há estratégia universal e par produto/oferta por item, teste de 15 min, referência de compra, resultados pendentes, reprocessamento e detecção de matrícula anterior licenciada. Acrescentar perfil Kavoo e validação real de aprovação, vínculo preparável em rascunho, escopo da conexão e conciliação com evidências. |
| ESC-06 — Painel | `OperationalOverview`, `CourseOverview`, `CourseAnalytics`, `Licensees`, `MyLicenses`, `LeadResource`, recursos de cursos e escolas, tema `resources/css/filament/admin/theme.css`. O widget operacional atual conta cursos publicados e rascunhos. Consultar pendências de compras e de entrega, saldo e vencimento globais, matrículas no mês e links públicos. Preservar autorizações, paginação e alertas contextuais. |

## 6. Proposta de migração e retorno operacional

### Armazenamento e conteúdo (ESC-01)

1. Criar estrutura aditiva de configuração de armazenamento global, destinos versionados e referências persistidas. Cada objeto identifica o destino efetivo, a chave, os bytes, a finalidade, a integridade e a versão. Manter a configuração R2 por escola e os campos de caminho atuais. Preservar as chaves estrangeiras e o isolamento existentes.
2. Criar revisões de mídia oficial imutáveis e associação do conteúdo local à revisão autorizada, vinculada à proveniência já registrada em `licensed_contents`. Implantar primeiro a capacidade de ler as duas representações. Para referências centrais, validar a escola, o conteúdo local, o plano ou amostra e o vínculo antes de resolver o objeto. Manter leitura por cópia local para o legado.
3. Escrever objetos novos no destino conforme finalidade apenas quando a configuração estiver verificada. Controlar limites de personalização no servidor com trava por escola, e efetivar substituição de referência e medição de bytes de forma atômica. Limpar somente gravações incompletas ou objetos comprovadamente sem dependência. Emitidos possuem destino e medição próprios.
4. Para cada mídia legada, conciliar origem, revisão, variantes e integridade; migrar somente com equivalência comprovada. Guardar a referência anterior, registrar sucesso/falha e comparar leitura e acesso antes de trocar a referência ativa. Importações e revisões novas devem rejeitar mídia inválida, preservando a revisão anterior e os direitos.
5. O retorno desabilita novas gravações globais e novas atualizações automáticas, mantém o leitor de referências já concedidas e reativa referência anterior comprovada quando disponível. Conservar arquivos e auditoria até validar retenção, cópias legadas e referências compartilhadas. Uma reversão de código que desconheça as novas referências após a ativação exigiria restaurar representações compatíveis; evitar remover as colunas e os objetos em operação.

### Entrega (ESC-02)

1. Adicionar configuração global verificável e escolha persistida de canal de e-mail por escola. Para escolas existentes, preservar preferência e transportes configurados. Para novas escolas elegíveis, usar global quando verificado.
2. Centralizar resolução do canal na prontidão, no envio de matrícula, recuperação e reenvio. Registrar canal efetivo e estado de entrega por tentativa, com limite por escola. O remetente global é autorizado; identidade e links continuam derivados da escola.
3. Transicionar entrega mantendo os jobs pendentes interpretáveis e as tentativas já registradas. Em falha, preservar matrícula e permitir reenvio dentro do limite. O retorno pausa novas mensagens do transporte global sem retirar ou debitar acessos; os registros e transportes individuais continuam válidos.

### Catálogo, vendas, créditos e pagamentos (ESC-03 a 06)

1. Reutilizar o vínculo permanente de CG-02 e separar modo global de crédito do legado. Criar modelo comercial autorizado e versionado com projeção explícita, nunca clonar registros de comércio entre escolas. Manifesto de importação inclui modo, revisão e intenção por curso; cada item tem transação e resultado próprios. Preservar rascunhos e revisão local ao avançar ou retomar.
2. Persistir progresso de configuração no escopo da escola e calcular próximos passos pelos dados atuais. Marcar escolas em operação como aptas a entrar no painel. Certificados novos começam com emissão desabilitada até confirmação da revisão específica de campos e arte. Certificados emitidos conservam snapshot e verificação.
3. Acrescentar escopo de conexão ao mapeamento de ofertas assistidas e manter os mapeamentos universais históricos no escopo atual. Detectar ambiguidades antes de migrar. A interpretação Kavoo deve validar origem, aprovação, conta, transação e par de item. Manter a chave da compra estável e resultado por item para conciliação e reprocessamento.
4. Reutilizar migração e conciliação da carteira global do DEV-CG-00. É necessário comprovar o histórico de saldos, usos, estornos e dívidas antes de habilitar cada escola. Bloquear novas operações afetadas em caso de falhas mantendo estudo, histórico e acesso anterior. Desativar nova automação sem descartar compras pendentes nem repetir sucessos.
5. Habilitar o piloto com as configurações reais verificadas, separando matrícula manual, automação e aquisição de créditos. O retorno pode suspender cada operação com os controles previstos no PDR. Conservar os leitores dos legados e dados adicionados durante o piloto para reversão operacional sem perda de direitos.

## 7. Condições para as próximas entregas

- ESC-01: provar referências físicas únicas, autorização cruzada, falha e reversão de revisão, cota por bytes, leitura do legado e emissão revisada (E06–E10, E21).
- ESC-02: provar remetente global real autorizado, marca da escola, transporte próprio preservado, tentativa falha sem perder matrícula, recuperação e reenvio sem débito (E12, E21).
- ESC-03: executar CG-01/02 com catálogo sem pacote, dois cursos e saldo zero, lote misto, modelo incompleto e remapeamento de relações (E03–E05, E09).
- ESC-04: validar convite e retomada com CG-05, plano único elegível, amostra, publicação separada e estado do curso não selecionado (E01–E02, E10–E11).
- ESC-05: validar dados representativos da Kavoo e mecanismo real de verificação do emissor. Nenhuma transação em teste ou estado inconclusivo concede matrícula. Verificar itens parciais, repetição, mudança conflitante e escopo de conexão (E13–E17).
- ESC-06: conciliar carteira e matrícula com CG-03/04/06/07, executar matriz conjunta, conferir painel, links públicos e larguras 360/768/1280/1440 (E18–E22). O aceite real de concorrência requer banco de teste com travas reais.

**Resultado DEV-ESC-00:** inventário, reprodução isolada dos bloqueios e mapa de impacto concluídos. A implementação do novo fluxo corresponde às etapas DEV-ESC-01 a DEV-ESC-06. O aceite da jornada e a verificação externa continuam pendentes.
