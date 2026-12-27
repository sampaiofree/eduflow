# EduFlow • Experiência da escola parceira

**PRD v1.0 · 20 de dezembro de 2026 · Produto, desenvolvimento e homologação**

**Objetivo do piloto.** Um parceiro iniciante deve conseguir montar uma escola com sua marca, escolher vários cursos do catálogo oficial, preparar a venda de apenas um deles e entregar o primeiro acesso sem contratar armazenamento ou configurar um servidor de e-mail. O painel deve mostrar o que já funciona, o que falta e qual ação resolve cada pendência.

**Referência para implementação.** [EduFlow em 06e7058](https://github.com/sampaiofree/eduflow/tree/06e7058bb88b366ae2b47f012abb49c006b3a46d) e [PDR de créditos globais e gestão de parceiros v1.0](https://github.com/sampaiofree/eduflow/blob/06e7058bb88b366ae2b47f012abb49c006b3a46d/docs/EduFlow_PDR_Creditos_Globais_e_Gestao_de_Parceiros_v1.0.md). Conferir a versão em desenvolvimento antes de alterar o código. Este documento especifica o comportamento pretendido. A integração com a Kavoo ainda requer validação com eventos representativos.

## 1. O percurso que deve funcionar

Com o cadastro público habilitado e as boas-vindas desligadas, uma parceira cria sua conta e sua escola no mesmo formulário, confirma o e-mail e chega ao catálogo com saldo zero. Ela não precisa de R2, SMTP ou Chait próprios. O percurso a partir do catálogo também vale para quem entrou por convite. Ela escolhe Auxiliar Administrativo e Informática. Recebe dois rascunhos independentes. Escolhe vender só o plano Básico de Administrativo, confere o preço, cola seu link e publica quando o curso atende às condições de publicação. O segundo curso permanece em rascunho. A área pública pode exibir amostras sem saldo. A compra fica indisponível até haver créditos suficientes.

Ao receber 10 créditos, ela matricula uma pessoa manualmente. O aluno recebe o acesso pelo e-mail do EduFlow com a identidade da parceira. Restam 9 créditos. Depois de vincular a oferta da Kavoo, outra venda aprovada cria uma nova matrícula. Restam 8. Repetir o evento e reenviar o acesso mantêm o saldo em 8. A parceira volta ao painel e copia o link público de divulgação.

### O que muda em relação ao PDR de créditos

| Assunto | Regra que passa a valer |
|---|---|
| §3.1, DEV-CG-05 e T24–T27 · cadastro | O modo público cria a conta de responsável e a escola parceira no mesmo fluxo gratuito. A configuração de boas-vindas continua independente. |
| §2.1 e T04 · conteúdo da importação | A venda direta da origem permanece independente. Permitir um modelo comercial explicitamente autorizado, sem herdar pagamentos ou identidade do vendedor. Somente conteúdo continua disponível sem planos. |
| §4, item 5, e T06 · apostilas | Novas importações usam arquivos oficiais compartilhados e protegidos. Sem cópia física por escola e sem R2 da parceira. Testar falta de R2 próprio apenas ao enviar apostilas próprias. |
| §6 e T20 · entrega | O e-mail global operacional atende ao requisito de envio. Preservar o SMTP próprio e o Chait individual. |
| §8 e T34 · interface | Usar o assistente e o painel deste PRD. Ocultar créditos específicos e prioridade no piloto. |

Permanecem as regras de cadastro, convites, boas-vindas, restrições, identificação da escola oficial, carteira, lotes, validade, débitos, recuperação, estornos, conciliação e preservação dos direitos dos alunos. Não abrir criação livre ou sublicenciamento para parceiras. Manter recursos anteriores atrás das permissões existentes.

**Única decisão de produto adiada.** Como propagar inclusões e retiradas de aulas ou apostilas para escolas que já importaram o curso. Até a decisão, não alterar automaticamente a composição dos cursos existentes. Preservar materiais já concedidos e vínculos permanentes. A atualização de uma versão do mesmo item está aprovada e segue a seção 6.

## 2. Início e navegação

Usar a interface Filament existente e o tema administrativo EduFlow. No primeiro acesso, apresentar **Sua escola → Escolher cursos → Configurar vendas**. Salvar o andamento por escola e calcular a próxima ação pelos dados atuais. A pessoa pode sair, voltar e continuar de outro dispositivo. Não repetir etapas concluídas nem obrigar usuários antigos a refazer o assistente.

| Entrada | Informação e ação principal |
|---|---|
| Escola sem identificação | Perguntar o nome. Se já estiver preenchido e válido, seguir para o catálogo. |
| Escola sem curso | Abrir o catálogo ou mostrar **Escolher cursos**. Se estiver vazio, explicar que ainda não há cursos disponíveis e permitir voltar ao painel. |
| Rascunhos sem publicação | **Continuar configuração** no curso escolhido. Não exigir a conclusão de todo o lote. |
| Escola em operação | Abrir **Início**. Rascunhos permanecem acessíveis na lista de cursos. |
| Compra sem acesso | Dar prioridade a **Revisar compra** e explicar o motivo exato antes de oferecer reprocessamento. |

### Cadastro gratuito de conta e escola

**Decisão de produto.** Em **Super Admin → Configurações → Cadastro de escolas**, usar um único seletor de entrada. A opção **Cadastro gratuito (conta + escola)** detalha o modo público já previsto. Ao habilitá-la, exibir **Criar minha escola grátis** na página de entrada dos parceiros e oferecer **Copiar link de cadastro** no painel do Super Admin. A página de login dos alunos permanece separada.

| Opção | Comportamento |
|---|---|
| Cadastro gratuito (conta + escola) | Permitir que uma pessoa sem convite crie gratuitamente seu acesso de responsável e a primeira escola parceira em uma única inscrição. Confirmar o e-mail antes de ativar. |
| Somente por convite | Preservar o convite individual vinculado ao destinatário, com validade e uso único. Se a escola já existir, vincular a pessoa à escola indicada. |
| Somente pelo Super Admin | O Super Admin cria a escola e vincula ou convida o responsável. Não oferecer cadastro aberto. |

Preservar o modo vigente na implantação. Mudar a configuração afeta novas inscrições e não interrompe acesso, compras ou gestão das escolas existentes. No modo restrito, ocultar o botão público e impedir a criação também por acesso direto e pelo servidor. Registrar a alteração de modo no histórico administrativo. A opção de cadastro não altera o saldo.

**Formulário proposto.** Uma tela com o título **Crie sua escola grátis** e o botão **Criar conta e escola grátis**. Exibir **Já tem uma conta? Entrar**. No celular, colocar o aviso sobre créditos antes da ação principal.

| Campo | Ajuda e comportamento |
|---|---|
| Seu nome | Nome do responsável pelo painel. Manter separado do nome público da escola. |
| Seu e-mail | Usaremos este e-mail para confirmar seu cadastro e acessar o painel. |
| Crie uma senha | Aplicar a política da conta administrativa. Permitir exibir ou ocultar a senha. |
| Nome da escola | É o nome que seus alunos vão ver. Gerar endereço único e usar a identidade visual padrão até a personalização. |

**Aviso antes do envio.** “Você pode criar sua escola e escolher cursos sem cartão. Para matricular alunos nos cursos licenciados, você precisará de créditos.” Não pedir compra, assinatura, cartão, plano, pagamento, logotipo, documento, webhook, SMTP ou R2 para concluir a inscrição. Documento pode ser solicitado depois, quando necessário para o benefício.

**Conclusão e retomada.** Registrar a solicitação e enviar a confirmação pelo serviço global do EduFlow. Mostrar **Confira seu e-mail**, endereço mascarado e **Reenviar confirmação** com limite de tentativas. Usar confirmação com prazo e uso único. Link vencido permite renovar a confirmação da mesma inscrição. Nunca enviar senha no e-mail.

Após verificar o e-mail, concluir em uma operação consistente a criação ou ativação da conta, da escola parceira e do vínculo de responsável. A identidade deve pertencer à pessoa que confirmou o cadastro. Atribuir acesso administrativo somente à escola criada, sem privilégios de Super Admin ou de produtor oficial. Não abrir a permissão genérica de criar escolas no painel. Se a sessão precisar de autenticação, pedir login e retomar o fluxo correto. Selecionar a nova escola, marcar **Sua escola** como concluída e abrir **Escolher cursos** sem pedir o nome novamente.

**Conta existente.** Oferecer entrada e recuperação de acesso, sem revelar vínculos antes da autenticação ou substituir a senha. Para conta autenticada sem escola e elegível no modo público, pedir apenas o nome da escola. Se já houver escola, retomar o painel ou seletor. Criar outra escola segue as permissões já existentes. Um reenvio, duplo clique ou confirmação repetida não pode gerar outra escola, alterar vínculos nem liberar outro benefício.

**Créditos de boas-vindas.** Manter o controle independente em **Desligado**, **Automático** ou **Resgate manual**. Quantidade e validade vêm do pacote gratuito definido pelo Super Admin. Sem benefício ou documento validado, permitir começar com saldo zero. Com benefício automático pendente, solicitar CPF/CNPJ separadamente e explicar a finalidade. Validar ativação, e-mail, documento e elegibilidade. Garantir um benefício por CPF ou CNPJ na plataforma, inclusive sob concorrência e mudança de modo. Não fixar cinco créditos nem 30 dias como regra de cadastro.

### Painel diário

Manter a escola ativa visível no topo e o seletor quando houver mais de uma. Ao trocar de escola, limpar as seleções e impedir que uma tela antiga grave alterações em outro contexto.

| Menu | Conteúdo e ações |
|---|---|
| Início | Pendências, créditos disponíveis, próximo vencimento, matrículas no mês, **Matricular aluno**, cursos e atalhos. |
| Meus cursos | Buscar, editar, ver como aluno, duplicar quando permitido, configurar planos, verificar divulgação e certificados. |
| Cursos disponíveis | Catálogo oficial, prévia de conteúdo, seleção múltipla e importação. |
| Alunos e matrículas | Filtrar alunos e leads, matricular, consultar entrega e reenviar acesso sem novo débito. |
| Créditos | Saldo utilizável, extrato, vencimentos, eventuais dívidas e **Comprar créditos** quando houver pacotes elegíveis. |
| Pagamentos | Plataformas, ofertas vinculadas, situação da automação por plano e compras pendentes. |
| Configurações | Identidade, contatos, textos legais, certificados, e-mail, WhatsApp, armazenamento e opções avançadas. |

**Ordem dos alertas.** Acesso pago pendente, falha no envio, falta de saldo para vender, certificado que precisa de revisão e vencimentos próximos. Agrupar ocorrências e levar à tela certa, já filtrada. Remover o alerta ao resolver a causa. Não tratar saldo zero de uma escola nova como falha.

**Indicadores.** Contar matrículas efetivadas no mês da escola, separando cancelamentos e evitando contar reenvios. Não projetar faturamento com pagamentos externos incompletos. Em curso publicado, **Copiar link** copia a página pública do curso, nunca a de administração, prévia ou pagamento. Se houver restrição, mostrar separadamente **Publicado** e **Vendas indisponíveis**, com o motivo. Em rascunho, mostrar **Continuar configuração**.

## 3. Os campos que o iniciante vê

| Campo ou ação | Explicação visível | Automação e ajuda complementar |
|---|---|---|
| Nome da escola | Seus alunos verão esse nome ao entrar na escola. | Atualizar uma prévia de login. Usar cores padrão. Logotipo opcional. |
| Link de acesso dos alunos | Use este endereço para seus alunos entrarem na escola. | Gerar com o domínio real e a rota de login. Resolver colisão com sugestão livre. Mostrar **Editar endereço**. Não alterar links existentes ao renomear. |
| Logotipo | Escolha uma imagem horizontal, de preferência com fundo transparente. | Mostrar prévia, formatos e tamanho permitido. Ajustar sem deformar. |
| Créditos disponíveis | Adicionar cursos não usa créditos. | Na ajuda, explicar saldo compartilhado, custo por nova matrícula e vencimento. Mostrar o custo real antes de confirmar. |
| Preço no site | Confira se o valor é o mesmo na página de pagamento. | Formatar em reais. Editar sem abrir todo o formulário. Informar que o valor externo não é alterado. |
| Link de pagamento | Cole o link que abre a página de pagamento deste plano. | **Onde encontro esse link?** abre instrução da plataforma. **Testar** abre o checkout sem criar matrícula ou crédito. |
| Matrícula automática | Veja se o aluno receberá o acesso após a confirmação do pagamento. | Mostrar situação calculada e atalho para vincular a oferta. Preservar **Matricular aluno**. |
| Certificado | Confira os dados da sua escola antes de emitir. | Mostrar frente, verso, requisitos e prévia com dados fictícios. |
| Apostila própria | Escolha entre usar um link externo e enviar arquivos. | Pedir armazenamento próprio somente ao escolher o envio. |

Aplicar o mesmo padrão aos campos restantes. Cada campo deve ter rótulo visível, uma frase curta sobre o efeito da escolha, exemplo quando útil, indicação de opcionalidade e erro que explique como corrigir. Reservar a ajuda por toque, foco ou clique para detalhes. Nunca esconder custo, consequência de publicação ou perda de acesso em um ícone. Evitar termos como slug, tenant, payload e SMTP no percurso básico.

**Padrão visual.** Manter lateral azul-marinho `#0F233B`, ação principal `#004DDA`, fundo `#F5F7FB`, cartões brancos e texto `#0F172A`. Uma ação principal por etapa. No celular, empilhar planos e campos, manter preço junto ao respectivo link e usar alvos de toque de 44 px. Preservar valores em erros, usar foco visível, rótulos associados e texto além da cor. Prever carregamento, lista vazia, falha recuperável, sucesso e falta de permissão.

## 4. Catálogo e importação

### Preparação pelo Super Admin

Em **Cursos → Licenciamento**, manter independentes **Disponibilizar para escolas** e **Publicar para alunos**. A origem oficial pode ficar em rascunho. Para disponibilizar, exigir ao menos uma aula ou apostila autorizada, publicada e utilizável. Nenhum plano, preço, certificado, checkout, pacote de créditos ou SMTP comercial é obrigatório para licenciar somente conteúdo.

Oferecer **Preparar curso pronto para venda** como opção por curso. Reaproveitar o editor atual para definir um modelo comercial com campos explicitamente permitidos. Permitir prévia do resultado para a parceira e validar o que cada plano libera. Não obrigar a ativar um checkout de venda direta na origem para preparar o modelo. Se o modelo estiver incompleto, indicar os itens a corrigir ao Super Admin e preservar a possibilidade de licenciar somente conteúdo.

### Escolha pela parceira

1. Exibir **Quais cursos você quer vender?** com busca, capa, nome, contagem real de aulas e apostilas autorizadas e **Ver conteúdo**. A prévia exibe a estrutura autorizada, sem expor links privados.
2. Permitir selecionar vários cursos, preservar a seleção ao buscar ou paginar, atualizar a contagem e habilitar **Continuar** com ao menos um item. Cada seleção cria um curso independente. Montar um combo exige uma ação avançada separada.
3. Quando houver modelo, pré-selecionar **Curso pronto para venda** com a indicação **Recomendado para iniciantes**. Oferecer **Somente conteúdo**. Se todos os selecionados só tiverem conteúdo, pular a pergunta.
4. Em lote misto, propor o modelo completo para os elegíveis e identificar os demais como **Somente conteúdo**. Mostrar o resumo antes de importar e permitir ajustar por curso sem repetir a mesma pergunta várias vezes. Se o modelo mudar entre a prévia e a confirmação, pedir revisão do item afetado.
5. Mostrar **Adicionar à escola** ou **Adicionar 3 cursos**, conforme a quantidade. Exibir progresso por curso e permitir tentar de novo apenas os que falharam. Repetir clique ou tarefa não duplica rascunhos. Para curso já importado, oferecer **Abrir curso**. Criar outra versão é uma ação explícita.

| Dados do destino | Somente conteúdo | Curso pronto para venda |
|---|---|---|
| Identificação mínima | Título sugerido e endereço único | Nome, endereço próprio, apresentação e capa autorizada |
| Estrutura pedagógica | Módulos, ordem, aulas, apostilas, descrições e limites de gratuidade | Igual |
| Página comercial | Padrões da escola | Imagens autorizadas, vídeo, benefícios, textos e exibição |
| Planos | A escola cria quando desejar | Preços sugeridos, textos, ordem, benefícios, condições e vínculos de conteúdo |
| Ofertas internas | Sem configuração herdada | Plano recomendado, barra comercial e oferta de upgrade com referências locais |
| Certificados | Sem modelo comercial importado | Exemplos genéricos editáveis, requisitos, carga horária, ementa, imagens, arte e relações com planos |

**Nunca importar** checkout, contas recebedoras, dados fiscais ou de contato do vendedor, assinatura ou marca do emissor original, credenciais, pixels, tokens, webhooks, identificadores de ofertas externas, leads, matrículas, saldos ou certificados emitidos. Revisar também imagens e textos que possam trazer contatos ou links embutidos. Só incluir materiais comerciais autorizados para uso por parceiros.

Gerar IDs locais e refazer todas as relações dentro da escola. Se faltar um conteúdo autorizado, identificar o plano afetado e impedir sua ativação até a correção. Cada plano pago ativo precisa liberar ao menos um conteúdo licenciado pago, publicado e utilizável. Proibir tornar gratuito um item com limite pago. Restringir acesso além do mínimo autorizado continua possível.

**Dono das alterações.** A escola pode editar apresentação, preços, planos, certificados e conteúdo próprio. Mudanças comerciais feitas depois na origem valem para novas importações. Não sobrescrever o que a escola já recebeu. Preservar seleção parcial, incorporação em produto existente, duplicação e montagem de combos nas opções avançadas, com autorização e custo visíveis.

## 5. Configurar vendas por curso

Depois de importar um curso, abrir sua configuração. Para vários, exibir **Configurar meus cursos** com capa, nome, quantidade de planos com link sobre total de planos externos e próxima ação. Um curso sem planos oferece **Criar primeiro plano**. Com planos incompletos, oferecer **Continuar configuração**. A conclusão de um curso independe dos demais.

**Tela de planos.** Mostrar nome, preço editável, link e **Testar** na mesma linha. O link deve ser HTTPS válido, sem credenciais embutidas. Sinalizar links iguais em planos diferentes e pedir conferência. Aceitar salvar e sair com campos vazios. Explicar o erro no campo inválido sem eliminar os outros valores.

| Situação | Tratamento |
|---|---|
| Plano importado sem link | Manter inativo e oculto da venda externa. Não apagar o plano. Preservar planos manuais já existentes. |
| Um link preenchido | Preparar apenas o plano elegível. Nenhuma publicação silenciosa. Conferir preço, entrega e conteúdo antes de ativar. |
| Plano de destaque indisponível | Retirar destaque e impedir que o botão comercial aponte para um destino inválido. |
| Upgrade com um único plano elegível ou destino sem preço superior | Não oferecer a troca. Preservar a sugestão para reavaliar quando ambos estiverem válidos. |
| Apenas amostra válida | Permitir publicação conforme as regras de amostra e cadastro. Não exibir botão de compra sem destino disponível. |
| Saldo insuficiente ou bloqueio comercial | Manter o acesso adquirido e a página quando permitida. Bloquear novos checkouts no servidor, inclusive barra, apresentação e upgrade. |
| Link testado | Informar que abrir o link não confirma preço, recebimento de pagamento nem matrícula automática. |

**Publicação.** Exibir resumo dos planos disponíveis, preços, entrega, custo por matrícula e situação da automação. **Salvar e continuar** mantém o rascunho. A ação **Publicar curso** é separada e revalida os requisitos. Uma configuração pendente de webhook gera aviso claro, sem criar uma nova escolha obrigatória de modalidade. Com venda manual, não prometer liberação automática ao aluno. Alertar se o certificado anunciado ainda estiver sem revisão.

### Certificado genérico

O modelo serve de referência. A escola responde pela revisão do emissor, arte, assinatura, requisitos, nome, carga horária e conteúdo programático. Permitir editar ou substituir pelo padrão da escola. Iniciar com emissão desabilitada. Exigir prévia e confirmação da revisão para habilitá-la. Não exigir criação automática de arte personalizada. A revisão deve estar associada à versão da arte e dos campos. Não alterar imagens, dados ou validação de certificados já emitidos.

## 6. Arquivos, versões e identidade da escola

O Super Admin configura e testa o R2 global. A aplicação determina o destino pela finalidade do arquivo. Guardar a referência ao armazenamento e à versão efetivamente utilizados. A futura conexão do R2 próprio não deve quebrar arquivos anteriores.

| Material | Regra |
|---|---|
| Logotipo, capa, depoimentos e imagens comerciais | R2 global com separação por escola. Otimizar automaticamente e preservar proporção e transparência. |
| Modelo de certificado | R2 global, privado, com resolução suficiente para impressão. Validar legibilidade do texto e QR na prévia. |
| Certificados emitidos | Globais, privados e preservados por emissão. Medição separada da cota de personalização. |
| Apostila licenciada | Uma versão protegida compartilhada por referência. Registrar vínculo da escola com a origem. Não copiar páginas, miniaturas ou imagens de leitura por parceira. |
| Aula por URL suportada | Manter referência compatível com o player existente. Nenhuma configuração de armazenamento. |
| Apostila própria por link | Aceitar endereço HTTPS, indicar que abrirá fora da plataforma e que a escola controla a disponibilidade e as permissões externas. |
| Apostila própria por envio de arquivo | Somente aqui exigir R2 próprio validado. Mostrar **Conectar armazenamento** e retornar ao ponto exato da inclusão depois do teste. |

**Limites iniciais configuráveis.** 100 MB de personalização por escola, 5 MB por imagem enviada e alerta administrativo a 80%. Medir bytes persistidos das variantes e artes de personalização. Excluir arquivos oficiais compartilhados e documentos emitidos. Na troca de imagem, calcular a diferença e preservar a anterior em caso de falha. Impedir apenas o novo envio que exceda a cota. Liberar espaço removendo somente objetos sem referência, após conferir dependências e retenção.

**Otimização.** Como valores iniciais, usar WebP com qualidade de referência 82 para imagens comerciais, até 960 px para capa, 600 px para depoimento e 1.600 px para vitrine de certificado. Reutilizar tamanhos responsivos existentes. Não ampliar fotos pequenas, distorcer logotipos ou aplicar compressão comercial às artes de emissão. Medir crescimento de documentos emitidos separadamente.

**Leitura das apostilas.** Validar o acesso ao item local conforme escola, curso, plano e matrícula ou regra de amostra. Só depois resolver a referência privada à versão autorizada. Nunca aceitar caminho de outra escola informado pelo navegador. Não expor URL permanente nem depender da publicação comercial do curso oficial. Preservar acesso legítimo durante bloqueios de novas vendas.

**Atualização automática aprovada.** Identificar o mesmo conteúdo por chave estável e revisão. Validar arquivos e metadados antes de ativar a nova versão. Manter histórico, auditoria, reversão e a versão anterior em falhas. Respeitar restrições de atualização por origem ou escola. Não trocar regras locais de acesso, preço, vínculos, certificados ou materiais próprios. Se uma revisão exigir remover direitos ou substituir um item por outro, impedir a propagação automática e sinalizar para revisão.

**Legado.** Ler tanto cópias privadas existentes quanto referências centrais. Migrar apenas quando origem, revisão e integridade forem comprovadas. Manter a leitura anterior como retorno seguro até homologar. Reutilizar referências ao duplicar dentro da escola, sem herdar autorização para outra escola.

## 7. E-mail e entrega do acesso

O Super Admin configura e testa o remetente global, limites por escola e monitoramento de falhas. Usar e-mail global por padrão para mensagens transacionais legítimas, como acesso, recuperação e reenvio. Exibir nome e logotipo da escola, link de login correto e contato da parceira. Usar remetente autorizado, sem fingir que o domínio pertence à escola. Não permitir campanhas ou envio arbitrário pelo serviço compartilhado.

Preservar SMTP próprio verificado como opção avançada e Chait como integração individual opcional. Respeitar preferências de escolas existentes. Não trocar automaticamente o canal de uma escola que optou por usar o próprio serviço após uma falha. Registrar o canal efetivo e oferecer nova tentativa. Tratar o e-mail global operacional como canal válido nas verificações de prontidão, na matrícula manual, na fila e no reenvio.

Enviar somente após confirmar a matrícula no banco. Exibir estados distintos para cadastro da matrícula e envio do acesso. **Acesso criado. Não conseguimos enviar o e-mail.** Oferecer **Reenviar acesso**. Impor limites de tentativas e bloquear abuso por escola sem interromper as demais. Não expor senhas, credenciais ou dados de outros parceiros nos registros.

## 8. Pagamentos e matrícula automática

### Uma operação, dois caminhos

Manter a matrícula manual disponível mesmo com a automação funcionando. O painel calcula a situação de cada plano com base na integração e no vínculo vigentes. Não criar seletor obrigatório de matrícula manual ou automática. A ação manual conserva as regras de publicação, saldo, composição e entrega.

| Situação no plano | Mensagem e ação |
|---|---|
| Sem integração | **Matrícula automática não configurada.** Após receber o pagamento, matricule o aluno manualmente. Oferecer **Conectar plataforma**. |
| Conexão sem vínculo | **Falta vincular uma oferta.** Mostrar **Vincular oferta** neste plano. |
| Teste recebido | **Teste recebido.** Mostrar a prévia e o que ainda falta validar. Teste não equivale a ativação. |
| Integração ativa e oferta associada ao plano elegível | **Matrícula automática configurada.** Oferecer **Gerenciar integração**. Indicar saldo ou entrega indisponível em separado. |
| Pagamento recebido com impedimento | **Revisar compra.** Indicar item, motivo, correção e opção de reprocessar sem repetir sucessos. |

### Kavoo recomendada e outras plataformas

Em **Pagamentos → Conectar plataforma**, oferecer **Kavoo · Recomendada** e **Outras plataformas**. Preservar o editor universal de campos e estratégias existentes. Para Kavoo, reaproveitar a conexão da conta na mesma escola para vários cursos e manter vínculos por oferta e plano. Se o provedor filtra produtos, lembrar o parceiro de incluir os novos no webhook. Não pedir chaves ou dados técnicos desnecessários.

1. Gerar o endereço exclusivo da integração e oferecer **Copiar link de integração**. Orientar a cadastrá-lo na Kavoo e a habilitar o evento de venda aprovada. Proteger o endereço como credencial.
2. Antes da ativação, mostrar **Aguardando teste**, tempo restante e **Tentar novamente**. Usar a janela atual de 15 minutos. Não colocar uma conexão ativa em teste automaticamente. Um teste nunca cria matrícula, notificação ao aluno ou crédito.
3. Interpretar a amostra com o mapeamento proposto abaixo. Mostrar produto, oferta, valor e plano sugerido quando disponíveis. Não gravar identificadores fictícios da plataforma como vínculos reais. Permitir **Confirmar vínculo** ou **Escolher outro plano**. Se o teste vier genérico, permitir informar produto e oferta reais manualmente com ajuda contextual.
4. Permitir preparar vínculos em rascunho. Se a ativação exigir plano publicado, salvar o progresso e retomar após publicar. Exibir **Ativar matrícula automática** quando os requisitos forem atendidos. Evitar que publicar dependa de um webhook que só pode ser ativado depois da publicação.
5. Na operação, exigir origem validada conforme o mecanismo efetivamente suportado, integração ativa, conta e escola corretas, aprovação real, referência única e oferta vinculada. Um evento desconhecido, inconclusivo ou de teste não autoriza concessão. Validar o comportamento com compra controlada antes do piloto pago.

| Finalidade | Dados da Kavoo | Uso no EduFlow |
|---|---|---|
| Aluno | `customer.name`, `customer.email`, `customer.phone` | Validar e normalizar. Pedir revisão em conflito de identidade. |
| Pagamento | `status.code` e `transaction.code` | Aceitar para nova matrícula somente venda aprovada. Validar `SALE_APPROVED` em homologação. Distinguir transação de notificação repetida. |
| Itens | `items[].product_id`, `items[].offer_id`, `items[].type` | Ler o par do mesmo item, inclusive adicionais. O resumo `product` não contém toda a compra. |
| Conferência | `items[].product_name`, `value`, `currency`, `quantity` do item | Apoiar a revisão. Não inferir várias matrículas para a mesma pessoa só pela quantidade. |
| Indício de correspondência | `links.checkout` | Pode vir vazio ou apontar ao checkout do pedido inteiro. Usar apenas como sugestão para o item compatível. |

**Limite da automação.** Não prometer descobrir IDs ao colar uma URL. Preço, nome, parâmetro de rastreio ou checkout isolado não autorizam associação nem débito. Confirmar o par produto e oferta por escola e conexão. Verificar colisões porque o código de referência consulta mapeamentos no escopo da escola. Impedir ambiguidade entre contas e preservar mapeamentos antigos de outras plataformas.

**Eventos.** Pix criado, boleto emitido, abandono, quiz, teste e repetição não matriculam. Reembolso, disputa e cancelamento seguem o fluxo específico existente, sem deduzir novas regras de estorno. A compra de créditos pela escola é uma operação financeira separada do pagamento do aluno. A conexão de matrícula nunca concede pacotes de créditos.

**Compra com vários itens.** Registrar o resultado por item. Matricular somente os aprovados e elegíveis. Deixar os demais pendentes com motivo. Não usar o link principal para selecionar o plano de um adicional. Reprocessar uma pendência sem criar outra matrícula para os itens já concluídos.

**Manual seguida de webhook.** Se houver matrícula anterior para o mesmo aluno e plano, impedir segundo débito. Conciliar automaticamente apenas diante de evidência inequívoca da mesma compra. Sem referência suficiente, manter **Conferir matrícula existente** e preservar a trilha do pagamento. Repetir uma chave com dados conflitantes exige revisão.

## 9. Créditos e capacidade de venda

A carteira é da escola. O custo de cada nova matrícula corresponde ao total de origens oficiais distintas permanentemente vinculadas ao curso, mesmo quando o plano libera só parte dele. Calcular no servidor, inclusive no checkout, no upgrade e na confirmação. Material próprio não aumenta o custo. Não exibir modalidade ou prioridade de créditos no piloto.

| Operação com saldo inicial de 10 | Consumo | Saldo após a operação isolada |
|---|---:|---:|
| Importar quatro cursos separados | 0 | 10 |
| Matricular em um curso de uma origem | 1 | 9 |
| Matricular em um combo de três origens | 3 | 7 |
| Reenviar acesso ou reativar a mesma matrícula suspensa | 0 | 10 |

Antes de uma matrícula manual, mostrar **Esta matrícula usa 2 créditos. Você ficará com 8.** Usar números reais e revalidar sob trava. Criar a matrícula, gravar usos por origem e atualizar o extrato na mesma transação. Nunca debitar parcialmente um combo. Uma nova concessão em outro plano segue o custo normal.

**Sem saldo.** Importar e preparar continuam disponíveis, exceto em caso de dívida ou bloqueio aplicável. Desabilitar a compra na área do EduFlow quando o saldo não cobre o custo. Um checkout externo já compartilhado pode receber pagamento mesmo assim. Registrar a pendência, explicar a diferença de créditos e permitir retomada após regularização. Não retirar acesso dos demais alunos.

**Bloqueios.** Preservar os bloqueios parcial e comercial do PDR anterior, aplicando o mais restritivo. O parcial impede novas importações e atualizações, mas mantém vendas elegíveis em derivados anteriores. O comercial também impede novas matrículas nos produtos atingidos. Não retirar direitos anteriores nem recalcular um combo omitindo uma origem bloqueada.

## 10. Orientação técnica e ordem de implementação

Os nomes a seguir apontam para componentes existentes no repositório. As divisões de entrega são propostas de engenharia. Manter a implementação dos créditos em andamento e comparar as alterações de cada frente antes de abrir o PR.

| Entrega | Escopo | Componentes para inspecionar |
|---|---|---|
| DEV-ESC-00 | Inventário somente leitura, confronto com DEV-CG-00 a 07 e testes de referência | `AdminPanelProvider`, `SchoolResource`, `SchoolCapabilities`, `SchoolContext`, políticas e migrações |
| DEV-ESC-01 | Destino por finalidade, versões centrais e dados legados | `SchoolStorage`, `CourseFiles`, `CourseImageEncoder`, `MaterialPages`, `LicensedMaterialMedia`, `PublicAssetController`, `CertificateMedia`, `CertificateIssuer` |
| DEV-ESC-02 | Entrega global, opção própria e isolamento dos remetentes | `SchoolTransactionalEmail`, `SendEnrollmentNotice`, `EnrollmentWriter`, `ManageIntegrations` |
| DEV-ESC-03 | Modelo opcional do Super Admin, catálogo, lote e atualização | `ManageLicensing`, `LicensingOfferWriter`, `MyLicenses`, `LicenseImport`, `CourseDuplication`, `LicensedCourseComposition` |
| DEV-ESC-04 | Integrar o cadastro gratuito de DEV-CG-05 ao assistente, cursos e configuração simplificada de venda | `SchoolResource`, `CourseResource`, `CourseRecordWriter`, `CoursePublishing`, `PlanUpsell`, `PublicTrackingController` |
| DEV-ESC-05 | Kavoo assistida, fluxo universal e pendências | `EnrollmentWebhookController`, `EnrollmentWebhookPayload`, `EnrollmentWebhookSettings`, `EditEnrollmentWebhook`, `PaymentOfferMapping`, `EnrollmentWriter` |
| DEV-ESC-06 | Painel diário, menu, revisão de linguagem, acessibilidade e piloto | Páginas e widgets Filament, tema administrativo, filas, consultas e testes de navegador |

**Cuidados para o PR.** A duplicação atual opera na própria escola. Não usar uma réplica integral entre escolas. Copiar por lista de campos permitidos. O caminho de publicação consultado chama `requireSettings` para a escola, e o de leitura verifica o prefixo local. Substituir a dependência pela resolução autorizada do arquivo, preservando isolamento. Rever também a habilitação de uploads, a validação de composição, a emissão e a entrega de certificados antigos.

Revalidar permissões, escola, revisão, composição e restrições no início e no fim das tarefas em fila. Usar identificador da intenção por item, gravação atômica e limpeza segura de gravações incompletas. Manter logs de alteração sem dados pessoais desnecessários. Medir consultas do painel com vários cursos, paginar resultados e evitar uma consulta adicional por linha.

## 11. Matriz de aceite

Executar junto com T01–T36 do PDR de créditos, aplicando as substituições da seção 1. Registrar evidências por versão. Os resultados abaixo são esperados e ainda precisam ser demonstrados.

| ID | Cenário | Critério para aprovar |
|---|---|---|
| E01 | Escola provisionada, convite e cadastro público | Respeitar modo autorizado, verificação de e-mail quando exigida e nome preexistente. Retomar sem duplicar benefício ou escola. |
| E02 | Nome repetido e retorno ao assistente | Sugerir endereço disponível, preservar endereço já publicado e recuperar a última etapa. |
| E03 | Origem oficial sem planos ou pacote | Licenciar conteúdo com mídia válida sem publicar a origem. Pular a escolha de modalidade. |
| E04 | Lote misto com saldo zero, duplo clique e falha em um item | Um rascunho por seleção, nenhum débito, modo explicado por curso e retomada isolada. |
| E05 | Modelo completo com dados de venda e imagens da origem | Conferir lista permitida, relações recriadas, ausência de identidade, credenciais e links de pagamento herdados. |
| E06 | Escola sem armazenamento próprio | Logotipo, capa, vitrine, leitura de apostila licenciada, publicação e emissão revisada funcionam com R2 global. Curso só com vídeos não exige R2 próprio. |
| E07 | Link externo, upload próprio e cota cheia | Link dispensa R2 próprio. Envio próprio solicita conexão no momento correto. Cota não bloqueia estudo nem emissão. |
| E08 | Duas escolas e um arquivo compartilhado | Uma versão física. Apenas acessos autorizados. Trocar de escola, curso ou ID de página não concede leitura indevida. |
| E09 | Revisão válida, revisão quebrada, reversão e bloqueio parcial | Atualizar somente o mesmo item autorizado. Manter a última versão válida em falha, restaurar com histórico e respeitar bloqueios. |
| E10 | Certificado genérico e substituição de arte | Exigir revisão para habilitar emissão, preservar documento anterior e validar frente, verso e leitura do QR. |
| E11 | Três planos, só um link e outro curso pendente | Publicar apenas o curso escolhido com o plano elegível. Sem destaque, barra ou upgrade apontando para plano indisponível. |
| E12 | SMTP global, SMTP próprio e falha de envio | Remetente e marca corretos, limite isolado, matrícula preservada, alerta acionável e reenvio sem débito. |
| E13 | Matrícula manual e confirmação posterior | Mesmo acesso sem cobrança repetida. Dúvida de identidade vai para revisão sem apagar a compra. |
| E14 | Kavoo com amostra fictícia, checkout nulo e oferta desconhecida | Nenhum vínculo inventado. Permitir confirmação com IDs reais. Não criar acesso ou saldo durante teste. |
| E15 | Compra aprovada com dois itens e só um vinculado | Uma matrícula, uma pendência com motivo. Ao corrigir, concluir só o segundo item. Reenvio mantém o saldo. |
| E16 | Evento indevido, duplicado ou de outra conta | Não conceder acesso. Distinguir quiz, abandono, teste, cobrança pendente, reembolso e compra de créditos. |
| E17 | Mesmo código em conexões distintas e integração universal existente | Impedir atribuição ambígua e manter o histórico e a estratégia de identificação dos vínculos anteriores. |
| E18 | Último crédito disputado, combo sem saldo e bloqueio comercial | Sem débito parcial ou duplicado. Saldo e extrato conferem. Direitos anteriores permanecem. |
| E19 | Início, alerta e link público | Dados reais da escola ativa. Revisão abre a compra certa. Link copiado funciona fora do painel. Rascunho não se apresenta como público. |
| E20 | Larguras de 360, 768, 1280 e 1440 px | Sem corte ou rolagem horizontal global. Testar toque, teclado, foco, leitor de tela, textos e erros. |
| E21 | Escola antiga, mídia privada e retorno da implantação | Leitura original preservada, sem recadastro obrigatório, perda de dados ou alteração de saldos. |
| E22 | Jornada completa da seção 1 | Evidenciar saldo 10 → 9 → 8, segundo curso em rascunho e primeira entrega com identidade correta. |
| E23 | Cadastro gratuito público com benefício desligado | Criar uma conta, uma parceira e um vínculo após confirmação. Acessar catálogo sem cobrança, documento ou saldo. Não pedir o nome da escola de novo. |
| E24 | E-mail já cadastrado, link expirado, reenvio e confirmações simultâneas | Retomar com autenticação e somente na escola autorizada. Sem troca de senha, segundo vínculo indevido, duplicidade ou acesso antes da confirmação. |
| E25 | Super Admin alterna os três modos | Botão, formulário e servidor respeitam o modo. Login, direitos e saldo de escolas ativas continuam disponíveis. |
| E26 | Cadastro gratuito com boas-vindas automáticas ou por resgate | Sem documento, acesso ao catálogo com benefício pendente. Com documento elegível, uma concessão conforme pacote. Mesmo documento ou repetição não gera outra concessão. |

### Critérios de liberação e acompanhamento

Começar com escolas de teste elegíveis. Separar homologação da operação manual, integração Kavoo e compra de pacotes. Registrar resultado por fluxo. Só confirmar a integração paga depois de conferir uma transação controlada, a identificação da origem, a entrega, o reenvio e o tratamento das pendências. Se falhar, pausar o recurso afetado e preservar matrícula manual, direitos adquiridos, dados e histórico.

Medir a proporção de escolas que importam o primeiro curso, tempo até publicação e primeira matrícula, abandono por etapa, compras aguardando vínculo, tempo até entrega, reenvios, consumo de armazenamento e falhas de envio por escola. Separar dados de teste. Interromper a operação afetada diante de débito duplicado, vazamento entre escolas ou perda de acesso adquirido.

## 12. Referências visuais e primeiro encaminhamento

O pacote de desenvolvimento contém os cinco PNGs na pasta **telas**. Os preços, volumes, endereços e nomes são ilustrativos. O comportamento descrito neste PRD prevalece sobre textos antigos dos protótipos.

| Arquivo no pacote | Aplicação |
|---|---|
| `telas/00-cadastro-gratuito.png` | Cadastro público de conta e escola em uma só tela. Após a confirmação, abrir o catálogo. |
| `telas/01-escola.png` | Para quem ainda não informou o nome da escola. Nome, endereço sugerido e prévia. Usar as etapas no plural e a ação **Escolher cursos**. |
| `telas/02-catalogo.png` | Seleção de vários cursos. O texto de um crédito vale para cursos simples. Calcular sempre o custo real. |
| `telas/03-vendas.png` | Configuração dos links de um curso. Acrescentar a situação da automação por plano e acesso ao vínculo assistido. |
| `telas/04-inicio.png` | Visão diária. Renderizar apenas pendências existentes e ações disponíveis no contexto atual. |

**Outras referências consultadas.** Design System Administrativo do EduFlow v1.0, documentação dos webhooks da Kavoo fornecida em 20 de dezembro de 2026 e amostra anterior de teste com checkout vazio. A documentação oferece o formato de dados, mas não comprova que um link avulso sempre identifique uma oferta.

**Primeira entrega para o desenvolvimento · DEV-ESC-00**

> Leia o PRD e o PDR de créditos globais. Compare a versão atual do repositório com a referência indicada na seção inicial. Identifique o que já foi entregue em DEV-CG e marque sobreposições. Confirme a integração com DEV-CG-05 e reproduza em ambiente isolado o cadastro gratuito de conta e escola e o caminho de uma parceira sem R2 e SMTP próprios, com saldo zero e dois cursos disponíveis. Registre os bloqueios atuais de importação, publicação, entrega e ativação do webhook. Entregue testes de referência, mapa de impacto e proposta de migração reversível antes de modificar o fluxo de produção. Não altere saldos reais nem dispare comunicações reais durante esse levantamento.
