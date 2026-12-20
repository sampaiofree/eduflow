# EduFlow • PDR de licenciamento exclusivo

**Versão 1.0 · 20 de dezembro de 2026 · Produto, engenharia e homologação**  
**Referência** [sampaiofree/eduflow · 9fc9648](https://github.com/sampaiofree/eduflow/commit/9fc96487e92253d7482bda30c1ce21c3f29ffacd) · DEV-LIC-00 a DEV-LIC-10

## 1. Resultado esperado

Um afiliado do Portal Jovem Empreendedor consegue adquirir os direitos de venda de um curso do EduFlow, configurar sua escola, acrescentar materiais, definir planos e preços e matricular alunos com marca própria. O EduFlow controla o catálogo de origem e os créditos. Cada escola administra sua operação comercial.

**Decisão central.** Manter a arquitetura multiescola e o painel Filament atual. Durante o piloto, apenas a escola oficial do EduFlow fornece licenças. Reutilizar as telas completas de cursos, planos, certificados, integrações e alunos para a operação do EduFlow. O superadministrador pode oferecer um curso para licenciamento, para venda direta ou para ambos.

**O que muda para o afiliado.** Em Cursos, a ação principal passa a ser **Criar curso licenciado**. A escola começa por uma licença do catálogo oficial. Depois da importação, usa os editores atuais. Pode incluir quantas aulas, módulos e apostilas próprias desejar, respeitados os limites técnicos de cada envio. Não pode criar um produto independente nem conceder a outra escola direitos sobre o curso.

**Critério de sucesso do piloto.** Demonstrar o percurso completo de um parceiro até a primeira matrícula e a recompra. Acompanhar tempo até a primeira publicação, escolas com primeira matrícula, bloqueios por R2 ou canal de entrega, consumo e recompra por licença. Separar créditos gratuitos dos pagos e contar escolas distintas. O piloto gratuito mede ativação e uso. A validação da receita depende da venda paga homologada.

### Escopo e precedência

Este PDR altera as permissões previstas no [MVP v1.0](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/docs/EduFlow_Licenciamento_MVP_v1.0.txt). Preservar RN01–RN20 onde compatíveis. A configuração de produtora em RN02 passa a ser exclusiva do EduFlow. RN07 admite destinos licenciados e complementos próprios. RN09 e RN10 continuam regendo vínculo e custo. A publicação de planos ganha uma exigência adicional na seção 5.

- **Aprovado** — EduFlow com todos os recursos, licenciada com autonomia comercial e conteúdo complementar, independente reservada para o futuro, licença permanente, bloqueio de plano pago sem conteúdo licenciado e proibição de sublicenciar.
- **Proposta técnica** — identificação da escola oficial, tratamento do legado, experiência sem licença e validação detalhada de plano descritos abaixo. Esses pontos orientam a implementação e precisam ser conferidos no piloto.
- **Fora desta entrega** — marketplace de terceiros, comissão de afiliado, criação livre de escolas por cadastro público independente, assinatura ilimitada, transferência de saldo, cobrança de transações da Kavoo e habilitação do SaaS aberto. Nenhuma mudança nas contas dos afiliados do Portal JE é necessária para testar o convite.

## 2. Diagnóstico do commit

A revisão foi estática. O quadro diferencia código encontrado, mudanças propostas e resultados de testes documentados pelo desenvolvedor. Os links apontam para a revisão analisada.

| Área | O que existe | Alteração necessária |
|---|---|---|
| Painel | `SchoolContext` seleciona a escola. O superadm acessa todas. `SchoolPolicy::create` restringe o cadastro administrativo ao superadm. | Identificar a escola oficial e respeitar o contexto em toda operação. |
| Permissão de produtora | `LicensingSettings::producerEnabled` consulta a chave global, o status e `licensing_producer_enabled`. `EditSchool` permite habilitar a escola selecionada. | Impedir múltiplas produtoras no piloto, inclusive por serviço e rota direta. |
| Curso independente | `CoursePolicy::create` admite usuário ativo. `CreateCourse` confere gestão da escola e cria rascunho livre. | Separar criação original, criação por licença e duplicação. |
| Oferta | `ManageLicensing` e `LicensingOfferWriter` já controlam seleção, teto de gratuidade, política, pacotes, vitrine e prévia. | Manter uma única interface e limitar operações de fornecimento ao contexto oficial. |
| Entrada | `LicenseActivation` confirma convite, vincula escola elegível ou provisiona uma. `MyLicenses::canAccess` exige licença existente. | Atribuir modalidade no servidor. Dar um caminho à escola que ainda não tem licença. |
| Cópia | `LicenseImport` prepara manifesto e executa cópia por fila. `CourseDuplication` preserva vínculos e procedência. | Conferir origem oficial e destino também na confirmação. Impedir duplicação de cursos livres na licenciada. |
| Conteúdos | O editor diferencia mídia licenciada de própria. Há teto de gratuidade e proteção dos arquivos da origem. | Manter os editores de complementos. Sinalizar a origem e validar a composição após alterações. |
| Planos | `CoursePublishing` verifica publicação geral. `CourseRecordWriter` valida plano, conteúdo e associações. | Não localizei uma garantia por plano ativo de ao menos um item pago licenciado e disponível. Implementar a regra em todos os caminhos. |
| Créditos | `EnrollmentWriter` usa `CreditLedger` e `LicenseBalance`. Há controle por lotes, usos, extrato, dívidas e recuperação. | Preservar o motor. Centralizar a administração no EduFlow e impedir matrículas sem vínculo válido. |
| Financeiro | Adaptador normalizado, eventos, reprocessamento, estornos, convite e separação entre pacote e matrícula. | Homologar o provedor real antes de vender pacotes pagos. Não alterar o fluxo de matrícula dos alunos sem necessidade. |

### Duas diferenças importantes em relação à discussão inicial

1. **R2.** A cópia de apostilas licenciadas usa o armazenamento da própria licenciada. A origem fornece as páginas e a aplicação grava a cópia protegida no destino. Manter esse desenho. A publicação do curso para alunos exige R2 validado até se o curso contiver apenas vídeos.
2. **Consumo.** A cobrança ocorre por matrícula e considera todas as licenças distintas do curso. A escolha de itens do plano não reduz o débito. O cadastro de lead e o acesso a uma amostra autorizada continuam gratuitos.

## 3. Modalidades e autorização

| Capacidade | EduFlow oficial | Licenciada | Independente |
|---|---|---|---|
| Disponibilidade | Uma escola, operada pelo superadm | Padrão das novas escolas | Desabilitada para novas ativações |
| Criar curso do zero | Sim | Não | Previsto para abertura futura |
| Vender diretamente aos alunos | Sim | Sim, em derivados válidos | Preservar capacidades existentes no código |
| Emitir licenças e gerir pacotes | Sim | Não | Sujeito a futura habilitação |
| Adquirir licença | Sem autolicença. Nenhum outro fornecedor ativo no piloto | Sim, do catálogo oficial | Fora do piloto |
| Adicionar material próprio | Sim | Sim, dentro de um derivado | Preservar implementação |
| Configurar planos, marca, certificados, alunos e integrações | Sim | Sim, na própria escola | Preservar implementação |
| Duplicar | Originais e derivados conforme a origem | Somente derivados da própria escola | Fora do piloto |
| Administrar créditos | Políticas, ofertas, licenças e conciliação | Saldo, extrato, recompra e ações normais de matrícula | Fora do piloto |

### Modelo técnico recomendado

- **Uma identidade oficial.** Usar um registro único de configuração da plataforma com referência `official_school_id` à escola existente, chave estrangeira e exclusão restrita. A linha de configuração tem chave fixa e atualização transacional. O ID pode apontar para uma escola existente validada ou para uma criada pelo superadm. Evitar identificação por nome, slug, usuário, primeiro registro ou ID fixo no código.
- **Uma modalidade efetiva.** Para escolas comuns, propor `schools.operating_mode` com valores `licensed` e `independent`. Derivar `official` exclusivamente do ID oficial. Não criar um segundo marcador de escola oficial. Campo ausente em registros anteriores significa classificação pendente durante a transição. Não é uma modalidade comercial. A configuração de `independent` permanece indisponível na interface, nas requisições e nos serviços do piloto.
- **Uma decisão de autorização.** Centralizar as capacidades em serviço de domínio, por exemplo `SchoolCapabilities`. Distinguir `createOriginal`, `importLicensed`, `duplicateCourse`, `manageLicensing` e `manageCredits`. O resultado combina escola ativa, contexto, autorização do usuário, modalidade e operação. Para operações administrativas da fornecedora exigir superadm ativo **e** escola oficial selecionada. A vitrine pública e os processos de fila usam identidade da escola e regras de negócio, sem depender de uma sessão administrativa.
- **Compatibilidade.** Reaproveitar `licensing_producer_enabled` como habilitação operacional adicional. No piloto, o campo isolado nunca concede o papel de fornecedor. Restringir `setProducerEnabled`, `SchoolPolicy::manageLicensingProducer`, `LicensingContext`, políticas de ofertas e licenças e mapeamentos financeiros. Impedir que o editor comum grave a modalidade ou o ID oficial.
- **Sem abertura acidental.** A modalidade da escola independe das chaves de venda, importação e matrícula. Desligar o licenciamento não libera criação livre. Sem escola oficial configurada, bloquear novas ofertas e importações do piloto, registrar a pendência e preservar acessos concedidos. Não oferecer alternância para SaaS aberto neste ciclo.
- **Troca de contexto.** Exibir sempre a escola ativa no topo. Validar novamente a escola no envio das ações Livewire e nas gravações. Se o superadm abrir outra escola em uma segunda aba, recusar o formulário antigo e pedir recarga. Não selecionar automaticamente outra escola ao falhar a autorização.

**Exemplo de suporte.** Bruno seleciona a escola de João. Ele pode auxiliar João a configurar os planos e o R2. Criar um curso original ou habilitar João como fornecedor continua bloqueado. Para cadastrar um novo curso de origem, Bruno volta à escola oficial.

## 4. Experiência do superadministrador e da escola

### 4.1 EduFlow oficial

Usar o seletor atual com identificação **EduFlow · Oficial**. A navegação reutiliza **Cursos**, **Licenciados**, **Configurações** e as demais áreas. O atalho **Licenciamento** no curso abre `ManageLicensing`. A gestão de créditos fica em **Licenciados** e nas configurações de cada oferta. Evitar um segundo CRUD de cursos, uma carteira global ou um painel Filament paralelo.

| Objetivo do curso de origem | Como operar |
|---|---|
| Somente licenciar | Preparar o curso em rascunho com os itens elegíveis publicados. Configurar a oferta, habilitar ao menos um pacote e publicar a vitrine. A página do aluno fica indisponível. Nenhum plano de aluno é obrigatório. |
| Somente venda direta | Publicar o curso pelo fluxo normal e manter desabilitada a oferta de licença. Alunos próprios não consomem créditos de revenda. |
| Ambos | Publicar o curso para alunos e a oferta de licenciamento separadamente. Alterações de preço de um canal não afetam o outro. |

A oferta usa o link estável `/licenciamento/oferta/{publicKey}`. O método `publicOffer` aceita origem não arquivada. Validar a venda apenas por licenciamento com teste de rota e conferir a mídia antes de expor a oferta. Arquivar a origem fecha a entrada pública. Desativar a oferta interrompe novas aquisições. Preservar as cópias e obrigações anteriores. Não retirar itens já importados quando mudar a seleção.

Na edição, separar visualmente **Venda ao aluno** e **Licenciamento**. Exibir estado e link de cada canal. Manter no cadastro todo o conjunto de funções do EduFlow. Cursos que já receberam material licenciado nunca podem fornecer licenças. Cursos com oferta de origem não podem receber conteúdo de terceiros.

### 4.2 Escola licenciada

| Momento | Experiência proposta |
|---|---|
| Parceiro chega pelo Portal JE | Abre o link da oferta oficial e seleciona um pacote gratuito ou pago. O vínculo é feito com a escola, sem exigir integração de usuários com o Portal JE. |
| Primeiro acesso | Confirma o e-mail. Se precisar, cria senha e recebe uma escola licenciada provisória. Quem já tem conta entra com a identidade correspondente e escolhe a escola elegível quando houver mais de uma. |
| Escola sem licença | Em Cursos, exibir “Escolha um curso do EduFlow para começar” e **Ver cursos disponíveis**. Mostrar somente ofertas oficiais disponíveis, com links atuais. Se nenhuma estiver aberta, explicar a indisponibilidade. |
| Escola com licença | **Criar curso licenciado** abre **Minhas licenças**. Exibir **Criar curso completo** e **Escolher conteúdos**. Oferecer outra compra pelo link da oferta, quando disponível. |
| Cópia concluída | Mostrar o rascunho com indicação **Licenciado**, origens e saldo. Abrir o editor atual, com materiais, planos, certificados e configurações comerciais. |
| Venda e matrícula | Exibir custo antes de confirmar. Permitir matrícula manual ou checkout externo conforme o plano e os canais existentes. Mostrar falta de saldo e link de recompra, sem expor detalhes financeiros ao aluno. |

**Escopo do catálogo.** A lista de ofertas para quem está sem licença é uma proposta de navegação para evitar uma tela sem saída. Pode ser uma seção de Cursos com consulta paginada às ofertas oficiais. Reutilizar o critério de elegibilidade da vitrine e a URL pública. Não exibir ofertas em rascunho, fornecedores externos ou pacotes pagos ainda indisponíveis.

**Mensagens de interface**

- “Criar este curso não gasta créditos. Cada nova matrícula usa 1 crédito de Auxiliar Administrativo.”
- “Configure o armazenamento da escola para copiar as apostilas. Depois, tente novamente.”
- “O Plano Básico precisa incluir pelo menos uma aula ou apostila paga do EduFlow.”
- “Sem créditos para novas matrículas. Seus alunos continuam com acesso.”
- “Este curso utiliza duas licenças. Cada matrícula consome 1 crédito de Administrativo e 1 de Excel.”

## 5. Regras do produto licenciado

### 5.1 Criação, cópia e autoria

| ID | Regra verificável |
|---|---|
| EF01 | A licenciada inicia um curso por uma licença oficial da própria escola ou por duplicação de derivado autorizado. Negar criação livre no menu, URL, ação Livewire e serviço. Manter a criação interna do rascunho de importação. |
| EF02 | Autorizar apenas itens elegíveis da oferta. Seleção vazia, item de outra oferta e reenvio do mesmo comando não criam um novo curso utilizável. Uma nova intenção explícita de criar outro produto tem identificador próprio. |
| EF03 | A licença pode originar vários cursos. Antes da primeira matrícula o curso pode reunir outras licenças oficiais da escola, com confirmação do custo total. Depois de qualquer matrícula, mesmo cancelada, permitir apenas origens já vinculadas. Cadastro de lead não conta. |
| EF04 | O vínculo em `course_licenses` é permanente. Remover todos os itens do rascunho não torna o produto independente. Em `licensed_contents`, conservar proveniência e teto para cada cópia existente. A duplicação herda vínculos mesmo quando não restam itens daquela licença. |
| EF05 | A cópia nasce em rascunho, sem matrícula, histórico de primeira matrícula, novo lote ou saldo adicional. Uma duplicação sujeita à revisão comercial continua exigindo confirmação antes da publicação. |
| EF06 | Conteúdo próprio é permitido sem limite comercial por quantidade. Permitir módulos, aulas por URL válida, apostilas visuais, organização e escolha de planos. Não dar à licenciada poder de editar a mídia licenciada, substituir a origem ou sublicenciar. Proteger também importações em lote e troca de tipo. |
| EF07 | Marcar os itens como **EduFlow** ou **Da escola** usando a origem persistida. A permissão de gratuidade segue a ordem público, após cadastro e pago. O destino pode restringir. Uma aula autorizada somente para pagantes nunca vira amostra. |
| EF08 | Atualização exige ação explícita e preserva o identificador local e os planos. Repetir a mesma revisão não duplica. Mudança incompatível de teto exige ajuste. Uma exclusão na origem não apaga a cópia já entregue. |
| EF09 | Na criação e na confirmação da fila, revalidar fornecedor, escola de destino, autorização do ator, vínculo, estado, dívida, revisão dos itens, armazenamento e histórico de matrícula. Nunca aceitar IDs de escola, custo ou proveniência enviados como verdade pelo navegador. |

**R2 e mídia.** Vídeo próprio por URL do YouTube ou Vimeo pode ser cadastrado individualmente sem upload. A importação licenciada exclusivamente de vídeos dispensa a cópia de arquivos. A importação em lote do editor possui verificação própria de armazenamento. Para apostilas, exigir R2 validado na escola que grava os arquivos e, ao copiar, também na origem. A fila deve manter as páginas protegidas no destino, mesmo com URL pública de mídia configurada. Evitar expor caminhos e URLs brutas nas respostas administrativas. A reprodução por plataforma externa continua sujeita à disponibilidade do vídeo.

No erro `storage_required`, oferecer configurar e tentar novamente na mesma operação. Se a versão do armazenamento mudar durante a cópia, descartar a tentativa com segurança e exigir nova validação. Limpar apenas arquivos temporários da operação, sem tocar na cópia anterior. O rascunho pendente não aparece na listagem nem recebe matrículas. Manter `CoursePublishing::publish` com R2 verificado.

### 5.2 Publicação de planos e curso

**EF10 · Critério mínimo proposto para a regra aprovada.** Cada plano pago em comercialização de um derivado deve liberar pelo menos uma aula ou apostila licenciada do EduFlow por meio daquele plano. Contar somente item publicado, com mídia utilizável, `access_level=paid`, vinculado em `content_plan` ao plano avaliado, cuja cópia em `licensed_contents` corresponda a um vínculo permanente daquele curso e escola. Conferir a origem oficial pela licença. Usar a cópia local válida, sem exigir que o item ainda esteja à venda na origem.

Uma amostra pública, item após cadastro, certificado, título de módulo, item de outro plano, conteúdo próprio ou mídia em rascunho não atende ao mínimo. “Pago” inclui plano manual com preço, mesmo sem checkout. Não exigir percentual de conteúdo ou um item de cada origem. O custo por matrícula continua considerando todas as origens. O mínimo impede um plano inteiramente próprio, mas uma única aula licenciada ainda permite grande volume de complementos. Isso é compatível com a liberdade aprovada.

**EF11 · Produto sem plano.** Na licenciada, impedir que o curso inteiro seja publicado só com materiais próprios. Para uma vitrine sem plano, exigir pelo menos uma amostra licenciada publicada, utilizável e autorizada, além das regras normais de publicação. O curso de origem oficial está dispensado dessas exigências de derivado. O fluxo de oferta de licenciamento não deve obrigar a publicar o curso de origem para alunos.

**EF12 · Quando validar.** Permitir montagem incompleta no rascunho. A obrigatoriedade passa a valer antes de expor o curso e no estado final de cada alteração em curso publicado. Plano inativo pode ser preparado sem vínculo. O plano comercial não pode ser ativado no curso publicado antes da associação dos itens, salvo se tudo ocorrer em uma única transação validada ao final.

| Ponto de entrada | Contrato de implementação |
|---|---|
| `EditCourse::createManualPlan` | Hoje cria plano ativo e depois vincula os itens pagos. Adaptar para associar os itens antes de validar o conjunto final. Em curso publicado, usar plano inativo até a associação ou operação transacional dedicada. Não gerar plano ativo vazio. |
| `CoursePublishing::assertPublishable` | Usar serviço compartilhado de elegibilidade para verificar origem do produto e cada plano ativo. Informar os nomes dos planos a corrigir. |
| `CourseRecordWriter` e edição em lote | Revalidar após salvar, remover, despublicar, alterar acesso, desassociar ou substituir mídia e mudar status do plano. Se a operação retirar o último item válido, desfazer a transação e indicar como substituir. |
| Atualização e duplicação | Conferir vínculos após materialização e na republicação. Preservar o curso publicado anterior se a atualização falhar. |
| Página pública, barra fixa, certificados, upsell e checkout | Ocultar a compra indisponível e recusar acesso direto à ação comercial. Verificar tanto o plano de origem quanto o recomendado. Não esconder materiais já liberados ao aluno. |
| `EnrollmentWriter::store` | Depois de reconhecer repetições válidas e antes de criar uma nova matrícula, revalidar curso, plano e origens sob trava. Cobrir painel, API e webhook. Impedir que ausência de vínculo em uma licenciada seja interpretada como curso livre. |

**Evitar uma referência circular.** A tela convencional pode salvar um plano inativo, permitir selecionar conteúdos pagos e só depois ativar. O atalho de primeiro plano executa as etapas juntas. Para trocar o único conteúdo licenciado do plano, incluir o substituto antes de retirar o antigo ou salvar a troca numa única operação.

**Preservação de acesso.** A validação de novas vendas não participa da autorização de leitura de uma matrícula existente. Como `CourseAccess` consulta os vínculos atuais do plano, bloquear remoções que tirariam material já concedido a alunos ativos ou suspensos sem substituição compatível. Para mudar substancialmente uma oferta, usar novo plano e manter as associações do anterior. Essa proteção é proposta para o piloto e não pressupõe que haja versões históricas de planos implementadas.

## 6. Créditos, matrícula e pagamentos

### 6.1 Operação do superadm

Em **Cursos → Licenciamento**, o superadm seleciona todo o conteúdo atual e futuro ou itens específicos, define limites de amostra, política de recuperação, capa e pacotes. Em **Licenciados**, busca a escola, filtra por oferta e estado, consulta lotes, consumo por curso, saldo, extrato, pendências, reenvio de convite, reprocessamento e suspensão ou reativação. Manter a projeção comercial sem expor os alunos, preços internos ou dados de outra escola.

Em **Minhas licenças**, a licenciada acompanha seus créditos, vencimentos, cursos, consumo e recompra. A escola não edita o saldo. A política é definida pelo EduFlow e executada automaticamente pelos serviços em todos os canais. Nenhum ajuste administrativo deve sobrescrever quantidades diretamente. Não incluir um editor manual de saldo sem regras próprias de concessão, reversão e auditoria.

### 6.2 Preservar o motor atual

| Evento | Efeito esperado |
|---|---|
| Configuração | Um benefício gratuito ativo por produto. Pacote de 1 a 10.000 créditos, validade opcional de 1 a 3.650 dias. Preservar condições da aquisição em cada lote. |
| Resgate e compra | Resgate gratuito uma vez por documento e oferta de origem. Convite verificado antes da concessão. Recompra gera novo lote na mesma licença da escola. A validade começa na disponibilização do lote. |
| Sem cobrança | Cadastro de lead, amostra autorizada, criação, duplicação, importação, edição, reenvio de acesso e reativação da mesma matrícula suspensa. |
| Nova matrícula | Um crédito de cada licença distinta do curso, inclusive se o plano só incluir material de uma delas. Outra matrícula em outro plano é nova concessão. Não duplicar em repetição da mesma solicitação. |
| Consumo | Primeiro o vencimento mais próximo. Unidades sem validade por último. Preservar desempates de `LicenseBalance::next` e o calendário da política. Não estender lotes anteriores por recompra. |
| Saldo insuficiente | Sem saldo em qualquer licença, nenhum débito ou matrícula daquele curso. Manter edições e acessos. Saldo zero sem dívida permite importar se a licença estiver ativa e a operação habilitada. |
| Suspensão de matrícula | Suspender acesso não devolve crédito. Reativar a mesma matrícula não gera novo débito. Cancelamento é terminal e mantém histórico. |
| Recuperação | Por padrão, até dez dias corridos, uma recuperação por crédito inclusive gratuito, sem certificado emitido. Aplicar a política do lote. Mostrar a previsão e o motivo antes de cancelar. |
| Novo prazo | Usar o mais distante entre vencimento vigente e data da recuperação acrescida de sete dias. Crédito sem prazo permanece sem vencimento. Somente a unidade recuperada muda. |
| Suspensão de licença | Exigir motivo, registrar ator, congelar prazo remanescente, impedir compra destinada à licença suspensa, importação e novas matrículas. Manter edição e alunos anteriores. Retomar prazos na reativação. |
| Estorno do pacote | Reverter o lote pertinente, preservar acessos anteriores, compensar usos e registrar dívida quando aplicável. Bloquear novas importações e matrículas enquanto houver dívida. Permitir recompra para compensá-la se a licença estiver ativa. |

**Exemplo obrigatório para homologação**

Uma escola possui 20 créditos de Administrativo e 5 de Excel. O curso A usa somente Administrativo. O curso B combina as duas licenças. Os dois cursos competem pelo mesmo saldo de Administrativo.

| Ação | Administrativo | Excel | Resultado |
|---|---:|---:|---|
| Importar e duplicar A | 20 | 5 | Nenhum consumo |
| Matricular uma pessoa em A | 19 | 5 | Uma matrícula |
| Matricular em B, em plano com apenas uma aula licenciada de Administrativo e seus complementos | 18 | 4 | Uma matrícula e dois débitos |
| Matricular mais quatro pessoas em B | 14 | 0 | Capacidade de B esgotada |
| Tentar outra matrícula em B | 14 | 0 | Recusa integral da matrícula |
| Matricular em A | 13 | 0 | A continua disponível |

Mostrar o custo completo antes de adicionar outra licença e antes da matrícula. A capacidade do curso é o menor saldo utilizável entre suas licenças. Não somar saldos repetidos ao consolidar cursos.

### 6.3 Aquisição e integração

1. O EduFlow divulga o link da oferta oficial. A publicação exige itens elegíveis, SMTP da produtora habilitado e testado e pacote disponível. A oferta gratuita funciona sem habilitar o provedor pago.
2. O interessado resgata o benefício ou paga no checkout externo. A página de retorno não libera créditos. O pagamento depende de evento autêntico, conta, moeda, valor, identidade do produto e da oferta segundo o mapeamento vigente.
3. Preservar a verificação por convite de uso único com prazo de 30 minutos. Para usuário conhecido, exigir a conta correspondente. Para novo, provisionar escola licenciada. Bloquear a própria fornecedora, escola inativa, destino de outro usuário ou modalidade não elegível. Revalidar no momento de conceder.
4. `LicenseActivation` e `CreditLedger` concedem uma única vez por item elegível. Manter o pedido se o envio falhar. Reenviar sem criar lote adicional. Proteger o resgate simultâneo do mesmo documento.
5. No webhook, separar `purpose=licensing` para pacotes oficiais e `purpose=enrollment` para os planos de cada escola. Preservar mapeamentos anteriores. Em pedidos mistos, processar por item. Dentro de uma matrícula multilicenças o débito é integral. Itens independentes podem ter resultados diferentes.
6. Se um checkout externo gerar compra sem cobertura, registrar pendência por item e permitir reprocessar após regularização, sem duplicar matrículas concluídas. Pagamento ambíguo, estorno parcial sem identificação e divergência de destino exigem conciliação. Não criar créditos por inferência.
7. Durante a pausa de vendas, manter tratamento de reversões e reconciliação de obrigações anteriores. Distinguir item já admitido de um item novo enviado em transação antiga. A identidade oficial vale também na fila, no reprocessamento e na concessão. Não descartar eventos financeiros de fornecedores legados com obrigações pendentes.

Para a primeira matrícula manual licenciada, exigir SMTP ou Chait da escola habilitado e verificado. Falha de envio após a confirmação permite reenvio sem custo. Não transferir credenciais do EduFlow para a escola. O Chait e o webhook de matrícula do aluno não substituem a confirmação de aquisição de créditos.

## 7. Migração e proteção da operação existente

**Não presumir qual registro representa o EduFlow.** O Portal JE é o canal inicial de parceiros. Isso não determina o ID da escola oficial. O commit não informa a situação do banco em produção.

| Conjunto encontrado | Tratamento proposto |
|---|---|
| Escola candidata a oficial | Conferir ID, responsáveis, acessos, cursos, armazenamento e obrigações. Associar explicitamente em operação auditada. Não promover automaticamente quem já tenha a flag de produtora. |
| Escola nova por convite ou criação administrativa comum | Atribuir `licensed` no servidor, mesmo se o formulário omitir ou tentar alterar a modalidade. |
| Escola anterior com derivados oficiais válidos | Classificar após verificar as origens, alunos, planos e integrações. Preservar IDs, lotes e vínculos. |
| Escola com cursos próprios ou histórico misto | Não classificar em massa. Inventariar cursos e compromissos. Preservar operação anterior durante análise, sem liberar criação adicional pelo piloto. Não inventar licença, reatribuir propriedade ou cobrar matrículas retroativamente. |
| Outra produtora, convite ou pedido em processamento | Bloquear novas ofertas no piloto. Conciliar pedidos e preservar obrigações anteriores. Não trocar o fornecedor histórico de um lote. |
| Escola antiga sem classificação | Não expor novas funções de produtora ou criação livre. Resolver a classificação antes de incluí-la no piloto. Manter suporte, matrículas já concedidas e leitura dos dados. |

### Procedimento de implantação

1. **Inventário sem gravação.** Relatório por escola com contagem de originais, derivados, fornecedores, ofertas ativas, solicitações em fila, matrículas, planos sem item elegível, licenças, créditos e dívidas. Listar divergências de primeira matrícula e vínculos indevidos. Usar IDs internos e contagens.
2. **Preparação.** Testar restauração em base isolada. Aplicar migração aditiva. Propor comando com simulação por padrão e aplicação explícita por ID. Quando necessário, executar `eduflow:backfill-first-enrollment` após validar o relatório. Um registro sem evidência suficiente exige revisão antes de aceitar origem adicional.
3. **Configuração.** Registrar uma escola oficial, conferir unicidade transacional, acessos do superadm e estado operacional. Impedir exclusão ou troca silenciosa da escola oficial. Uma mudança de fornecedor com obrigações vivas exige migração separada. Não associar administradores comuns ao contexto oficial no piloto.
4. **Ativação gradual.** Em homologação, habilitar o módulo e testar o catálogo. Liberar primeiro importação e matrícula com dados controlados. Habilitar aquisições gratuitas em ambiente controlado com o provedor pago desligado. Para um piloto fechado, limitar no servidor quem pode resgatar ou adquirir. Um link compartilhável sozinho não limita a audiência.
5. **Conferência.** Comparar inventários, saldos, identificadores e amostras de acesso antes e depois. Validar fila, agendamento, entrega, tela da escola e matrícula do aluno. Verificar locks reais e restaurabilidade antes da abertura.

### Pausa e reversão

| Chave existente | Efeito a conferir |
|---|---|
| `EDUFLOW_LICENSING_ENABLED` | Controle geral do módulo. Desligá-lo não pode habilitar criação livre nem dispensar débito em cursos vinculados. |
| `EDUFLOW_LICENSING_SALES_ENABLED` | Suspender novas aquisições. Separar pedidos previamente admitidos, reentregas e reversões. |
| `EDUFLOW_LICENSING_IMPORTS_ENABLED` | Impedir novas cópias. Revalidar tentativas em andamento antes de gravar. |
| `EDUFLOW_LICENSING_ENROLLMENTS_ENABLED` | Impedir novas matrículas licenciadas. Preservar leitura, reenvio, cancelamento e operações sobre matrículas anteriores. |
| `EDUFLOW_LICENSING_PAID_PROVIDER_VERIFIED` | Manter desligada até homologação real. Após vender, pausar novas vendas pela chave de vendas e preservar a recepção de eventos financeiros necessários. |

Manter estável `EDUFLOW_LICENSING_DOCUMENT_KEY`. Não gravar segredos em logs ou documentação de implantação. Monitorar `eduflow:reconcile-licensing-operations` a cada minuto e `eduflow:reconcile-licensing-credits` a cada hora. Registrar falhas de cópia, pendências, discrepâncias de extrato e tempo de fila.

Se houver cobrança incorreta, pausar a operação afetada, conservar eventos e conciliar por item antes de retomar. A reversão deve manter guardas de exclusividade, dados, extrato e acessos. Não retornar a uma versão que volte a permitir criação livre sem proteção equivalente. Não apagar migrações, regenerar a chave, recadastrar lotes ou usar o desligamento das flags como troca de modelo comercial.

## 8. Plano de desenvolvimento

Usar uma sequência própria para a adaptação. Os números DEV-LIC-00 a DEV-LIC-10 identificam a entrega anterior. Cada etapa abaixo termina com evidência reproduzível, arquivos alterados, testes, riscos e pendências. Avançar uma etapa por vez.

| Etapa | Entrega | Critério de saída |
|---|---|---|
| DEV-EF-00 | Diagnóstico da revisão atual, inventário somente leitura, identificação dos fluxos de criação, cópia, publicação, concessão e débito. Comparar testes de referência. | Relatório de impacto por escola, divergências em relação a este commit e resultado reproduzível da linha de base. Nenhuma escrita em produção. |
| DEV-EF-01 | Identidade oficial, migração aditiva, capacidade por escola, bloqueio de habilitação paralela e preservação do legado. | T01–T05 e T30. Testes em modo piloto e regressão do modo anterior isolados. |
| DEV-EF-02 | Contexto do superadm, acesso a cursos completos, ofertas, pacotes, gestão e vitrines. | T06–T09. Demonstrar licenciamento sem plano do aluno e os três cenários comerciais. |
| DEV-EF-03 | Ativação da licenciada, estado vazio, atalhos e bloqueio de criação livre. | T10–T13. Parceiro inicia pelo convite e chega ao editor apenas com produto licenciado. |
| DEV-EF-04 | Restrições por origem, cópia, duplicação, complementos e isolamento de mídia. | T14–T18. Uma cópia falha pode ser retomada sem duplicar saldo ou vínculos. |
| DEV-EF-05 | Validador compartilhado de composição, plano manual, alterações em lote, área pública e entrada de matrícula. | T19–T23. Demonstrar que a validação não impede montar um plano válido nem derruba acessos existentes. |
| DEV-EF-06 | Gestão central, cobrança em todos os canais, eventos financeiros e reconciliação. | T24–T29 e T31. Provar consistência financeira em banco com travas reais. |
| DEV-EF-07 | Regressão, ensaio da migração e reversão, dispositivos, piloto gratuito e relatório de prontidão do pago. | T32–T36. Relatar separadamente o que foi testado com simulador e o que foi homologado externamente. |

### Mapa de intervenção no código

Os links abaixo usam o SHA revisado. Os nomes de componentes novos neste PDR são sugestões. Reaproveitar os serviços e as tabelas em uso sempre que possível.

| Responsabilidade | Arquivos principais |
|---|---|
| Escola, contexto e autorização | [School](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Models/School.php) · [SchoolContext](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Services/SchoolContext.php) · [SchoolPolicy](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Policies/SchoolPolicy.php) · [LicensingContext](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Services/LicensingContext.php) · [LicensingSettings](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Services/LicensingSettings.php) · [EditSchool](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Filament/Resources/Schools/Pages/EditSchool.php) |
| Cursos e duplicação | [CoursePolicy](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Policies/CoursePolicy.php) · [CourseResource](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Filament/Resources/Courses/CourseResource.php) · [ListCourses](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Filament/Resources/Courses/Pages/ListCourses.php) · [CreateCourse](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Filament/Resources/Courses/Pages/CreateCourse.php) · [EditCourse](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Filament/Resources/Courses/Pages/EditCourse.php) · [CourseDuplication](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Services/CourseDuplication.php) |
| Oferta e canais | [ManageLicensing](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Filament/Resources/Courses/Pages/ManageLicensing.php) · [LicensingOfferWriter](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Services/LicensingOfferWriter.php) · [LicensingOfferPolicy](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Policies/LicensingOfferPolicy.php) · [LicensingOfferController](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Http/Controllers/LicensingOfferController.php) · [PaymentOfferWriter](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Services/PaymentOfferWriter.php) · [EnrollmentWebhookSettings](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Services/EnrollmentWebhookSettings.php) |
| Ativação e cópia | [LicenseActivation](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Services/LicenseActivation.php) · [MyLicenses](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Filament/Pages/MyLicenses.php) · [LicenseImport](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Services/LicenseImport.php) · [CopyLicensedCourse](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Jobs/CopyLicensedCourse.php) · [LicensedMaterialMedia](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Services/LicensedMaterialMedia.php) |
| Conteúdo e publicação | [ContentsRelationManager](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Filament/Resources/Courses/RelationManagers/ContentsRelationManager.php) · [PlansRelationManager](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Filament/Resources/Courses/RelationManagers/PlansRelationManager.php) · [CourseRecordWriter](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Services/CourseRecordWriter.php) · [CoursePublishing](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Services/CoursePublishing.php) · [Content](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Models/Content.php) |
| Matrícula e acesso | [EnrollmentWriter](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Services/EnrollmentWriter.php) · [CourseAccess](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Services/CourseAccess.php) · [PublicCourseController](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Http/Controllers/PublicCourseController.php) · [PlanUpsell](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Services/PlanUpsell.php) |
| Gestão e financeiro | [Licensees](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Filament/Pages/Licensees.php) · [SchoolLicensePolicy](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Policies/SchoolLicensePolicy.php) · [CreditLedger](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Services/CreditLedger.php) · [LicenseBalance](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Services/LicenseBalance.php) · [LicensingPaymentEvents](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Services/LicensingPaymentEvents.php) |
| Dados e recuperação | [create_licensing_tables](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/database/migrations/2026_12_19_212733_create_licensing_tables.php) · [enforce_licensing_invariants](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/database/migrations/2026_12_19_220222_enforce_licensing_invariants.php) · [BackfillFirstEnrollment](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Console/Commands/BackfillFirstEnrollment.php) · [ReconcileLicensingCredits](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Console/Commands/ReconcileLicensingCredits.php) · [ReconcileLicensingOperations](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/app/Console/Commands/ReconcileLicensingOperations.php) |
| Evidências de referência | [LicensingJourneyTest](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/tests/Feature/LicensingJourneyTest.php) · [LicenseImportTest](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/tests/Feature/LicenseImportTest.php) · [LicensedEnrollmentTest](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/tests/Feature/LicensedEnrollmentTest.php) · [LicensingConcurrencyTest](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/tests/Unit/LicensingConcurrencyTest.php) · [pendencias.md](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/docs/pendencias.md) |

### Primeiro pedido para o dev

> Execute somente DEV-EF-00. Compare a revisão em uso com 9fc9648. Leia este PDR e as RN01–RN20 do MVP. Identifique onde nasce cada escola e cada curso, como o superadm atua em outra escola e quais caminhos alteram planos, vínculos, créditos ou a publicação. Gere um inventário de impacto somente leitura para os dados autorizados, sem dados pessoais. Se houver apenas dados de teste, marque o inventário real como pendente. Rode a linha de base em banco isolado e separe falhas anteriores de divergências novas. Entregue o mapa dos arquivos, a proposta de migração e as evidências. Não altere o comportamento da aplicação, não ative flags reais e não refaça DEV-LIC-00 a DEV-LIC-10.

## 9. Matriz de aceite

Os cenários são requisitos de verificação desta adaptação. Não representam testes executados nesta revisão.

| ID | Cenário | Resultado exigido |
|---|---|---|
| T01 | Duas operações tentam registrar escolas oficiais diferentes | Uma referência válida. A segunda operação falha sem substituir a primeira. |
| T02 | Administrador comum envia modalidade, ID oficial ou permissão de produtora por formulário ou chamada direta | Não obtém privilégios. A gravação administrativa indevida é recusada. |
| T03 | Superadm seleciona uma licenciada e tenta criar original ou conceder licença | Mesmas restrições comerciais da escola. Suporte normal disponível. |
| T04 | Troca de escola em outra aba durante edição ou confirmação | Pedido antigo recusado. Nenhuma gravação no contexto errado. |
| T05 | Módulo desligado, oficial ausente ou antiga flag de produtora em outra escola | Nenhuma escola adicional vira fornecedora ou ganha criação livre. |
| T06 | Oficial cadastra curso em rascunho com itens publicados e pacote gratuito, sem plano de aluno | Vitrine de licença funciona. Página comum do curso permanece indisponível. |
| T07 | Oficial vende diretamente e licencia o mesmo curso | Preços, alunos, planos e pacotes independentes. Aluno direto sem débito de revenda. |
| T08 | Escola licenciada tenta sublicenciar ou transformar derivado em origem. Produtora tenta importar em curso fornecedor | Operações recusadas nos dois sentidos. |
| T09 | Origem arquivada, pacote pago sem homologação ou SMTP da origem não verificado | Indisponibilidade coerente na lista, link público e ação de aquisição. Oferta gratuita elegível independe do pago. |
| T10 | Primeiro resgate, conta existente com várias escolas e tentativa de escolher escola alheia | Usuário correto, escola elegível, modalidade licenciada e lote único. Destino indevido recusado. |
| T11 | Convite vencido, reutilizado, reenviado ou ativado simultaneamente | Convite inválido não concede. Reenvio e ativação válidos concedem uma única vez. |
| T12 | Escola sem licença visita Cursos | Encontra ofertas oficiais ou mensagem de indisponibilidade. Não recebe formulário livre. |
| T13 | URL de criação, formulário antigo, duplicação de original e importação de texto sem curso válido | Não surge curso independente nem rascunho livre utilizável. |
| T14 | Criar curso completo, repetir clique e criar outro por intenção distinta | Uma importação por intenção. Mesma licença, saldo inalterado. |
| T15 | Cópia com apostila sem R2, falha na segunda página ou troca de bucket durante a fila | Sem cópia parcial visível. Retomada segura, páginas privadas e saldo intacto. |
| T16 | Vídeo individual por URL sem R2 e tentativa de publicar curso sem R2 | Cadastro permitido, publicação exige validação do armazenamento. |
| T17 | Incluir materiais próprios e tentar substituir a mídia licenciada ou flexibilizar o teto | Complementos permitidos. Violações recusadas na tela, no lote e no serviço. |
| T18 | Atualizar explicitamente, remover itens de um rascunho e duplicar | Atualização preserva ID e planos. Duplicata preserva todas as origens sem copiar alunos ou saldo. |
| T19 | Criar primeiro plano manual, editar em rascunho e publicar | Montagem sem bloqueio circular. Plano pronto possui item licenciado pago e não exibe checkout fictício. |
| T20 | Plano A válido e B só com itens próprios, amostra, certificado ou item em rascunho | Recusa identifica B. O conteúdo pago de A não valida B. |
| T21 | Desvincular em lote, excluir ou despublicar o último item elegível de plano à venda | Transação revertida integralmente e mensagem orienta a substituição. |
| T22 | Vitrine sem plano com apenas material próprio e depois com amostra oficial permitida | Primeiro caso bloqueado. Segundo admitido se cumprir as condições normais. |
| T23 | Dados antigos inconsistentes, checkout direto, upsell, matrícula manual, API e webhook | Sem nova venda interna ou concessão irregular. Repetição de matrícula válida não cobra novamente. |
| T24 | Duas origens, um plano exibe uma delas e uma delas fica sem saldo | Executar o exemplo da seção 6. Nenhum débito parcial. |
| T25 | Duas matrículas disputam o último crédito e um job adiciona origem junto à primeira matrícula | Somente uma usa o último crédito. Nenhuma origem entra retroativamente. |
| T26 | Lead, cadastro gratuito, matrícula, suspensão, reenvio, reativação e novo plano | Cobrar apenas novas concessões. Não perder o histórico de primeira matrícula. |
| T27 | Cancelamento antes e depois do prazo, certificado emitido e recuperação repetida | Aplicar a política congelada por lote e o limite por unidade. Conferir prazo adicional e crédito sem validade. |
| T28 | Vencimento, suspensão, reativação e retirada da oferta | Bloqueios de novas operações coerentes. Acesso do aluno e tempo congelado preservados. |
| T29 | Pedido com várias linhas, duplicação, reversão antecipada, dívida e recompra | Um efeito por item. Compensação na licença correta. Itens ambíguos permanecem pendentes. |
| T30 | Base com cursos livres e mistos, alunos anteriores e outras produtoras | Inventário identifica exceções. Nenhuma reclassificação indevida, matrícula perdida ou cobrança retroativa. |
| T31 | Licenciada tenta consultar saldos externos, alterar créditos ou gravar mapeamento financeiro de pacote | Negada. O painel comercial da fornecedora também não revela alunos ou checkout interno da parceira. |
| T32 | Desligar cada operação separadamente e reprocessar jobs antigos | Não reabrir criação livre, duplicar concessão ou perder reversões e acessos. |
| T33 | Navegação móvel e desktop, teclado e leitor de tela | Escola ativa, origem, custo, erro e próxima ação compreensíveis em 360, 390, 768 e 1366 px. |
| T34 | Ensaio de convite, R2, SMTP ou Chait da licenciada, matrícula, acesso, cancelamento e recuperação | Evidências ponta a ponta com contas autorizadas e sem segredos. Distinguir simulação de serviço real. |
| T35 | Provedor real envia compra, repetição, valor divergente, estorno e evento misto | Só liberar pacote pago depois de validar autenticidade e resultados por item. |
| T36 | Ensaio de reversão, comparação do inventário e reconciliação | Nenhum novo desvio de saldo, perda de acesso ou reabertura de criação livre. |

## 10. Evidências e liberação

O [registro do desenvolvedor](https://github.com/sampaiofree/eduflow/blob/9fc96487e92253d7482bda30c1ce21c3f29ffacd/docs/EduFlow_Licenciamento_MVP_v1.0.txt#L572-L585) relata 855 casos na execução completa, 825 aprovados, 19 falhas e 5 erros já presentes na referência, com 6 testes de concorrência tratados separadamente. Os seis cenários de concorrência em MariaDB passaram na execução dedicada. Também há registro de 63 testes JavaScript aprovados, build concluído e uma jornada gratuita com serviços simulados. Esses números pertencem à entrega anterior. Não foram reproduzidos durante a elaboração deste PDR.

| Marco | Evidência necessária |
|---|---|
| Pronto para homologação | Comparação com a linha de base, casos novos aprovados, testes de regressão do painel e aluno, migrations ensaiadas e nenhuma nova divergência sem tratamento. |
| Pronto para piloto gratuito | Casos aplicáveis da matriz aprovados, impacto dos 24 casos anteriores revisado, contas de teste dos serviços validadas, audiência definida, fluxo de suporte e reversão ensaiados. Pacotes pagos indisponíveis. |
| Pronto para piloto pago | Além do anterior, T35 aprovado com provedor real, conciliação de valor e identidade, teste de convite pago e reenvio, pedido misto e estorno parcial ambíguo. |
| Decisão de expansão | Avaliar taxa de primeira publicação, primeira matrícula, escolas recorrentes, recompra paga, chamados de configuração e desvios de saldo. A abertura para terceiros exige decisão separada. |

**Condição de interrupção.** Se aparecer concessão duplicada, perda de acesso anterior, cruzamento de escolas ou diferença financeira sem explicação, pausar o fluxo afetado e reconciliar antes de retomar.
