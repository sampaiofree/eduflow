# EduFlow • Créditos globais e gestão de parceiros

**PDR v1.0 · 20 de dezembro de 2026**  
Base técnica [sampaiofree/eduflow · 5028dbc](https://github.com/sampaiofree/eduflow/commit/5028dbc90199af7e14405acbb2eba0b79bdd779e) · Continuação de DEV-EF-00 a DEV-EF-07  
**Destinatários** — Produto, desenvolvimento Laravel/Filament e homologação

## 1. O fluxo que precisa funcionar

**O superadm cadastra o conteúdo uma vez e libera o curso para licenciamento sem criar nenhum plano de aluno.** Também pode fazer isso sem um pacote de créditos por curso, checkout ou preço. A escola parceira importa as aulas e apostilas, monta seus planos e vende com sua marca. A compra de créditos acontece no nível da escola e pode ocorrer depois da importação.

| Etapa | Ação | Resultado |
|---|---|---|
| 1 · Superadm | Cria “Auxiliar Administrativo”, cadastra módulos, uma aula e uma apostila e deixa os itens prontos para uso. | O curso de origem pode continuar em rascunho para os alunos. |
| 2 · Superadm | Abre **Licenciamento**, mantém a seleção de todos os itens ou escolhe parte deles, habilita créditos globais e confirma **Disponibilizar para escolas**. | O curso aparece no catálogo autorizado sem plano, preço ou pacote específico. |
| 3 · Parceira | Entra na escola com saldo zero e toca em **Importar curso**. | Recebe um rascunho com os itens autorizados. Nenhuma compra ou matrícula é criada. |
| 4 · Parceira | Adiciona um módulo próprio, cria o plano, define preço e configura a entrega. | Pode preparar e publicar o produto se atender às regras de publicação. Sem saldo suficiente, a compra pelo aluno fica indisponível. |
| 5 · Superadm ou parceira | O superadm concede 10 créditos ou a escola compra um pacote global de 10. | Há um saldo único de 10 créditos para toda a escola. |
| 6 · Parceira | Matricula um aluno no curso simples e depois outro em um combo de três origens. | Saldo final de 6. O extrato explica os dois débitos de 1 e 3. |

**Critério de aceite prioritário.** Em ambiente de teste sem nenhum pacote cadastrado, criar uma origem sem planos de aluno, habilitar o licenciamento, importar em uma escola de saldo zero e concluir a primeira matrícula com concessão manual personalizada. A área pública da origem deve continuar fechada. Esse teste é obrigatório antes do piloto.

### O que permanece e o que muda

O [PDR de licenciamento exclusivo](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/docs/EduFlow_PDR_Licenciamento_Exclusivo_v1.0.md) continua valendo para identidade oficial, autoria, acesso do aluno, segurança das cópias e proibição de sublicenciamento. Este documento substitui, no piloto global, a aquisição obrigatória de pacote por origem, o cálculo por saldos específicos, a configuração de recuperação por curso e a limitação do cadastro ao fluxo anterior.

**Decisões aprovadas.** Usar somente créditos globais no piloto. Ocultar os créditos específicos e a escolha de prioridade, preservar as estruturas anteriores, permitir importação sem saldo, cobrar por origem vinculada, centralizar pacotes, permitir ajustes manuais auditados e oferecer os três modos de cadastro e de boas-vindas. O superadm escolhe o alcance do bloqueio.

**Decisões técnicas propostas.** Os detalhes de persistência, migração, precedência de restrições e recuperação de falhas abaixo são a implementação recomendada para essas regras. Quantidades, preços, datas e nomes comerciais usados nos exemplos não definem a oferta de lançamento.

## 2. Painel do superadministrador

### 2.1 Cursos → Licenciamento

Reutilizar o editor completo do EduFlow. Organizar a tela em duas ações independentes, **Disponibilizar para escolas** e **Publicar para alunos**. Exibir os estados lado a lado, por exemplo “Licenciamento ativo” e “Venda direta em rascunho”. Não exigir que o superadm entre na aba Planos para liberar conteúdo.

| Campo | Comportamento no piloto |
|---|---|
| Disponibilizar para escolas | Controla o catálogo. Inicia desligado em novas origens até confirmação do superadm. |
| Aceitar créditos globais | Opção por curso. Sugerir marcada ao configurar uma nova origem. Desmarcar exige escolher o tratamento dos derivados existentes na seção 7. |
| Conteúdos | Todos os atuais e futuros ou seleção de módulos, aulas e apostilas. Mostrar quantidades e itens ainda indisponíveis. |
| Gratuidade permitida | Manter teto por item entre público, após cadastro e pago. A escola pode restringir o acesso. |
| Nome e apresentação | Preencher com nome e descrição do curso. Capa e texto comercial personalizados são opcionais. |
| Ações | Prévia do conteúdo autorizado, disponibilizar, editar seleção e gerenciar restrições. Ocultar pacotes específicos, política por curso e prioridade. |

**Validação de conteúdo.** Exigir escola oficial ativa, superadm autorizado no contexto correto, origem própria não arquivada, ao menos uma aula ou apostila publicada e utilizável e mídia válida nos itens liberados. Vídeo por URL suportada e apostila visual com páginas legíveis seguem as validações existentes. Aproveitar a checagem de mídia do editor. Se os itens ainda estiverem em rascunho, identificá-los e oferecer a publicação dos selecionados com confirmação na própria tela. Não publicar o curso inteiro por efeito colateral.

A liberação para escolas independe de plano, preço, checkout, certificado, página de venda direta, configuração de pacote, SMTP de vendas ou homologação de pagamentos. Exigir os serviços necessários à operação que o usuário escolheu. Por exemplo, conferir R2 para armazenar ou copiar apostilas. A venda direta opcional conserva suas próprias validações e não consome saldo da parceira.

**O que a escola recebe.** Módulos, ordem, títulos e descrições educacionais, referências protegidas de vídeo, cópias autorizadas das páginas de apostila, revisão e regras de acesso. O título inicial do derivado pode ser sugerido a partir da origem. Preços, planos, certificados, checkout, pixels, depoimentos, integrações, credenciais e alunos permanecem na escola de origem.

### 2.2 Navegação e permissões

| Área | Superadm no contexto oficial | Parceira |
|---|---|---|
| Cursos | Gerencia originais, licenciamento e venda direta | Importa, edita e duplica derivados permitidos. Adiciona conteúdo próprio. |
| Pacotes de créditos | Cadastra e organiza pacotes globais e consulta a página de aquisição | Vê apenas opções elegíveis para compra ou resgate |
| Parceiros | Pesquisa todas as licenciadas, inclusive sem curso ou licença. Gerencia convites, bloqueios e créditos. | Acesso apenas aos dados de sua escola |
| Créditos | Consulta lotes, usos, vencimentos, dívidas, ajustes e conciliação | Vê saldo, histórico, próximos vencimentos e botão **Comprar créditos** |
| Configurações | Escolhe cadastro, boas-vindas e política global de recuperação | Configura seus serviços, marca e operação comercial |

Reaproveitar **Licenciados** e **Minhas licenças** onde fizer sentido. No painel do parceiro usar “Créditos disponíveis” e “Cursos disponíveis”, sem apresentar a modalidade técnica do crédito. O superadm pode abrir uma parceira a partir da escola oficial sem trocar o contexto financeiro. Ações de saldo exigem nova validação de ator, escola oficial e destinatária no servidor.

## 3. Entrada de parceiros e boas-vindas

### 3.1 Cadastro configurável

| Modo | Entrada autorizada |
|---|---|
| Público | Formulário de criação aberto. Confirmar o e-mail antes de ativar a escola. |
| Por convite | Link de convite do superadm, com validade, uso único, revogação e reenvio. Vincular o convite ao e-mail do destinatário. |
| Exclusivo pelo superadm | O superadm cria a escola e vincula ou convida o responsável para acessar aquela escola já provisionada. Não expor criação pública. |

**Sugestão de lançamento.** Iniciar por convite com os afiliados do Portal JE. A configuração permanece alterável. Os três modos regulam novas escolas. O login e a recompra de escolas existentes continuam disponíveis. Respeitar as restrições adicionais de audiência do piloto e não permitir que uma compra pública contorne o modo escolhido.

Conferir antes do checkout se o comprador pode criar ou selecionar uma escola. Uma conta com várias escolas deve escolher o destino explicitamente. Se um evento financeiro chegar sem destinatário autorizado, registrar pendência para resolução, sem atribuir à primeira escola encontrada. Convite de cadastro e confirmação de compra são operações diferentes. Uma tentativa repetida não deve criar uma segunda conta, escola ou concessão.

### 3.2 Benefício de boas-vindas

| Configuração | Regra |
|---|---|
| Desligado | Não conceder saldo de entrada. Ocultar o resgate inicial. |
| Automático | Após ativação da escola, confirmação do e-mail e identificação válida, conceder o pacote gratuito configurado uma única vez. |
| Resgate manual | Na página de créditos, mostrar o benefício elegível. Pedir confirmação do documento e do destino antes de conceder. |

Um benefício de boas-vindas por CPF ou CNPJ em toda a plataforma, independentemente de conta, curso, escola ou troca de configuração. Os dois modos compartilham o mesmo registro de utilização. A atualização do pacote não reinicia o direito. A concessão manual de cortesia pelo superadm é uma operação separada e auditada.

Para os modos com benefício, exigir definição de quantidade e validade em um único pacote gratuito vigente. Vínculo do pacote sem preço ou checkout. Se o documento ainda não foi informado, manter o benefício pendente até a validação. Mostrar CPF/CNPJ mascarado e não registrar o documento integral no extrato. Impedir concessão duplicada no banco mesmo se dois pedidos chegarem juntos. Benefício já utilizado não impede a escola de operar com saldo zero.

## 4. Catálogo, importação e montagem do produto

1. A escola vê automaticamente os cursos oficiais autorizados, inclusive antes da primeira compra. O acesso ao catálogo independe de quantidade adquirida ou de ter recebido boas-vindas. Saldo zero não é dívida. Manter a vedação de novas importações quando houver dívida em aberto na modalidade utilizada ou suspensão vigente, sem cortar o acesso dos alunos.
2. Ao importar, criar ou reutilizar o vínculo de acesso da escola com a origem. Não gerar pedido de valor zero, lote ou matrícula para simular esse vínculo. Oferecer curso completo, seleção de itens ou incorporação em derivado elegível.
3. Antes de confirmar um combo, exibir todas as origens, a permanência do vínculo e o novo custo. Por exemplo, “Com Excel, cada nova matrícula usará 2 créditos. O vínculo com Excel será permanente.”
4. Revalidar autorização e revisões na preparação e na conclusão da cópia. Se uma restrição entrar em vigor durante a fila, não materializar a nova cópia. Permitir tentativa segura após regularização.
5. Copiar as apostilas para o R2 da parceira com a proteção existente. Em falha, oferecer **Configurar armazenamento** e **Tentar novamente**. Preservar URLs de vídeo conforme o mecanismo atual. Não expor arquivos de origem no editor.
6. A parceira pode acrescentar módulos, aulas e apostilas próprias sem limite comercial. Preservar os limites técnicos dos uploads. Conteúdo próprio não aumenta o custo e não autoriza criar curso livre ou sublicenciar.
7. Cada plano pago ativo precisa liberar ao menos um item licenciado pago, publicado e utilizável. A validação é por plano e permanece no editor, lote, publicação, checkout e matrícula. A escola monta o plano no destino. Um certificado ou amostra gratuita isolada não satisfaz a regra.
8. O vínculo permanece ao remover itens e duplicar o produto. Antes da primeira matrícula, permitir adicionar origens autorizadas. Depois, somente atualizar origens já vinculadas. Não retirar direitos de alunos anteriores. A cópia duplicada nasce sem alunos e sem créditos adicionais.

## 5. Compra e administração de créditos

### 5.1 Pacotes globais

Em **Pacotes de créditos**, cadastrar nome, descrição, quantidade inteira positiva, validade em dias ou sem vencimento, gratuito ou pago, preço, checkout externo, situação, destaque e ordem de exibição. Preservar os limites existentes de quantidade e prazo onde aplicáveis. Para oferta paga, exigir preço positivo, checkout válido e integração homologada. Congelar as condições adquiridas no lote. Alterações comerciais geram nova versão.

Uma página única atende aquisição e recompra. Mostrar o que o crédito permite, o custo de combos, validade e escola de destino. Uma compra pertence a uma escola, sem seleção de curso. Não repetir o saldo em cada produto como se fossem carteiras independentes. Um pagamento confirmado concede uma vez por item. Recompra cria outro lote e não prorroga os anteriores.

Manter distintos os eventos de **crédito para a escola** e **matrícula de aluno**. Validar autenticidade, conta recebedora, pagamento aprovado, referência, valor, moeda e identidade do pacote. Retorno do navegador ou abertura do checkout não concede saldo. Processar reenvios, compras de vários itens e reversões fora de ordem sem duplicação. Um evento inconclusivo permanece pendente. A venda de pacotes pagos depende da homologação real do provedor. Catálogo, ajustes manuais e testes de benefícios devem funcionar de modo independente.

### 5.2 Parceiros → Escola → Créditos

Mostrar saldo utilizável, dívida, vencimentos, extrato e ações **Adicionar créditos**, **Remover créditos** e **Estornar lançamento**. Permitir concessão a uma escola licenciada ativa que ainda não importou cursos. No piloto, não exigir escolha de curso. Preservar a capacidade futura de conceder ou recarregar uma licença específica sem expor essa opção agora.

| Ação | Formulário e efeito |
|---|---|
| Adicionar por pacote | Escolher pacote. Carregar quantidade e prazo da versão selecionada. Ao personalizar, mudar explicitamente para o modo livre. |
| Adicionar quantidade personalizada | Informar quantidade positiva e prazo em dias ou sem vencimento. Criar lote próprio com a política vigente. |
| Remover créditos | Retirar apenas unidades disponíveis e não vencidas. Selecionar lote ou usar primeiro as que vencem antes. Recusar excesso, sem remoção parcial ou dívida. |
| Estornar lançamento | Selecionar a concessão original. Invalidar unidades ainda disponíveis e apurar consumo sem cobertura. Pode gerar saldo negativo. Não apagar o registro original. |

**Motivo obrigatório** em todas as ações. Para adição, oferecer venda manual, bonificação, cortesia para testes, compensação e outros. Registrar observação interna separada do texto do extrato da escola. Uma venda manual confirmada externamente deve ter referência para impedir nova concessão pelo webhook. Uma bonificação baseada em pacote pago não representa faturamento.

**Confirmação.** Exibir nome e identificador da escola, operação, lote, prazo, motivo, quantidade, saldo anterior, absorção de dívida e resultado. Por exemplo, “Saldo atual 15 · Adição 50 · Saldo final 65”. Se o saldo mudar até o envio, recalcular e pedir nova confirmação. Proteger o duplo clique por identificador único. Não permitir editar diretamente o saldo.

**Exemplo de estorno.** Em uma escola sem outros lotes, foram concedidos 100 créditos e usados 20. Remover os 80 disponíveis deixa saldo zero. Estornar a concessão inteira, em vez da remoção, deixa saldo de −20. Se a remoção ocorreu primeiro, o estorno posterior só reconhece os 20 consumidos. Nunca descontar novamente as 80 unidades removidas. Uma nova concessão de 50 quita os 20 e libera 30.

Não cobrar unidades vencidas sem uso. Tratar consumo já recuperado, compensações anteriores e reversões duplicadas individualmente. O estorno administrativo desfaz o efeito em créditos. O reembolso de dinheiro depende do canal financeiro. Correlacionar a reversão administrativa e a financeira do mesmo item. Manter alunos já matriculados com acesso.

## 6. Matrículas, consumo e recuperação

### 6.1 Custo por produto

**Custo de uma nova matrícula = número de cursos oficiais de origem distintos vinculados permanentemente ao produto.** Contar as origens do produto inteiro, inclusive quando o plano entrega só parte delas. Repetir conteúdos da mesma origem não aumenta o custo. Cobrar somente uma nova concessão de matrícula. Manter a venda direta da escola oficial fora dessa conta.

| Produto | Custo | Capacidade com 10 créditos |
|---|---:|---:|
| Administrativo com 20 aulas próprias | 1 | 10 matrículas |
| Administrativo + Informática | 2 | 5 matrículas |
| Administrativo + Informática + Inglês | 3 | 3 matrículas e sobra de 1 crédito |

As capacidades são alternativas sobre o mesmo saldo. Não somá-las. Para produto elegível, usar a parte inteira de `saldo_disponível / custo`. Uma origem inválida, ausente ou bloqueada comercialmente impede a matrícula do derivado inteiro. Nunca recalcular o combo ignorando a origem bloqueada.

**Fluxo transacional**

1. Identificar a intenção de matrícula e devolver o resultado anterior em uma repetição válida. Mesma chave com dados diferentes gera conflito.
2. Conferir escola, curso, plano, canal, autorização e origens sob trava. Usar as mesmas regras para matrícula manual, API, webhook e reprocessamento. Conferir a entrega manual e a composição do plano como hoje.
3. Obter as unidades válidas da escola. Consumir primeiro as que vencem antes. Preservar o desempate atual, deixando unidades sem prazo por último. Combinar lotes diferentes quando necessário.
4. Se faltar uma unidade, desfazer a operação da matrícula inteira. O parceiro vê quanto falta. Uma compra externa recebida fica pendente por item para reprocessamento. Não entregar acesso, cobrar parcialmente ou gerar saldo negativo por venda.
5. Gravar matrícula, usos por origem, unidades e extrato na mesma transação. Disparar comunicações depois da confirmação. Falha de envio permite reenvio sem novo débito.

A criação de produto, atualização, duplicação, lead, cadastro gratuito, acesso a amostras, reenvio e reativação da mesma matrícula suspensa não gastam créditos. Uma matrícula nova em outro plano constitui nova concessão. Não converter um curso sem origem válida em matrícula gratuita.

### 6.2 Recuperação única para todos os pacotes globais

A política é configurada pelo superadm em **Configurações → Créditos globais**. Cada lote registra a versão vigente na concessão. Não oferecer exceções editáveis por pacote global. Preservar as regras históricas dos específicos.

| Parâmetro | Padrão inicial |
|---|---|
| Recuperação automática | Habilitada |
| Prazo | Até 10 dias corridos da matrícula |
| Limite por unidade | Uma recuperação |
| Benefícios gratuitos | Elegíveis |
| Certificado emitido na matrícula | Bloqueia a recuperação pelo padrão |
| Validade da unidade devolvida | O maior prazo entre vencimento atual e dia da recuperação mais 7 dias corridos |
| Crédito sem vencimento | Continua sem vencimento |

Usar calendário e fuso da política vigente no lote. Não redefinir o limite ao reutilizar o crédito. Cancelar encerra a matrícula e preserva histórico. Suspender não devolve saldo. Antes da confirmação, exibir a previsão por unidade e motivo, validando novamente sob trava. Em um combo de três créditos, se um deles já tiver atingido o limite de recuperação, devolver apenas os outros dois elegíveis.

Se o lote foi estornado, a recuperação elegível deve extinguir a dívida correspondente ou desfazer a compensação de forma rastreável, sem reativar unidade anulada nem conceder saldo em duplicidade. Uma matrícula antiga sempre usa a origem financeira registrada no consumo. O cancelamento do aluno e o estorno da compra de um pacote são eventos distintos.

## 7. Restrições por curso e por escola

O superadm escolhe **Bloqueio parcial** ou **Bloqueio comercial** ao retirar um curso do catálogo global com derivados existentes ou ao restringir uma escola específica. Mostrar cursos, escolas e combos atingidos antes de confirmar. Registrar motivo e permitir a reversão auditada.

| Operação | Liberado | Parcial | Comercial |
|---|---|---|---|
| Importar a origem em curso novo ou existente | Sim | Bloqueada | Bloqueada |
| Atualizar materiais da origem | Sim | Bloqueada | Bloqueada |
| Matricular em produto já vinculado | Sim | Sim, com saldo e plano válidos | Bloqueada |
| Editar apresentação ou material próprio | Sim | Sim | Sim |
| Estudar, acessar materiais já concedidos e emitir certificado conforme os direitos anteriores | Sim | Sim | Sim |
| Manter saldo global para outros produtos | Sim | Sim | Sim |

**Precedência proposta.** Aplicar a restrição mais forte entre catálogo e escola. Remover uma delas não remove a outra. No bloqueio parcial, preservar a permissão de usar créditos globais nos derivados vinculados antes do bloqueio, mesmo que o curso tenha saído do catálogo. Guardar o instante de vigência e o vínculo existente. Evitar que duplicação, repetição de job ou criação de novo vínculo replique o direito para um novo produto durante a restrição.

**Combos.** Se Excel está sob bloqueio parcial, o combo Administrativo + Excel já vinculado mantém custo de 2. Com bloqueio comercial de Excel, nenhuma nova matrícula no combo é admitida, mesmo que o plano mostre apenas Administrativo. Um produto de Administrativo sem Excel continua elegível. A restrição não congela o saldo da escola nem reinicia prazos dos lotes globais.

**Aplicação no servidor.** Revalidar na importação, atualização, duplicação, conclusão da fila, checkout, upsell, barra comercial, API, webhook e matrícula manual. Desabilitar a compra interna quando não for possível entregar. Compras externas já recebidas e sem cobertura viram pendências. A autorização de acesso de aluno já matriculado permanece independente da admissão de novas vendas. Reativar um curso não deve liberar automaticamente restrições individuais ainda válidas.

## 8. Plano técnico para Laravel e Filament

### 8.1 O que o commit exige alterar

A revisão foi estática. Os vínculos abaixo levam aos arquivos da revisão analisada. A documentação de implementação registra testes locais e homologação externa pendente. Não assumir a mesma configuração em produção.

| Área verificada | Comportamento atual | Intervenção |
|---|---|---|
| Catálogo · [LicensingOfferWriter](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Services/LicensingOfferWriter.php) · [MyLicenses](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Filament/Pages/MyLicenses.php) · [ManageLicensing](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Filament/Resources/Courses/Pages/ManageLicensing.php) | A disponibilidade da oferta depende de pacote publicado, vendas e SMTP. | Criar elegibilidade independente para conteúdo global. Preservar a vitrine comercial específica para uso futuro. |
| Identidade · [SchoolCapabilities](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Services/SchoolCapabilities.php) · [LicensingSettings](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Services/LicensingSettings.php) · [CreateSchool](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Filament/Resources/Schools/Pages/CreateSchool.php) | A referência oficial é configurável. Há modo de escola e restrição de audiência. | Reutilizar a identidade e validar os três modos de entrada no servidor. Não fixar nome, slug ou ID da oficial. |
| Autorização e cópia · [LicenseImport](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Services/LicenseImport.php) · [LicensedCourseComposition](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Services/LicensedCourseComposition.php) · [CourseDuplication](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Services/CourseDuplication.php) | A importação recebe uma licença. Origem, procedência e conteúdo pago já são conferidos. | Conceder o vínculo elegível sem compra antes de preparar a cópia. Manter transação e revalidação da fila. |
| Ativação · [LicenseActivation](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Services/LicenseActivation.php) · [LicensingPaymentEvents](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Services/LicensingPaymentEvents.php) · [PaymentOfferWriter](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Services/PaymentOfferWriter.php) | Os itens de compra e benefícios gratuitos têm origem por oferta. | Adicionar destino global separado, resgate por documento na plataforma e compatibilidade com pedidos antigos. |
| Saldo e capacidade · [LicenseBalance](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Services/LicenseBalance.php) · [CreditLedger](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Services/CreditLedger.php) · [EnrollmentWriter](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Services/EnrollmentWriter.php) | O saldo é por licença e a capacidade usa o mínimo entre elas. | Resolver a fonte de financiamento da matrícula. No piloto, selecionar N unidades do mesmo saldo global e registrar a origem de cada uso. |
| Administração · [Licensees](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Filament/Pages/Licensees.php) · [LicensingContext](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Services/LicensingContext.php) | A área de licenciados gira em torno dos vínculos existentes. | Listar também escolas sem licenças e separar direitos de conteúdo do extrato global. |
| Publicação e venda · [CoursePublishing](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Services/CoursePublishing.php) · [PlanUpsell](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Services/PlanUpsell.php) | A aprovação do plano e o checkout usam composição e capacidade. | Aplicar a mesma regra de admissão em prévia comercial, venda, confirmação e débito. |
| Conciliação · [ReconcileLicensingCredits](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Console/Commands/ReconcileLicensingCredits.php) · [ReconcileLicensingOperations](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/app/Console/Commands/ReconcileLicensingOperations.php) | Os comandos atuais percorrem operações e licenças específicas. | Reconciliar também contas globais, reprocessar pendências e garantir o efeito único. |
| Persistência · [Tabelas de licenciamento](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/database/migrations/2026_12_19_212733_create_licensing_tables.php) · [Restrições de integridade](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/database/migrations/2026_12_19_220222_enforce_licensing_invariants.php) | Lotes exigem licença e item de pedido. O uso é único por matrícula e licença. | Introduzir origem financeira global sem simular pedido, pacote ou curso específico. |

### 8.2 Modelo de dados recomendado

Separar três conceitos. A escola tem **direito de importar** uma origem. O produto conserva **vínculos permanentes** com todas as origens. A escola possui **um saldo global** que financia as novas matrículas. Alterar um desses conceitos não deve apagar os demais.

| Estrutura proposta | Invariantes |
|---|---|
| Catálogo e restrições | Reutilizar a origem de `licensing_offers` e os itens autorizados. Separar publicação global da vitrine específica. Registrar permissão global por curso, alcance da retirada, restrições por escola, vigência e histórico. Uma regra por escola e origem pode existir antes da primeira importação. |
| Direitos | Preservar `school_licenses`, `course_licenses` e `licensed_contents`. Garantir a unicidade da relação escola e oferta mesmo em importação simultânea. Uma licença de conteúdo pode não ter lote específico. |
| Carteira global | Uma conta por escola licenciada, sem transferência entre escolas. Lotes e unidades globais próprios em migrações aditivas. A escola oficial administra as carteiras no contexto de fornecedora. |
| Pacotes e concessões | Versão de pacote global, pedido e item global quando pago, resgate ou concessão manual quando aplicável. Cada lote aponta para uma única origem de concessão identificável. Uma ação personalizada independe de pacote. |
| Usos | Relacionar escola, matrícula, curso derivado, origem, unidade, lote e instante. Um uso por matrícula e origem. Não reutilizar a mesma unidade simultaneamente. Manter usos anteriores após recuperação. |
| Extrato e dívida | Movimentos imutáveis com identificador de operação, ator, motivo, horário, unidade ou lote, evento correlato e variação de saldo. Manter dívida por unidade consumida e referência à compensação. Ajustar por lançamentos inversos. |
| Benefício e convite | Resgate global único por tipo de documento e chave protegida. Convite com destinatário, validade, estado, vínculo e identificador de uso único. Evitar credenciais em logs. |
| Configuração da plataforma | Modos de cadastro e benefício, pacote inicial, política global versionada e habilitação do piloto. Reservar a prioridade futura por produto, oculta e sem efeito no piloto. |

**Reuso do motor.** Manter o livro de créditos específicos e seus registros. Extrair componentes comuns para prazos, ordenação, elegibilidade de recuperação e compensação. Usar um serviço único de admissão para chegar ao custo e à modalidade, com persistência separada para a carteira global. Evitar criar licença fictícia “Global”, saldo em cada curso ou pedido artificial para uma cortesia. Encaminhar cancelamento e estorno pela fonte registrada originalmente.

**Concorrência.** Ordenar travas de maneira consistente com `EnrollmentWriter` e a emissão de certificado. Bloquear a carteira durante as mutações. Reler as restrições da origem, composição e saldo antes de confirmar. Serializar inclusão de nova origem com primeira matrícula. Em uma corrida pelo último crédito, somente uma concessão pode concluir. Evitar contagem dupla por repetição de mensagem, por reenvio do navegador e por webhook posterior à venda manual. Persistir a chave de operação e a impressão dos parâmetros. Repetição idêntica devolve o resultado, repetição divergente é recusada.

**Conciliação.** Após reconhecer vencimentos, a soma dos movimentos deve corresponder às unidades disponíveis válidas menos dívidas abertas. O saldo utilizável tem piso zero. Compensar dívida primeiro a cada nova entrada. Distinguir unidades removidas, estornadas, vencidas, utilizadas e destinadas à compensação. Não fazer um ajuste automático sem origem para esconder divergências. Mostrar ao superadm o valor, a operação e o motivo da diferença.

### 8.3 Proteção do que já existe e implantação

1. Inventariar escolas, identidade oficial, ofertas, produtos com origens, lotes específicos, matrículas antigas, acessos, dívidas, pendências e compras em trânsito. Não promover escola pelo nome. A documentação local menciona CR Cursos como oficial. Resolver sempre por `platform_settings.official_school_id`.
2. Criar estruturas aditivas com os recursos globais desativados até a montagem do piloto. A compra de pacote, o acesso ao catálogo e a admissão de matrícula precisam de controles independentes. Desligar compras não pode apagar o catálogo nem interromper estornos.
3. Preservar saldo, validade, histórico, cancelamento e estorno de créditos específicos. **Não converter, somar, expirar ou consumir saldos antigos automaticamente.** Antes de incluir escola com obrigações específicas, apresentar inventário ao superadm e manter o fluxo prévio dessa escola até resolver o tratamento. No piloto global não há segunda tentativa com saldo específico.
4. Liberar primeiro para escolas de teste elegíveis, com convite, configuração de catálogo, carteira e concessão manual. Verificar os fluxos reais de ensino e cancelamento. Validar o provedor antes de habilitar aquisições pagas. O cadastro público fica disponível por configuração.
5. Monitorar falhas de fila, novos bloqueios, divergências e compras pendentes. Para recuar, pausar novas operações afetadas, manter consulta, reenvio, cancelamento e conciliação pelas origens históricas. Não desfazer migrações financeiras com operações registradas.

## 9. Entregas em sequência

| Etapa | Entrega | Evidência de saída |
|---|---|---|
| DEV-CG-00 | Linha de base, mapa de código e inventário de impacto somente leitura | Identificação da escola oficial, casos legados e reprodução da dependência atual de pacote por curso |
| DEV-CG-01 | Separar licenciamento do curso, venda direta e venda de créditos | T01–T04. Origem licenciável sem nenhum plano ou pacote |
| DEV-CG-02 | Direito de importação sem pagamento, restrições e proteção de produtos | T05–T10. Cópia independente do saldo e bloqueios coerentes |
| DEV-CG-03 | Carteira, lotes, extrato, consulta de parceiros e concessões administrativas | T11–T16. Lançamentos e reversões rastreáveis |
| DEV-CG-04 | Matrícula por origem, capacidade, recuperação e dívida | T17–T23. Atomicidade e recuperação comprovadas |
| DEV-CG-05 | Cadastro, convites e benefício único | T24–T27. Sem concessão duplicada ou criação por canal indevido |
| DEV-CG-06 | Pacotes, compra, recompra, eventos e reprocessamento | T28–T31. Simulador separado do aceite real do provedor |
| DEV-CG-07 | Migração, regressão, revisão de interface e piloto controlado | T32–T36. Parecer separado sobre uso gratuito, operação manual e venda paga |

Implementar cada etapa com testes. Conferir regressão dos fluxos específicos existentes e da escola oficial. A disponibilidade em produção é uma decisão separada da conclusão do código.

### Primeiro pedido para o dev

> Execute somente DEV-CG-00. Compare o código atual com 5028dbc e leia este PDR. Rastreie como a publicação da oferta depende hoje de pacotes, SMTP e vendas e como a cópia exige uma licença. Monte um teste isolado com curso oficial em rascunho, aula e apostila utilizáveis, nenhum plano do aluno, nenhum pacote e escola parceira com saldo zero. Registre em que ponto o fluxo é impedido. Mapeie os vínculos atuais de pacote, crédito, uso e matrícula e a migração proposta. Faça inventário somente leitura nos ambientes autorizados e separe dados simulados de dados reais. Entregue testes de referência, diferenças, riscos e arquivos de DEV-CG-01. Não habilite operações reais nem altere saldos.

## 10. Matriz de aceite

Estes são testes a executar pelo time. Para os testes envolvendo filas, cobrir falha, repetição e confirmação tardia. Para concorrência, usar banco isolado com travas reais.

| ID | Cenário | Resultado exigido |
|---|---|---|
| T01 | Superadm ativa curso em rascunho com aula e apostila válidas, sem plano ou pacote | Curso no catálogo. Página de aluno da origem indisponível. Zero planos e zero pacotes criados automaticamente. |
| T02 | Apenas aula válida ou apenas apostila válida | As duas configurações funcionam individualmente. Sem mídia utilizável, indicar exatamente qual item corrigir. |
| T03 | Vendas de pacotes pausadas, provedor não homologado e SMTP comercial não verificado | Licenciar conteúdo e navegar no catálogo permanecem possíveis. Operações que dependem dos serviços seguem protegidas. |
| T04 | Oficial vende diretamente e licencia o mesmo curso | Preço, checkout, certificados, alunos e planos não são copiados. Venda direta não debita parceira. |
| T05 | Primeira importação sem créditos e sem compra, com duplo clique | Um vínculo de escola e origem, uma cópia por intenção e nenhum pedido ou débito. |
| T06 | Falta de R2 na parceira, falha durante a cópia e retomada | Explicar pendência. Após regularização, copiar com proteção e sem duplicar itens. |
| T07 | Complemento próprio, atualização, duplicação e remoção de itens | Preservar autoria e vínculos permanentes. Plano pago integralmente próprio não é admitido. |
| T08 | Bloqueio parcial em curso importado e job ainda em andamento | Sem nova cópia, atualização ou duplicação da origem. Derivado anterior pode matricular pelo custo original. |
| T09 | Bloqueio comercial de uma das origens de um combo | Recusa total sem débito em todos os canais. Outros produtos elegíveis e alunos anteriores preservados. |
| T10 | Bloqueio por escola e retirada do catálogo coexistem | Aplicar o mais restritivo. Reverter apenas uma regra não apaga a outra. |
| T11 | Adicionar por pacote e por quantidade livre a escola ainda sem cursos | Lotes independentes, prazo e política registrados. Escola recebe saldo sem importar curso. |
| T12 | Repetir adição, alterar destinatária pelo navegador ou trocar de contexto | Uma concessão válida. Recusar ação sem autorização e não vazar dados de escola alheia. |
| T13 | Remover acima do saldo ou com previsão desatualizada | Recusar e atualizar previsão. Nenhum débito parcial ou negativo por remoção. |
| T14 | Estornar 100 após uso de 20, sem outros lotes | Saldo de −20. Repetir estorno não muda nada. Adicionar 50 resulta em 30. |
| T15 | Estornar após remoção, expiração ou compensação | Processar somente efeitos pendentes e manter conciliação por unidade. |
| T16 | Venda manual e webhook posterior com a mesma referência | Uma concessão. Motivo e ator no extrato administrativo, sem observação privada na visão do parceiro. |
| T17 | Saldo 10 e produto com três origens, mesmo com plano parcial | Capacidade 3. Matricular uma pessoa deixa saldo 7. Complementos não aumentam o custo. |
| T18 | Só dois créditos para combo de três. Depois saldo suficiente repartido entre lotes | Primeira tentativa sem matrícula ou débito. Segunda usa três unidades por ordem de validade. |
| T19 | Concorrência pelo último crédito, dupla entrega de webhook e primeira matrícula contra vínculo novo | Sem saldo indevido, matrícula duplicada ou inclusão retroativa de origem. |
| T20 | Matrícula manual, API, webhook, acesso gratuito, suspensão, reativação e reenvio | Mesma regra para novas matrículas. Eventos sem nova concessão não debitam. |
| T21 | Cancelar combo com unidades de lotes de políticas diferentes | Aplicar a política congelada individualmente, exibir previsão e recuperar só o elegível. |
| T22 | Prazo, unidade sem validade, emissão de certificado simultânea e segundo cancelamento | Preservar limite por unidade, prazo mínimo e bloqueio de certificado conforme política. |
| T23 | Cancelamento de uso cujo lote foi estornado | Dívida ou compensação ajustada uma vez, sem recriar unidade estornada. |
| T24 | Testar cada modalidade de cadastro por registro, convite, checkout e acesso direto | Nenhuma rota contorna o modo vigente. Parceira já cadastrada continua podendo recomprar. |
| T25 | Convite vencido, revogado, reenviado e duas ativações simultâneas | Somente o destinatário elegível conclui uma ativação, sem duplicar escola. |
| T26 | Boas-vindas desligadas, automáticas e por resgate | Lote apenas no modo e no momento corretos. O catálogo continua acessível sem benefício. |
| T27 | Mesmo CPF ou CNPJ em duas escolas, troca de modo e dois resgates simultâneos | Uma concessão de boas-vindas para o documento em toda a plataforma. |
| T28 | Publicar, alterar e desativar pacote global | Uma página de aquisição e recompra, sem escolher curso. Lotes antigos preservam seus termos. |
| T29 | Evento repetido, fora de ordem, misto ou com valor divergente | Processar uma vez cada item válido. Reconhecer reversões e registrar divergências sem concessão indevida. |
| T30 | Compra com várias escolas possíveis ou matrícula externa sem saldo | Atribuição segura ou pendência por item. Reprocessamento preserva itens já concluídos. |
| T31 | Cobrança paga real, confirmação autêntica, reenvio e estorno | Só declarar homologação paga com evidência do provedor. Simulação não basta. |
| T32 | Escola com saldo específico, dívida ou matrícula antiga | Sem conversão automática. Cancelamento e estorno usam o histórico correto. |
| T33 | Pausar operações e reativar filas | Continuidade dos direitos adquiridos, sem novos efeitos duplicados ou abertura do SaaS. |
| T34 | Conferir painel e catálogo em celular e desktop | Custo, saldo, origem, validade, restrições e mensagens legíveis. Prioridade e créditos específicos ocultos no piloto. |
| T35 | Conciliação, migração e retorno operacional | Valores antes e depois conferidos, desvios identificados, acesso de alunos preservado. |
| T36 | Reproduzir a jornada da seção 1 em ambiente limpo | Sem planos ou pacotes na origem, importar a saldo zero, conceder 10 manualmente, matricular em produto simples e combo de três e terminar com 6. |

## 11. Aceite para o piloto

**Piloto manual.** A equipe deve demonstrar T36, as duas formas de bloqueio, as três operações administrativas e a integridade do extrato. Validar envio, R2, isolamento e concorrência, além dos testes aplicáveis. Verificar se a escola parceira entende o custo antes de cada matrícula e se a origem conseguiu licenciar sem criar plano de aluno.

**Venda paga.** Exigir adicionalmente T31, conciliação por item e tratamento de pendências. O [registro técnico de DEV-EF-01 a 07](https://github.com/sampaiofree/eduflow/blob/5028dbc90199af7e14405acbb2eba0b79bdd779e/docs/EduFlow_DEV-EF-01_a_07_Implementacao.md) descreve validação local e pendências externas. Esta revisão não executou testes, não consultou o banco de produção e não alterou o repositório.

**Indicadores de acompanhamento.** Medir escolas ativadas, primeira importação sem saldo, tempo até publicação e primeira matrícula, compras e recompras pagas, consumo por origem, bloqueios por saldo insuficiente e divergências de extrato. Separar aquisições pagas de cortesias e testes. Interromper a operação afetada se houver débito duplicado, acesso entre escolas, perda de acesso anterior ou divergência financeira sem explicação.
