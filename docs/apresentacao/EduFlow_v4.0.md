# EduFlow — Especificação consolidada v4.0 | MVP

> **Revisão de implementação — 12/12/2026: Apresentação implementada; escopo ampliado.** Apresentação/vitrine, cadastro por curso, formulários, benefícios, depoimentos e acesso às seções já têm implementação. A renderização atual é compartilhada; campos B/C no modelo não comprovam layouts independentes.
>
> As exclusões abaixo de alunos, matrículas, mídia paga e emissão ficaram superadas: esses recursos já existem. PDF.js e upload PDF também não descrevem o fluxo operacional, que usa páginas em imagens. As partes funcionais/visuais abaixo preservam o planejamento de apresentação e não substituem os guias atuais. Consulte a [especificação atual](../produto/especificacao.md), o [painel](../produto/painel-administrativo.md), a [arquitetura](../tecnico/arquitetura.md) e as [pendências](../pendencias.md). Esta revisão é estática, sem execução de testes ou validação de produção.

## Planejamento original preservado


**Data:** 06/12/2026  
**Projeto piloto:** CR Cursos  
**Destinatário:** desenvolvimento e operação  
**Status:** concepção funcional e visual aprovada; detalhamentos técnicos propostos para implementação e homologação.

Este é o documento único de referência. Substitui a especificação v3.0, o anexo administrativo v3.1 e o Design System v1.0. As regras anteriores foram preservadas quando compatíveis; as alterações explícitas desta versão prevalecem. A parte I reúne requisitos funcionais; as partes II e III consolidam administração e interface. As imagens são referências, não contratos pixel a pixel. O código atual não foi auditado.

**Decisões de implementação:** as apostilas usam o leitor WebP e o envio de páginas em imagem. A importação em lote por texto continua disponível para títulos. O cadastro e a entrega de links são controlados pelo EduFlow. O acesso direto a uma URL pública do R2 conhecida ou compartilhada continua disponível. Cursos com apresentação usam inscrição por curso. Nos demais, permanece a credencial escolar. As ofertas no ambiente de estudos seguem a configuração do curso, e a guia Planos de C habilita compra direta. A política atual de retenção foi mantida.

**Legenda:** regras aprovadas = decisões de produto; recomendações/propostas = definições técnicas sugeridas que o desenvolvedor deve validar; pendências = decisões ainda não fechadas. Não interpretar exemplos, números ilustrativos ou elementos incidentais dos mockups como requisitos novos.

# Parte I — Especificação funcional e técnica

## 1. Objetivo do produto

Construir uma aplicação web multi-escola para publicar **funis de conversão educacional**: uma landing page com experiência de ambiente de aprendizagem. A função do EduFlow é capturar leads, demonstrar o curso por meio de conteúdo gratuito e converter visitantes em compradores por checkout externo.

Não é um EAD completo. Não processa pagamentos, não emite certificados, não hospeda conteúdos pagos e não administra alunos, matrículas formais ou progresso pedagógico em servidor. O cadastro gratuito é uma inscrição comercial simplificada, sem obrigação financeira e sem conta com senha; a entrega paga permanece externa.

### 1.1 Princípios

- Entregar valor, apresentar o curso e permitir diferentes estratégias de aquisição, conforme configuração por curso.
- Preservar o acesso público quando a apresentação e os bloqueios não estiverem ativos.
- Capturar dados apenas quando o visitante realiza uma inscrição ou solicita material condicionado ao cadastro; explicar finalidade e condições.
- Reutilizar os mesmos dados, componentes e regras comerciais; não construir landing pages manualmente.
- Interface mobile-first, com pouco ruído, sem pressão artificial nem promessas enganosas.
- Reduzir trabalho administrativo com importação em lote e geração automática da apresentação.
- Uma aplicação e um sistema comercial multi-escola, com isolamento de dados e rastreamento.

### 1.2 Escopo

| Dentro do MVP | Fora do MVP |
|---|---|
| Login administrativo, escolas, cursos e identidade visual | Conta de aluno com senha, recuperação de acesso e matrícula formal |
| Apresentação opcional B/C, formulário aparente ou por botão | Construtor livre de landing pages e temas ilimitados |
| Inscrição gratuita, leads e autorização de acesso a conteúdos gratuitos condicionados | CRM completo, automação de WhatsApp, disparos e funis de mensagens |
| Apostilas e videoaulas públicas, condicionadas e prévias premium | Hospedagem/entrega paga, provas, atividades, gamificação |
| Módulos opcionais e importação em lote | Progresso de aprendizagem em servidor |
| Modelos de certificados vinculados a planos | Emissão e validação de certificados |
| Planos, barra comercial e checkout externo | Pedidos, pagamentos, webhooks, checkout interno, upgrades e créditos |
| Pixel Meta, UTMs, leads e métricas comerciais | Marketplace, afiliados, assinaturas SaaS, domínios personalizados |

A retomada local da página do PDF não representa acompanhamento pedagógico. A inscrição e o uso gratuito não geram dívida nem compromisso de compra.

## 2. Jornada e estratégia de entrada

```mermaid
flowchart TD
    A[Anúncio / WhatsApp / link público] --> B{Apresentação ativa?}
    B -->|Não| E[Ambiente de estudos]
    B -->|Sim| C[Apresentação B ou C]
    C --> D{Cadastro obrigatório?}
    D -->|Sim| F[Formulário de inscrição gratuita]
    D -->|Não| E
    C -->|Inscrição voluntária| F
    F -->|Sucesso| E
    E --> G{Disponibilidade do conteúdo}
    G -->|Público| H[Leitor ou player]
    G -->|Mediante cadastro| F
    G -->|Premium| I[Planos]
    H --> I
    E --> I
    C -->|Planos visíveis na apresentação C| I2[Ofertas na apresentação]
    I --> J[Checkout externo]
    I2 --> J
    J --> K[Entrega e certificação externas]
```

### 2.1 Configuração por curso — decisões aprovadas

| Campo | Opções / comportamento |
|---|---|
| Ativar apresentação | Sim/não. Desativada: entrada direta na primeira aba disponível, como na versão anterior. |
| Estilo | B — apresentação minimalista; C — vitrine de curso. Ambos usam o design system atual. |
| Exibição do formulário | Aparente na página ou aberto por botão. Independente do estilo escolhido. |
| Cadastro obrigatório | Sim/não. Quando sim, o visitante deve inscrever-se para entrar no ambiente de estudos. |
| Exibir guia Planos na apresentação | Sim/não, apenas no estilo C. Não altera a aba Planos do ambiente de estudos nem a barra comercial existente. |
| Depoimentos | Opcionais, com dados reais e autorização; sem registros, não renderizar seção. |

**Recomendação para compatibilidade:** apresentação desativada por padrão nos cursos existentes; cadastro obrigatório desativado, estilo C e formulário por botão como defaults iniciais sugeridos para novos cursos. Guia Planos na apresentação desativada por padrão (a validar). Não criar um gerenciador de testes A/B: as opções permitem alternância manual e experimentos externos; medição deve registrar a configuração efetivamente exibida.

### 2.2 Regras de navegação e inscrição (detalhamento técnico proposto)

- Apresentação ativa: rota raiz mostra a apresentação; o ambiente de estudos mantém abas, leitores, player e regras comerciais existentes. Não inserir as abas de estudos no rodapé da apresentação. As guias do estilo C pertencem à vitrine, não ao ambiente de estudos.
- Cadastro opcional: oferecer ação clara **Continuar sem cadastro** ou **Explorar o curso**; CTA de inscrição abre o mesmo formulário. Cadastro obrigatório: não oferecer bypass para o ambiente de estudos. A prévia curricular, certificações e apresentação continuam visíveis antes da inscrição.
- Guia Planos em C, quando habilitada e havendo ofertas, exibe os mesmos planos publicados, com compra direta por checkout externo. Proposta: não exigir inscrição gratuita para quem já deseja comprar por esta vitrine. Validar esta exceção comercial com o responsável antes de ativar; não alterar a promessa de acesso gratuito.
- Se a apresentação estiver desativada, opções específicas dela ficam inativas; conteúdos individuais condicionados continuam funcionando. Se cadastro obrigatório estiver ativo na apresentação, proteger no servidor as rotas de estudo e seus assets, inclusive acessos por URL direta; ao receber o cadastro, retomar o destino original validado.
- Uma inscrição válida libera o ambiente (quando obrigatório) e os conteúdos gratuitos condicionados do mesmo curso. Não libera conteúdo premium, não confirma compra nem cria matrícula formal. Ao retornar no mesmo navegador com sessão válida, dispensar novo formulário e oferecer **Continuar estudando**; recomendação: preservar acesso à apresentação por link específico, sem exigir que o visitante a percorra novamente.
- Ao abrir conteúdo condicionado sem inscrição, mostrar o formulário reutilizável, informando o que será liberado. Após sucesso, abrir o conteúdo solicitado. Cancelamento mantém o visitante onde estava. O cadastro opcional não elimina a exigência de inscrição para itens individualmente condicionados.
- Comprar não exige consumo prévio de conteúdo. Após checkout, entrega e suporte pós-compra são externos; não há estado individual de comprador.

### 2.3 Formulário e leads (detalhamento técnico proposto)

**Campos mínimos sugeridos:** nome e WhatsApp (com DDI/DDD quando aplicável). Não solicitar CPF, e-mail, senha ou endereço neste MVP. Textos: “Inscreva-se gratuitamente” / “Começar a estudar grátis”; nunca sugerir contratação paga. Exibir informação de privacidade e finalidade; autorização para receber ofertas por WhatsApp deve ser separada, clara, facultativa e não pré-marcada quando utilizada. Recusar marketing não deve bloquear o acesso prometido. A escola deve validar a base legal, texto de privacidade e retenção aplicáveis antes de publicar.

**Fluxo:** validar nome e telefone no servidor, normalizar telefone (ex.: E.164), evitar duplicação por escola + curso + telefone normalizado, gravar origem/UTMs permitidas e timestamps, registrar a inscrição e conceder acesso no servidor. Usar transação, proteção contra duplo envio e rate limit. Não confiar em `localStorage` ou no ID fornecido pelo navegador como autorização. Não exibir dados anteriores nem conceder acesso a dados pessoais com base apenas em telefone digitado. Como não há OTP neste MVP, o número é declarado, não verificado: não apresentar leads como contatos confirmados. Retentativas não devem sobrescrever consentimento silenciosamente ou disparar evento de novo lead.

**Persistência sugerida:** sessão/credencial opaca e aleatória, vinculada a escola e curso, com cookie seguro, HttpOnly, SameSite adequado e expiração configurada; validação no servidor e possibilidade de revogação. Não sincronizar entre aparelhos nem prometer acesso permanente. Se o cookie expirar ou for removido, solicitar nova inscrição sem duplicar o lead. Prazo de sessão e retenção dependem de validação operacional/privacidade; não são decisões aprovadas. O acesso a PDFs condicionados deve ser autorizado na rota de leitura/download; usar armazenamento privado e entrega autorizada (incluindo Range e cache privado quando necessário). Vídeos externos incorporados não são DRM e URLs podem ser compartilhadas; o controle é sobre a experiência EduFlow, não sobre redistribuição fora dela.

**Operação mínima sugerida:** listagem de leads por escola/curso, data, origem e autorização comercial; busca, deduplicação e tratamento de pedidos de exclusão/revogação conforme política. Sem disparos ou CRM nesta entrega. Não enviar telefone, nome ou outros dados pessoais em pixel, URL, UTMs ou logs públicos.

## 3. Multi-escola, identidade e acesso administrativo

Uma aplicação, banco de dados compartilhado, isolamento por `school_id`. A CR Cursos será a primeira escola, sem tratamento especial no código.

### 3.1 Escola

Campos mínimos:

| Campo | Regra |
|---|---|
| Nome | Nome público da escola |
| Slug | Único na plataforma |
| Logotipo | Upload de imagem |
| Cor principal | HEX válido |
| Cor dos botões comerciais | HEX válido |
| WhatsApp | Contato de suporte com formato validado |
| Status | Ativa/inativa |
| Pixel Meta | Identificador opcional |
| Dados legais e links de termos/privacidade | Necessários conforme a operação de publicação |

A personalização visual é limitada a logo e duas cores. Não implementar editor de layout, fontes personalizadas, estilos de botões ou CSS/JS livre. Fundo predominantemente branco, tipografia comum, espaçamento consistente, ícones padronizados. Aplicar cores por variáveis CSS e assegurar contraste adequado, ajustando cor do texto ou rejeitando combinação ilegível.

Para CR Cursos, usar o logotipo aprovado, cor principal `#06498F` e CTA `#087E30`; azul-marinho `#06295C` pode servir como referência de tons escuros no design-base. Inter é a referência tipográfica do manual de marca. Não exigir mascote, banners ou ilustrações na página pública.

### 3.2 Administração e permissões

- Superadministrador: gerencia escolas, vínculos de administradores e visualiza dados de todas as escolas mediante contexto explícito.
- Administrador de escola: gerencia somente as escolas para as quais foi autorizado.
- Um painel comum, com seletor de escola apenas quando necessário. Não criar RBAC granular, painéis independentes ou autoatendimento de clientes SaaS neste momento.
Autenticação com credenciais é exclusivamente administrativa; visitantes podem realizar inscrição gratuita sem senha, com autorização de acesso por curso.

### 3.3 URLs

Exemplo indicativo: `https://dominio-da-plataforma/cr-cursos/auxiliar-administrativo`.

Usar um domínio central e slugs por escola e curso, com unicidade do slug do curso dentro de cada escola. Domínio real será definido na implantação. Resolver escola e curso no servidor; escolas inativas e cursos não publicados não devem ser expostos. Reservar prefixos como `/admin` para evitar colisões.

## 4. Painel administrativo

### 4.1 Navegação principal

| Menu | Finalidade |
|---|---|
| Dashboard | Visitas e interações comerciais, por escola, curso e período |
| Escolas | Cadastro, marca, status, contatos e pixel |
| Cursos / Produtos | Criar, editar, duplicar, visualizar, publicar e arquivar páginas |
| Leads | Consulta operacional proposta, com escola/curso e autorização comercial |
| Administradores / Configurações | Contas administrativas e vínculos autorizados |

**Curso e produto são a mesma entidade.** Não criar catálogo separado de produtos, ofertas, certificados avulsos ou módulos no menu principal.

### 4.2 Editor de curso

```text
Cursos / Produtos
  └── Editar curso
       ├── Informações gerais
       ├── Estratégia de conversão / Apresentação
       ├── Apostilas
       ├── Videoaulas
       ├── Certificados
       └── Planos
```

- Informações gerais: nome, slug, descrição curta, escola, status, capa opcional e pixel específico opcional; informações de entrega/suporte quando necessárias.
- Estratégia de conversão: opções da seção 2.1; campos comerciais e depoimentos conforme seção 7.0.
- Apostilas e Videoaulas: conteúdos e módulos independentes, cadastro em lote e disponibilidade em três níveis.
- Certificados e Planos: preservar cadastros e vínculos existentes.
- Leads: listagem operacional mínima sugerida, em menu ou subpágina conforme escolha do DEV; escopo obrigatório por escola/curso. Não criar CRM.

Não criar seção independente de módulos nem configuração livre de navegação. A única exceção aprovada de visibilidade manual é a guia Planos da apresentação C; as abas do ambiente continuam automáticas.

### 4.3 Fluxo de publicação

Criar curso em rascunho → adicionar conteúdo → cadastrar certificados, se houver → cadastrar planos e vincular certificados → conferir prévia → publicar.

Recomendação operacional: prévia autenticada no layout real (B/C e formulário, sem criar leads ou métricas de produção nem encaminhar compras reais). Publicação valida arquivos, vídeos, planos, vínculos, preços e links, além dos campos comerciais aplicáveis e textos de privacidade quando houver captura. Permitir curso apenas com planos ou conteúdo gratuito sem planos, ocultando CTA comercial e emitindo aviso. Conteúdo premium exige ao menos um plano ativo. Não publicar página vazia.

Duplicar estrutura na mesma escola para novo rascunho, incluindo opções da apresentação, textos, conteúdos, módulos, certificados, planos, associações e ordem. Remapear IDs, revisar checkout e pixel antes da publicação. Não copiar leads, sessões, consentimentos ou métricas. Depoimentos não devem ser replicados automaticamente se não forem pertinentes ao novo curso (proposta). Arquivos podem ser reutilizados com segurança; não apagar arquivo referenciado. Duplicação entre escolas fora do MVP.

## 5. Conteúdo: apostilas e videoaulas

### 5.1 Regras compartilhadas

Cada conteúdo tem título, ordem, tipo (`pdf` ou `video`), disponibilidade (`public`, `registered`, `premium` — nomes técnicos sugeridos), status de publicação e módulo opcional.

| Disponibilidade | Comportamento público | Dados necessários |
|---|---|---|
| Gratuito | Abre leitor PDF ou player, salvo bloqueio global do ambiente | Título e arquivo PDF/link autorizado |
| Gratuito mediante cadastro | Sem inscrição, abre formulário; com inscrição, abre leitor/player | Título e arquivo PDF/link autorizado, protegido no EduFlow |
| Premium | Mostra cadeado; clique leva a Planos após as regras de entrada aplicáveis | Apenas título; descrição opcional |

Migrar `is_free=true` para `public`, `false` para `premium`, preservando registros. Não manter dois campos concorrentes como fonte de verdade. Não exigir duração, professor, miniatura, anexo ou URL de aula premium; não cadastrar arquivos pagos. Usar ícones padrão de documento, reprodução, inscrição/cadeado e pasta, acompanhados de rótulos textuais. Diferenciar claramente gratuito com cadastro de premium pago.

### 5.2 Módulos independentes e opcionais

- Cada curso pode ter zero, um ou muitos módulos de apostilas e, independentemente, zero, um ou muitos módulos de videoaulas.
- Um item pode pertencer a um módulo do mesmo curso e tipo ou ficar sem módulo.
- Criar, renomear, excluir (sem apagar conteúdo por acidente) e reordenar módulos dentro da respectiva seção. Permitir mover itens entre módulos e retirar do módulo.
- A lista pública usa agrupamentos recolhíveis quando houver módulos. Se não houver, usa lista simples.
- Recomendação para o DEV: manter itens sem módulo como lista própria antes dos grupos e permitir ordenação dentro dessa lista, dos módulos e dentro de cada módulo. Não implementar ordenação arbitrária de árvore ou submódulos aninhados. Ao remover módulo, mover seus itens para a lista sem módulo mediante confirmação.
- Preferir arrastar e soltar na administração, com alternativa por botões de mover para cima/baixo, inclusive para acessibilidade e uso no celular.

### 5.3 Cadastro em lote de videoaulas por texto

Disponibilizar ação **Importar lista** em Videoaulas. O administrador cola títulos, um por linha. Linhas iniciadas com `#` indicam início de módulo. Linhas vazias são ignoradas.

Exemplo:

```text
Apresentação do curso

# Fundamentos da Administração
O papel do auxiliar administrativo
Perfil profissional
Comunicação empresarial

# Rotinas administrativas
Organização de documentos
Atendimento ao cliente
Gestão do tempo
```

Resultado: 7 aulas, sendo 1 sem módulo e 6 em dois módulos. Sem `#`, todos os títulos ficam sem módulo (ou no módulo de destino escolhido, caso o DEV disponibilize seleção simples).

Fluxo: colar texto → analisar → mostrar prévia com totais e agrupamentos → alertar duplicidades → confirmar importação → editar itens necessários.

Regras:

- Todas as aulas importadas começam como premium, sem URL.
- O administrador pode tornar a aula gratuita pública ou gratuita mediante cadastro, fornecendo link válido antes de publicar.
- Reconhecer `#` como marcador, remover espaços e marcadores simples de lista (`-`, `•`), sem alterar o título substantivo.
- Não criar módulos vazios silenciosamente. Sinalizar linhas inválidas ou cabeçalhos sem conteúdo.
- Alertar duplicidades dentro do lote e em relação aos registros existentes, no contexto do curso/tipo/módulo; permitir título repetido intencional mediante confirmação. Não sobrescrever dados automaticamente.
- Recomendação: reaproveitar módulo existente de mesmo nome na mesma seção após explicitar isso na prévia; manter os demais registros inalterados. Confirmar importação em transação, evitando registros parciais ou duplicação por duplo clique.
- Não implementar IA, importação Excel, integração com plataformas de aula ou scraping para importar grades.

### 5.4 Cadastro em lote de apostilas

Dois caminhos:

1. **Upload múltiplo:** selecionar/arrastar PDFs; título derivado do nome; módulo existente, novo ou nenhum. Por padrão, gratuito público; permitir selecionar disponibilidade gratuita mediante cadastro na revisão. Prévia permite revisar títulos, arquivos, destino e ordem.
2. **Importar lista:** mesmo formato por texto e `#` usado nas videoaulas, para prévias premium sem enviar PDFs.

Não exigir arquivo para prévia premium. Gratuito público ou condicionado exige arquivo válido antes da publicação. Ao mudar disponibilidade ou despublicar, revogar acesso público indevido e invalidar cache; cópias anteriormente baixadas não podem ser revogadas.

Recomendação técnica: upload em lote com validação por arquivo, limite de tamanho/quantidade configurado na infraestrutura, indicação de falhas e possibilidade de reenviar arquivos com erro. Não prometer transação atômica entre storage e banco sem tratamento de falhas; limpar arquivos órfãos. A ordenação inicial pode seguir a sequência exibida na prévia.

## 6. Certificados e planos: uma única lógica comercial

**Certificado é um benefício; plano é a oferta vendável.** Esta regra substitui a entidade genérica `offers` e os certificados avulsos com checkout próprio propostos na v2.0.

### 6.1 Certificados

Campos:

- Nome/título da certificação.
- Carga horária (horas, valor positivo).
- Imagem pronta do modelo de certificado (um upload por certificado; sem editor).
- Descrição curta e requisitos reais para obtenção.
- Ordem de apresentação e status.
- Planos vinculados (relação muitos-para-muitos, editável pelo formulário de plano ou certificado).

Certificado **não possui preço nem checkout**. Um certificado pode estar em diversos planos do mesmo curso; um plano pode incluir zero, um ou vários certificados. A certificação de Informática pode aparecer no curso/produto Auxiliar Administrativo como benefício de um combo, sem exigir cadastro de uma segunda página para esse benefício.

A aba pública exibe a imagem, nome, carga horária, condições e botão **Quero meu certificado**. Identificar a imagem como modelo ilustrativo; não usar documentos com dados pessoais reais. Clicar no botão leva à aba Planos, mantendo todas as ofertas visíveis, mas destacando os planos que incluem o certificado selecionado. Não redirecionar diretamente ao checkout.

Não publicar certificado sem pelo menos um plano ativo vinculado. Se a última associação comercial válida for desativada, ocultar automaticamente o certificado da página e alertar o administrador. Não deixar CTA sem destino.

A aplicação não emite certificados e não verifica conclusão. A plataforma externa deve cumprir os requisitos divulgados. Carga horária deve corresponder à formação real, e não apenas ao preço escolhido. Não prometer certificação automática sem conclusão nem reconhecimento oficial sem comprovação.

### 6.2 Planos

| Campo | Regra |
|---|---|
| Nome | Obrigatório |
| Subtítulo/descrição curta | Opcional |
| Preço | Valor monetário em centavos no banco |
| Benefícios | Lista de textos simples, ordenável |
| Certificados incluídos | Seleção múltipla, somente do mesmo curso |
| Texto do botão | Personalizável; padrão `Escolher plano` |
| Link de checkout | HTTPS, obrigatório para plano ativo |
| Informação de entrega | Plataforma/destino e condições comerciais reais |
| Recomendado | Opcional; no máximo um por curso |
| Texto de destaque | Opcional; padrão `Recomendado` |
| Ordem de exibição | Definida pelo administrador |
| Status | Ativo/inativo |

Sem número fixo de planos, sem hierarquia obrigatória e sem cálculo de direitos. Um plano pode vender aulas, materiais, combo ou somente a certificação de uma formação gratuita. Para vender apenas certificado, criar um plano normal chamado, por exemplo, `Certificado Digital`, vinculado à certificação correspondente; não criar fluxo separado.

A lista de benefícios é descritiva. Os certificados vinculados devem aparecer automaticamente nos cards dos planos, com nome e carga horária, evitando que o administrador tenha de duplicar essas informações em texto. Não calcular carga horária de aprendizagem de conteúdos a partir de preços ou quantidade de aulas. Se exibir soma das horas dos certificados, identificá-la como soma de formações distintas e evitar dupla contagem.

Ordenação administrativa por arrastar e soltar (com alternativa por setas). O plano recomendado mantém destaque independentemente da posição. Não pré-selecionar plano nem ocultar os mais baratos. Cards verticais no celular; no desktop podem ficar lado a lado quando houver espaço, preservando ordem e leitura.

Somente o botão de compra de um plano conduz ao checkout externo. Não construir checkout interno, carrinho ou cálculo de upgrade. Alterar preço no painel não altera preço no checkout externo; a escola precisa manter ambos coerentes.

### 6.3 Configuração comercial inicial — CR Cursos

| Plano | Preço aprovado | Benefícios a validar na entrega externa | Certificados vinculados |
|---|---:|---|---|
| Básico | R$ 9,90 | 10 videoaulas básicas | Nenhum |
| Profissional | R$ 49,90 | Aulas básicas e avançadas | Auxiliar Administrativo — 40h |
| Completo | R$ 97,00 | Profissional + Informática do Básico ao Avançado | Auxiliar Administrativo — 40h e Informática — 200h |

Profissional recomendado; Básico primeiro na ordem e, por padrão, usado na barra. Apostilas gratuitas são acessíveis antes da compra conforme a estratégia de cadastro configurada. As 240h representam dois certificados separados, não um documento adicional de 240h. Não incluir antigos bônus, carta de estágio ou oferta de 210h automaticamente.

Certificado vendido isoladamente é uma possibilidade suportada pela arquitetura, não uma quarta oferta já aprovada. Valor, nome, carga horária, requisitos e link desse eventual plano ainda não foram definidos. Não publicar exemplos de preços como ofertas reais.

## 7. Interface pública: mobile-first

### 7.0 Apresentação do curso — nova tela opcional

A apresentação é uma vitrine autogerada, não um construtor de páginas. Mantém cabeçalho compacto com marca/suporte, tipografia e componentes do design system. A página deve ter respiro visual, poucos destaques e um CTA principal de inscrição. Não usar menu hambúrguer sem função, identidade de escola fixa, selos sem comprovação ou densidade de peça publicitária.

**Estilo B — minimalista.** Primeira dobra: capa ou imagem, título, breve promessa profissional, benefícios essenciais e área de inscrição (formulário aparente ou CTA). Resumo de quantidades abaixo. Proposta: as listas/certificações autogeradas aparecem abaixo em seções compactas, sem navegação de guias adicional. Sem menu inferior de estudos na apresentação. A composição completa abaixo da primeira dobra de B não foi aprovada em imagem específica; reutilizar os componentes de C sem aumentar a densidade.

**Estilo C — vitrine de curso.** Primeira dobra: capa ou vídeo de apresentação opcional, título, descrição, resumo de quantidades e guias **Sobre / Conteúdo / Certificados / Planos** (esta última opcional pelo admin e somente com planos ativos). Em Sobre, benefícios/objetivos e CTA. Segunda dobra/continuação: grade programática expansível, apostilas em lista curta com “Ver todas”, opções de certificação com modelos reais e carga horária, depoimentos opcionais. Usar CTA fixo de inscrição na variante por botão; na variante aparente, mostrar o formulário no fluxo e usar ação de rodapé que leve até ele quando fora da tela (proposta). Guias podem ser âncoras de rolagem ou navegação de seções; proposta inicial: âncoras que mantêm a continuidade da segunda dobra, com estado ativo e acessibilidade. Não duplicar conteúdo em duas árvores de interface. O comportamento exato das guias ainda precisa de homologação.

| Elemento da apresentação | Origem |
|---|---|
| Logo, cores, suporte | Escola |
| Nome do curso | Curso |
| Capa | Imagem opcional do curso; fallback textual |
| Descrição/promoção curta | Descrição do curso; proposta de campo comercial opcional separado se necessário |
| Vídeo de apresentação | URL opcional de provedor autorizado; não contar como aula salvo se cadastrada como conteúdo |
| Benefícios profissionais | Lista de textos simples, opcional, sem duplicação de grade |
| Total e títulos das apostilas | Conteúdos publicados tipo PDF, ordenados por módulos e itens |
| Total e títulos das aulas | Conteúdos publicados tipo vídeo, ordenados por módulos e itens |
| Certificações | Certificados publicados associados a pelo menos um plano ativo, imagens e horas cadastradas |
| Planos | Mesmos planos ativos, sem nova entidade; guia opcional de C |
| Depoimentos | Registros reais opcionais (texto, nome de exibição, foto e nota quando autorizados) |

Não exigir que o administrador recadastre listas ou quantidades. Atualizar automaticamente após mudanças no conteúdo publicado. O total inclui todos os níveis publicados; identificar quantos são gratuitos públicos, mediante cadastro e premium, com texto compacto e sem confundir conteúdo disponível na oferta com conteúdo liberado na inscrição. Se não houver registros elegíveis, ocultar seção e guia correspondente (Sobre permanece). Não usar duração de aula se o cadastro não possui esse dado. A grade na vitrine pode ser consultada sem inscrição; abertura de arquivo/player respeita bloqueios. Na vitrine, se a guia Planos estiver oculta, mostrar certificados como informação, sem CTA comercial que contorne essa opção; o CTA de inscrição/continuação permanece. No ambiente de estudos, manter o CTA de certificação original. Se Planos estiver visível, o CTA de certificação pode levar à respectiva seção com o destaque usual (proposta). Certificados pagos não são benefícios automáticos da inscrição, e podem corresponder a formações distintas de um combo.

**Imagens aprovadas:** [B/C e controles](09_apresentacao_B_C_configuracao.png) e [C — segunda dobra](10_apresentacao_C_segunda_dobra.png). O painel desenhado é conceitual; usar controles nativos do admin. Durações, números, depoimentos, capas, logos e certificados ilustrados não são dados de produção. Não adicionar ícones/menu sem função, nem download que contorne cadastro. As referências anteriores do ambiente de estudos estão no índice visual.

### 7.1 Layout-base do ambiente de estudos

- Cabeçalho compacto com logo, nome do curso e suporte se configurado.
- Conteúdo visível imediatamente após entrada autorizada; apresentação desativada preserva entrada direta.
- Navegação inferior fixa e barra comercial acima dela, com áreas seguras. Desktop adapta largura/disposição sem duplicação.
- Fundo claro, texto escuro, ícones padronizados, hierarquia simples, cores da escola. Sem miniaturas individuais de apostilas/aulas.
- Uma ação comercial principal por tela; sem pop-up automático, contagem regressiva fictícia ou pressão por material gratuito. O formulário é acionado por inscrição explícita ou tentativa de acesso condicionado.

Wireframe de referência (dados ilustrativos):

```text
┌─────────────────────────────────┐
│ [Logo da escola]        Suporte │
│ Auxiliar Administrativo        │
├─────────────────────────────────┤
│ Apostilas                       │
│ ▾ Módulo 1 — Fundamentos        │
│   [PDF] Introdução          >   │
│   [PDF] Perfil profissional >   │
│   [🔒] Rotinas administrativas │
│ ▸ Módulo 2 — Gestão             │
│                                 │
├─────────────────────────────────┤
│ Plano Básico                    │
│ R$ 9,90            [Ver planos] │
├─────────────────────────────────┤
│ Apostilas  Aulas  Certif. Planos│
└─────────────────────────────────┘
```

### 7.2 Abas automáticas

| Aba | Condição de exibição |
|---|---|
| Apostilas | Há pelo menos uma apostila publicada |
| Aulas | Há pelo menos uma videoaula publicada |
| Certificados | Há ao menos um certificado publicado e associado a plano ativo |
| Planos | Há pelo menos um plano ativo |

Ordem fixa das abas do ambiente: Apostilas → Aulas → Certificados → Planos. A primeira disponível abre por padrão após entrada autorizada. Não criar configuração de visibilidade/ordem dessas abas. A guia opcional Planos na apresentação C é independente. Links internos podem apontar para uma aba existente, respeitando regras de entrada; se a aba deixou de existir, retornar à primeira disponível. Se nenhuma existir, não publicar página vazia.

### 7.3 Leitor de apostilas

Ao tocar em apostila gratuita pública ou condicionada (após autorização, se necessária), abrir tela interna com PDF.js. Incluir voltar, página atual/total, anterior/próxima, zoom, tela cheia e download; em tela cheia esconder temporariamente menu/barra, restaurando ao sair.

Salvar a última página em `localStorage` no mesmo navegador, usando chave composta por escola, curso, ID do PDF e versão do arquivo, por exemplo `reading:v1:school:course:content:version`. Persistir durante a leitura com debounce e restaurar após carregar o PDF, validando intervalo. Se o navegador bloquear armazenamento, o arquivo mudar ou o cache for apagado, iniciar normalmente na primeira página. Não sincronizar entre aparelhos; não criar contas de visitantes nem gravar progresso individual no servidor.

PDF.js recomendado para navegadores móveis; evitar iframe direto. Renderizar sob demanda, liberar canvas fora da área visível, otimizar arquivos e suportar HTTP Range quando possível. Fornecer alternativa de download/abertura em caso de falha, respeitando autorização. PDFs públicos são baixáveis quando a regra global de entrada permitir; condicionados exigem autorização na entrega. Não implementar DRM.

### 7.4 Videoaulas e conteúdos premium

Vídeos gratuitos públicos ou condicionados (após autorização) por player incorporado de provedor permitido, com URL validada. Não aceitar HTML de iframe arbitrário. Premium mostra título, descrição opcional e cadeado; clique vai a Planos, sem janela comercial e sem checkout direto. Não armazenar URLs pagas. Condicionado abre formulário quando necessário, e retorna ao player/leitor original após inscrição válida.

### 7.5 Certificados e planos

Certificados: cards com imagem de modelo, carga horária, requisitos e CTA para Planos. Planos: cards de preço e benefícios, certificações vinculadas e CTA de compra. Quando houver seleção de certificado, destacar os planos correspondentes sem retirar os demais; recomendação técnica: rolar até o primeiro correspondente e mostrar um indicador discreto, preservando a ordem definida pelo administrador e o destaque de recomendado.

### 7.6 Barra comercial fixa

- Por padrão, mostrar o **primeiro plano ativo da ordem cadastrada**, não necessariamente o mais barato.
- O administrador pode marcar um plano específico para aparecer na barra. Essa escolha é independente do plano recomendado.
- Se o escolhido for desativado ou removido, voltar automaticamente ao primeiro ativo. Sem planos ativos, esconder a barra.
- Exibir nome e preço do plano e CTA `Ver planos`. O botão sempre abre a aba Planos (opção A aprovada), nunca checkout direto.
- Não usar `A partir de` se o preço escolhido não for o menor preço ativo. Preferência de implementação: usar simplesmente nome e preço exato do plano para evitar ambiguidade.
- Ocultar a barra na própria aba Planos, para evitar redundância; não sobrepor controles nem conteúdo.
- Não adaptar ofertas a compras anteriores: esta aplicação não identifica compradores.

## 8. Rastreamento e indicadores comerciais

### 8.1 Pixel Meta — aprovado

- Campo opcional de ID do Pixel por escola e campo opcional por curso.
- Se o curso possuir ID específico, ele substitui o pixel da escola. Não disparar ambos por padrão. Se nenhum existir, não carregar Meta Pixel.
- Validar identificador no servidor; não aceitar snippets JavaScript arbitrários no painel.
- `PageView`: carregamento de página pública efetivo; evitar duplicidade entre inicialização e navegação interna.
- `ViewContent`: visualização da página do curso, com identificador comercial não pessoal.
- `Lead`: proposta de novo evento padrão, somente após inscrição válida que cria um novo lead no escopo do curso, com consentimento de rastreamento quando aplicável; não disparar ao abrir formulário, tentativa inválida ou cadastro repetido. Não enviar nome, telefone ou identificador secreto no payload; não implementar correspondência avançada sem decisão separada.
- `InitiateCheckout`: ação efetiva no CTA do plano que encaminha a checkout externo, uma vez por tentativa. Não disparar ao abrir guia, certificado, conteúdo bloqueado ou barra comercial.
- `Purchase`: não implementar neste MVP. Só plataforma de pagamento ou futura integração válida pode confirmar compra. Não atribuir valor do plano como receita confirmada. Respeitar consentimento/privacidade; material, inscrição e compra funcionam sem pixel. Testar eventos antes de publicar.

### 8.2 UTMs e encaminhamento externo

Preservar `utm_source`, `utm_medium`, `utm_campaign`, `utm_content` e `utm_term` quando presentes e compatíveis com o provedor do checkout. Recomenda-se manter atribuição da entrada durante a navegação na mesma página/sessão, conforme consentimento aplicável. Não encaminhar parâmetros arbitrários, telefone, CPF, e-mail ou URL completa de origem. Não substituir parâmetros essenciais preexistentes no link cadastrado; preservar codificação, query e fragmento. Definir precedência de UTMs de campanha versus UTMs fixas do checkout e testar com o provedor real antes de produção.

O clique comercial deve ser registrado sem atrasar nem impedir a compra. Sugestão: rota controlada pelo backend resolve o plano ativo e destino cadastrado; evento de pixel é disparado no clique real quando permitido, sem depender de callback de terceiros para redirecionar. Não contar prefetch, robôs conhecidos ou simples visita à rota de planos como início de checkout. Usar deduplicação básica por ação e sessão quando disponível.

### 8.3 Dashboard do administrador

Filtros: escola autorizada, curso, período, origem/UTM quando disponível.

| Indicador | Interpretação |
|---|---|
| Visualizações de página | Acessos contabilizados |
| Sessões/visitantes estimados | Sessões observáveis, não pessoas únicas verificadas |
| Apresentações vistas / formulários abertos | Interações de entrada e interesse de cadastro |
| Novos leads por curso | Registros únicos criados com dados declarados, não telefones verificados |
| Taxa de captura | Sessões observadas com novo lead / sessões observadas no mesmo escopo e período |
| Apostilas/aulas abertas | Aberturas, não conclusão/tempo assistido |
| Cliques em conteúdo premium/certificados | Interesse comercial |
| Visualizações de Planos | Interesse nas ofertas |
| Cliques para checkout por plano | Saídas comerciais, não compras |
| Taxa de clique para checkout | Sessões observadas com ao menos um clique / sessões observadas no mesmo escopo e período |

Sem dados de sessão comparáveis, mostrar contagens e, se útil, cliques por 100 visitas, sem rotular como taxa de pessoas. Divisor zero/desconhecido: `—`. Sem confirmação externa não apresentar receita, ticket médio, CAC por comprador ou taxa de vendas. O resultado de negócio desejado é receita por visitante quando a atribuição externa for confiável, não maximizar leads isoladamente.

Eventos internos sugeridos: `page_view`, `presentation_view`, `form_open`, `lead_created`, `registration_reused`, `study_enter`, `pdf_open`, `video_open`, `premium_click`, `certificate_click`, `plans_view`, `checkout_click`. Registrar escola, curso, configuração efetiva de entrada (B/C/desativada, formulário, exigência, guia Planos), UTMs e sessão anônima quando permitidas; sem dados pessoais nos eventos. Diferenciar inscrição, visualização e clique. Deduplicar reenvios e evitar eventos de prévia administrativa. Limitar retenção/metadados. Medir também abandono e acesso aos materiais para detectar atrito; não declarar causalidade a partir de alternância manual sem controle de tráfego.

## 9. Arquitetura técnica proposta (flexível para o DEV)

Monólito modular Laravel, Blade, Tailwind CSS, Alpine.js, MySQL e PDF.js. Utilizar versões suportadas e compatíveis com infraestrutura existente. Não exigir SPA, microsserviços, aplicação nativa ou Redis neste MVP. O desenvolvedor poderá aproveitar stack existente se preservar requisitos e simplicidade. A aplicação precisa de armazenamento de PDFs e imagens; vídeo gratuito por incorporação externa.

### 9.1 Modelo relacional sugerido

| Tabela | Campos essenciais (além de timestamps quando aplicáveis) |
|---|---|
| `users` | `id`, `name`, `email`, `password`, `is_superadmin`, `status` |
| `schools` | `id`, `name`, `slug`, `logo_path`, `primary_color`, `cta_color`, `whatsapp`, `meta_pixel_id`, `legal_info`, `terms_url`, `privacy_url`, `status` |
| `school_user` | `school_id`, `user_id` |
| `courses` | `id`, `school_id`, `title`, `slug`, `description`, `status`, `meta_pixel_id` opcional, `bar_plan_id` opcional, `cover_path` opcional, `presentation_enabled`, `presentation_style`, `registration_display`, `registration_required`, `presentation_show_plans`, `presentation_video_url`, `presentation_benefits` JSON, descrição comercial opcional |
| `modules` | `id`, `school_id`, `course_id`, `type` (`pdf`/`video`), `title`, `sort_order` |
| `contents` | `id`, `school_id`, `course_id`, `module_id` opcional, `type`, `title`, `description` opcional, `availability` (`public`/`registered`/`premium`), `status`, `sort_order`, `pdf_path` opcional, `file_version`, `video_url` opcional |
| `certificates` | `id`, `school_id`, `course_id`, `title`, `hours`, `model_image_path`, `description`, `requirements`, `sort_order`, `status` |
| `plans` | `id`, `school_id`, `course_id`, `name`, `subtitle`, `price_cents`, `benefits` JSON, `checkout_url`, `button_text`, `delivery_info`, `sort_order`, `is_recommended`, `highlight_text`, `status` |
| `certificate_plan` | `school_id`, `course_id`, `certificate_id`, `plan_id` |
| `analytics_events` | `id`, `school_id`, `course_id`, IDs de conteúdo/certificado/plano opcionais, `event_type`, `anonymous_session_id` opcional, configuração da apresentação, UTMs permitidas, `created_at` |
| `leads` | `id`, `school_id`, `course_id`, `name`, `phone_normalized`, origem/UTMs permitidas, timestamps, estado e evidência de autorização comercial quando aplicável (data, versão do texto e revogação) |
| `lead_access` (ou sessão de servidor equivalente) | `id`, `school_id`, `course_id`, `lead_id`, identificador de credencial opaca protegido (hash quando aplicável), expiração, revogação, timestamps |
| `testimonials` (se necessário) | `id`, `school_id`, `course_id`, nome de exibição, texto, foto e nota opcionais, status, ordem; referência de autorização conforme política |

Modelo indicativo, não contrato físico; manter isolamento, unicidade de lead por escola/curso/telefone e chaves coerentes. Depoimentos podem ser JSON validado no curso se mais simples. `certificates` contém somente modelos, não certificados emitidos. `bar_plan_id = null` indica seleção automática. Recomendação única pode ser implementada por referência no curso, sem fontes duplicadas. Não criar tabela de aluno, pedido ou pagamento.

```mermaid
erDiagram
    SCHOOLS ||--o{ SCHOOL_USER : autoriza
    USERS ||--o{ SCHOOL_USER : pertence
    SCHOOLS ||--o{ COURSES : possui
    COURSES ||--o{ MODULES : organiza
    COURSES ||--o{ CONTENTS : apresenta
    MODULES o|--o{ CONTENTS : agrupa
    COURSES ||--o{ CERTIFICATES : apresenta
    COURSES ||--o{ PLANS : vende
    CERTIFICATES ||--o{ CERTIFICATE_PLAN : vincula
    PLANS ||--o{ CERTIFICATE_PLAN : inclui
    COURSES ||--o{ ANALYTICS_EVENTS : registra
    COURSES ||--o{ LEADS : capta
    LEADS ||--o{ LEAD_ACCESS : autoriza
    COURSES ||--o{ TESTIMONIALS : apresenta
```

### 9.2 Integridade e segurança

- Slug de escola único, slug de curso único por escola, vínculos `school_user` e `certificate_plan` únicos. Índices por escola, curso, tipo, status, ordem e data conforme consultas.
- Todas as relações devem pertencer à mesma escola e curso. Um módulo PDF não pode conter aula de vídeo. Validar associação plano–certificado e plano da barra no servidor.
- Garantir no máximo um recomendado por curso com restrição/modelagem ou transação e bloqueio apropriados. Ordenação determinística, inclusive em caso de empate.
- Usar dinheiro em centavos inteiros, nunca float em regras comerciais. Validar preços e URLs no backend.
- Tenant middleware, policies, queries e route model binding delimitados pelo contexto de escola autorizado. Não usar IDs enviados pelo frontend como prova de autorização. Testar ataques por acesso direto a IDs de outra escola, inclusive uploads, duplicação e relatórios.
- Páginas/assets em rascunho privados; PDFs condicionados e conteúdo sob bloqueio global exigem autorização de servidor inclusive em URL direta. Não usar URL pública permanente para material condicionado. Invalidar cache ao alterar status/disponibilidade. Não armazenar arquivos premium para bloquear só na interface.
- Validar MIME real, tamanho e extensão de uploads; nomes seguros e aleatórios. Restringir fontes de vídeo e links de checkout a URLs HTTPS válidas e destinos confiáveis; não aceitar `javascript:`, iframes livres ou redirecionamento fornecido pelo visitante.
- Escapar/sanitizar textos; CSRF, rate limiting, HTTPS, senhas seguras, backups e teste de restauração. Registrar alterações administrativas relevantes, especialmente links, publicação e permissões, sem armazenar segredos.
- Sem scripts livres, compartilhamento automático de dados privados entre escolas ou exposição de PII em URLs, pixels e logs. Validar sessão por escola/curso, evitar enumeração de leads, não aceitar IDs de lead como credencial. Consentimento de marketing separado de acesso e rastreamento; manter tratamento de revogação/exclusão e retenção conforme política validada.

### 9.3 Rotas indicativas

```text
GET  /{school}/{course}                       # apresentação se ativa; senão primeira aba
GET  /{school}/{course}/apresentacao          # acesso explícito à vitrine, quando ativa
GET  /{school}/{course}/apostilas            # ambiente, respeita bloqueio global
GET  /{school}/{course}/apostilas/{content}  # leitor autorizado
GET  /{school}/{course}/apostilas/{content}/arquivo # entrega autorizada, inclusive Range
GET  /{school}/{course}/aulas
GET  /{school}/{course}/aulas/{content}       # player autorizado
GET  /{school}/{course}/certificados
GET  /{school}/{course}/planos                # ambiente; seleção de certificado validada
GET  /{school}/{course}/planos/{plan}/ir       # checkout cadastrado, não aceita URL arbitrária
POST /{school}/{course}/inscricao             # captura / autorização
POST /{school}/{course}/events                # eventos permitidos
/admin/...                                    # CRUD autenticado
```

Rotas/nomes indicativos. Guias da vitrine podem usar âncoras ou parâmetros validados. Todos os endpoints públicos consultam registros publicados da escola/curso resolvidos; middleware/policies aplicam bloqueios conforme seção 2. A compra pela vitrine C quando Planos está ativa é exceção proposta, a validar; não implementar redirecionamento aberto. Clique real, não GET especulativo, registra checkout. Retorno após inscrição deve ser destino interno validado, sem URL arbitrária.

## 10. Ordem de implementação e homologação

| Fase | Entrega mínima |
|---|---|
| 1. Fundação | Login admin, escolas, identidade, isolamento e CRUD; auditar compatibilidade com sistema existente |
| 2. Conteúdo | Módulos, importações, página pública, PDF/vídeo e migração de disponibilidade |
| 3. Comercial | Certificados, planos, barra, checkout e regras preservadas |
| 4. Captura e apresentação | Leads, sessão, controle de acesso, estilos B/C, formulário e guia Planos opcional |
| 5. Operação | Prévia/publicação, duplicação, pixel, UTMs, métricas, testes e documentação |

Se as fases anteriores já estiverem implementadas, preservar e executar apenas alterações necessárias; não reescrever aplicação. Fases não são estimativas de prazo. Demonstrar cada entrega incremental.

### 10.1 Critérios de aceite

| ID | Cenário | Resultado esperado |
|---|---|---|
| T01 | Duas escolas com marcas diferentes | Cada curso usa somente marca e configuração da escola correta |
| T02 | Admin A consulta/edita ID, arquivo ou relatório de B | Acesso negado sem vazamento |
| T03 | Apresentação desativada e sem bloqueio individual | Entrada direta, sem inscrição obrigatória, primeira aba disponível |
| T04 | Curso sem vídeos/certificados | Abas/guia e seções correspondentes não aparecem |
| T05 | Curso só com aulas ou planos | Abre primeira aba existente; sem abas vazias |
| T06 | Curso sem planos | Barra escondida; não mostra destinos comerciais inválidos |
| T07 | PDF gratuito autorizado abre no celular | Leitura, zoom, páginas, tela cheia e download funcionam |
| T08 | Reabrir PDF no mesmo navegador | Retoma página salva por documento e versão |
| T09 | Storage indisponível ou PDF substituído | Leitura continua; página inicial ou posição válida da versão atual |
| T10 | Conteúdo premium por clique ou URL direta | Clique vai a Planos; nenhum arquivo/vídeo pago acessível |
| T11 | Curso com PDFs sem módulo e vídeos em módulos | Organização independente funciona sem exigir correspondência |
| T12 | Importar texto simples sem `#` | Aulas premium criadas diretamente no curso na ordem da lista |
| T13 | Importar lista com `#`, linhas vazias e duplicatas | Prévia correta, alerta de duplicatas, confirmação antes de gravar |
| T14 | Upload múltiplo de PDFs | Títulos derivados dos arquivos, destino escolhido, falhas sinalizadas |
| T15 | Marcar conteúdo público/condicionado sem asset válido | Publicação impedida até completar os dados |
| T16 | Reordenar módulos, conteúdos e planos | Ordem persiste e aparece na página pública |
| T17 | Certificado em dois planos, outro sem certificado | Associação correta e benefícios exibidos automaticamente |
| T18 | Clicar em Quero meu certificado | Aba Planos mostra todas as ofertas e destaca as correspondentes |
| T19 | Desativar último plano associado a certificado | Certificado e CTA deixam de ser exibidos |
| T20 | Criar plano apenas de certificação | Mesmo cadastro, card e fluxo de checkout dos demais planos |
| T21 | Alterar ordem e plano recomendado | Ordem muda; apenas um recomendado, independente da posição |
| T22 | Barra em modo automático | Exibe primeiro plano ativo, mesmo que não seja o mais barato |
| T23 | Selecionar outro plano na barra, depois desativá-lo | Exibe preço correto e volta ao primeiro ativo quando necessário |
| T24 | Clicar na barra ou conteúdo premium (após autorização de entrada quando aplicável) | Vai à aba Planos; não dispara checkout nem `InitiateCheckout` |
| T25 | Clicar no CTA de plano válido | Vai ao checkout correto e registra clique, nunca venda confirmada |
| T26 | Checkout inválido ou plano inativo | Sem redirecionamento indevido; orientação clara de suporte |
| T27 | Pixel escolar e override de curso | Carrega somente pixel efetivo, respeitando consentimento |
| T28 | Navegação e compra com rastreamento bloqueado | Conteúdo e checkout continuam funcionando |
| T29 | UTMs no acesso e checkout com query própria | Preserva parâmetros permitidos sem danificar URL |
| T30 | Curso em rascunho e prévia administrativa | Sem acesso público ou métricas de produção |
| T31 | Duplicar curso | Novo rascunho, associações remapeadas e original intacto |
| T32 | Uso no Android, iPhone e navegador interno do WhatsApp | Leitor, vídeo, abas, barra e links funcionam sem sobreposição |
| T33 | Regras comerciais divergentes do checkout | Revisão administrativa obrigatória; não prometer entrega incorreta |
| T34 | Apresentação ativa, estilo B ou C | Vitrine correta, sem menu inferior de estudos; identidade e dados reais |
| T35 | Formulário aparente ou por botão em cada estilo | Mesmo formulário e regras; sem duplicar lead |
| T36 | Cadastro opcional | Continuar sem inscrição e abrir conteúdo público; item condicionado solicita inscrição |
| T37 | Cadastro obrigatório | Bloqueio no backend para ambiente e assets; inscrição válida libera destino |
| T38 | Apresentação desativada e item condicionado | Entrada direta; formulário no clique; sucesso abre item |
| T39 | Inscrição repetida, duplo clique e retorno no mesmo navegador | Não duplica lead, reutiliza autorização válida, não emite novo Lead |
| T40 | Sessão ausente/expirada/revogada ou de outro curso/escola | Não autoriza acesso condicionado nem expõe dados pessoais |
| T41 | Guia Planos de C desativada/ativada | Oculta/exibe somente na apresentação, quando houver planos ativos; aba do ambiente intacta |
| T42 | Alterar conteúdo publicado | Quantidades, títulos, módulos e certificações atualizados automaticamente |
| T43 | Conteúdo premium após inscrição | Continua premium e leva a Planos; não há arquivo pago |
| T44 | Recusa de autorização comercial/rastreamento | Acesso prometido funciona; nenhuma oferta enviada sem autorização aplicável; pixel respeita consentimento |
| T45 | Lead criado, formulário inválido, reenvio e prévia | Evento Lead apenas no novo cadastro válido em produção quando permitido |
| T46 | Depoimentos ausentes ou desativados | Seção oculta; sem depoimento/nota fictícios |
| T47 | Duplicação de curso e tentativa de acesso por admin de outra escola | Não copia leads/sessões; isolamento também em listas, consultas e assets |
| T48 | Mudar disponibilidade ou despublicar conteúdo | Cache e acesso revogados conforme estado; material condicionado não fica público |
| T49 | Smartphone e navegador interno WhatsApp | Formulário, teclado, CTA fixo, guias e leitor não se sobrepõem |
| T50 | Métricas por configuração e curso | Captura, abandono e checkout distintos; nenhum clique tratado como venda |

Testar regras de isolamento e integridade com testes automatizados. Validar interface em dispositivos reais, incluindo aparelhos de menor desempenho. Para eventos Meta, conferir disparo e ausência de `Purchase` indevido em homologação. Documentar configuração de ambiente, instalação, storage, backups e cadastro inicial. Nenhuma credencial real em código ou seeds.

## 11. Pendências de implantação e decisões técnicas

O planejamento visual e funcional foi aprovado; detalhes técnicos propostos abaixo precisam de validação. Não ampliar o MVP por pendências.

| Pendência | Quando |
|---|---|
| Domínio final, infraestrutura, versões Laravel/PHP, storage e limites de upload | Início do desenvolvimento |
| Avaliar reaproveitamento do sistema existente | Início; não houve auditoria do código |
| URLs reais dos checkouts, entrega externa e preços correspondentes | Antes de publicar ofertas |
| PDFs, grade curricular, vídeos gratuitos e modelos reais de certificados | Antes de publicar cada curso |
| Requisitos pedagógicos e carga horária real de cada certificação | Antes de ofertar certificado |
| Eventual plano somente certificado (preço, carga horária e condições) | Somente se for comercializado |
| Identidade do vendedor, termos, privacidade, suporte e consentimento aplicável | Antes de produção |
| IDs dos pixels, teste de eventos e compatibilidade das UTMs com checkout | Antes de rodar campanhas |
| Sessão e retenção de leads, política de privacidade, autorização comercial e atendimento a revogação/exclusão | Antes de habilitar captura |
| Defaults de novos cursos, exceção de compra antes de cadastro e comportamento exato das guias C | Homologação com responsável |
| Definição da estratégia de teste e atribuição externa de vendas | Antes de avaliar resultados comerciais |
| Foto, nota, texto e autorização dos depoimentos reais; capa/vídeo opcionais | Antes de publicar respectivos blocos |

A stack, nomes de tabelas/rotas, regras detalhadas de exclusão de módulo, prévia, duplicação, deduplicação, limites de upload e tratamento de sessões anônimas são recomendações de implementação consolidadas nesta versão. O DEV pode ajustar detalhes sem ampliar escopo ou alterar comportamento aprovado; divergências funcionais devem voltar ao responsável pelo produto.

## 12. Regra de controle de escopo

Uma funcionalidade só entra neste MVP se contribuir diretamente para **capturar leads, demonstrar o curso, apresentar ofertas, encaminhar ao checkout, medir interesse comercial ou operar escolas com segurança**.

Não implementar módulos de aluno, pedidos, pagamentos, emissão de certificados ou liberação de conteúdo pago. A autorização de material gratuito por inscrição é a única ampliação de acesso aprovada nesta versão. Não construir editor de páginas, CRM ou automação de WhatsApp. Comunicar com clareza que compra e certificação ocorrem externamente.

---

# Parte II — Painel administrativo

O painel existe para publicar funis comerciais e gerir leads de forma simples, não para administrar um EAD. Priorizar componentes prontos, produtividade e simplicidade.

**Recomendação ao DEV:** utilizar Filament Panel Builder (open source) para autenticação, CRUDs, tabelas, formulários, ações, notificações e widgets. Selecionar a versão estável compatível com o Laravel/PHP/Livewire do projeto. Não é obrigatório migrar um painel existente se ele já cumprir os requisitos com menos trabalho. Usar tema padrão, sem design customizado, plugins pagos ou segundo painel. Manter o frontend público independente da interface administrativa.

Referência técnica: [Filament — painel administrativo](https://filamentphp.com/build-a-laravel-admin-panel) e [documentação](https://filamentphp.com/docs).

Usar recursos nativos sempre que possível. Customizações específicas limitadas a importação de conteúdo por texto, upload múltiplo com revisão, ordenação/agrupamento, configuração comercial e pré-visualização da página pública. Implementar regras de negócio em serviços/actions Laravel reutilizáveis, não exclusivamente em componentes do painel.

## 2. Navegação e acesso

Um único painel em `/admin`, login somente para administradores. Idioma pt-BR, BRL, fuso definido na operação. Inscrição pública sem conta/senha, conforme Parte I.

| Menu | Operação |
|---|---|
| Dashboard | Indicadores básicos e atalhos para cursos |
| Escolas | Gerenciar escola, logo, cores, contato e pixel |
| Cursos / Produtos | CRUD, duplicar, visualizar e publicar |
| Leads | Listagem mínima sugerida, escopada por escola/curso e autorização comercial |
| Administradores | Criar contas, definir tipo e vínculos com escolas |

Configurações de perfil e senha podem permanecer no menu de conta padrão. Não criar menu global para módulos, apostilas, videoaulas, planos ou certificados. Um administrador vinculado a uma escola não precisa escolher a escola repetidamente; se tiver mais de uma, usar seletor de contexto. Superadmin cria e gerencia escolas e vínculos; admin de escola opera apenas as escolas autorizadas. Por simplicidade, no MVP a criação de outros administradores e a atribuição de papéis ficam com o superadmin (recomendação operacional, não decisão anterior explícita). Não construir permissões granulares ou painel separado por escola.

## 3. Dashboard: mínimo necessário

Usar widgets padrão. Filtro por período (padrão sugerido: últimos 7 dias), escola autorizada e curso (todos ou um). Não construir gráficos complexos; uma tabela de desempenho por curso basta. Mostrar link para Cursos e ação Novo curso conforme permissão.

| Indicador | Definição |
|---|---|
| Visitas | Eventos válidos de visualização pública; não chamar de pessoas únicas se não houver identificação anônima confiável |
| Novos leads | Registros criados por curso, sem inferir verificação do telefone |
| Taxa de captura | Conforme Parte I, quando sessão comparável disponível |
| Aberturas de conteúdo | Aberturas de leitor ou player, não conclusão |
| Cliques para checkout | Eventos de clique efetivo em botão de compra de plano |
| Taxa de saída para checkout | Preferir sessões com ao menos um clique / sessões com visita, no mesmo escopo e período, se houver sessão anônima permitida e confiável |

Se não houver identificação confiável de sessão, mostrar contagens e cliques por 100 visitas, não taxa de pessoas. Divisor zero: traço. Respeitar consentimento e bloqueios. Não registrar leads ou eventos de produção nas prévias. Deduplicar reenvios. Mostrar contagem por plano, curso e configuração efetiva. Sem menu de relatórios separado.

Tabela sugerida: Curso | Status | Visitas | Leads | Cliques para checkout | Indicador de saída | Ações (editar, abrir página). Paginação padrão. Sem faturamento, lucro, vendas confirmadas, CAC, ticket médio ou ROAS: não existe confirmação de pagamento nesta aplicação. `Purchase` continua fora do MVP.

## 4. Escolas e administradores

### 4.1 Escolas

Listagem: nome, slug, status e ações padrão. Formulário: nome, slug, logo, cor principal, cor dos botões comerciais, WhatsApp, ID opcional do Pixel Meta, dados legais/termos/privacidade aplicáveis, status. Validar slug único, cores e contraste, telefone, upload e pixel. Não aceitar scripts arbitrários. Sem editor de tema, domínio próprio, cobrança SaaS ou gerenciamento de assinaturas.

### 4.2 Administradores

Listagem: nome, e-mail, tipo (superadmin/admin de escola), escolas vinculadas, status. Formulário padrão de usuário com senha segura ou procedimento seguro de configuração, conforme stack. Desativação revoga acesso. Não permitir autoelevação de privilégio nem atribuição a escola não autorizada. Autorização no backend para recursos, relações, ações em lote, arquivos, widgets e duplicações. Não depender de menus ocultos. Impedir bloqueio acidental do último superadmin ativo (recomendação).

## 5. Cursos / Produtos

Curso e produto são a mesma entidade `courses`. Listagem padrão: nome, escola quando necessário, slug, status, data de atualização e ações Editar, Copiar link público (publicado), Prévia, Duplicar, Publicar/Despublicar e Arquivar. Busca por nome e filtros de status/escola. Não criar CRUD de produtos separado.

Criação inicial curta: escola (preenchida pelo contexto), nome e slug sugerido automaticamente; salvar rascunho. No editor, usar abas nativas, relation managers ou subpáginas simples dentro do recurso Curso. Evitar um formulário gigante com todos os registros carregados ao mesmo tempo. Salvar cada seção separadamente; mostrar erros e confirmação de gravação.

| Seção | Conteúdo |
|---|---|
| Informações gerais | Nome, slug, descrição curta, capa opcional, pixel opcional, entrega/suporte e status |
| Estratégia de conversão / Apresentação | Opções B/C, formulário, obrigatoriedade, guia Planos, vídeo, benefícios e depoimentos opcionais |
| Apostilas | Lista, módulos opcionais, upload múltiplo e importação de títulos |
| Videoaulas | Lista, módulos opcionais, importação de títulos e links gratuitos |
| Certificados | Modelos e requisitos de certificação |
| Planos | Ofertas, preços, benefícios, checkouts e destaques |

A capa horizontal é opcional; usar cabeçalho textual quando ausente. Não criar editor de banners. Reutilizar componentes e dados entre variantes. Não criar gerenciador A/B, nem duplicar cadastros. As opções de apresentação e captura são independentes entre si e das variantes já existentes do ambiente/planos.

### 5.0 Estratégia de conversão / Apresentação

Utilizar formulário nativo do Filament ou equivalente:

| Controle | Comportamento |
|---|---|
| Ativar apresentação do curso | Toggle; quando desligado, ocultar/desabilitar os demais controles específicos da apresentação, sem desativar captura de conteúdo individual |
| Estilo de apresentação | Radio/select B — Minimalista / C — Vitrine do curso |
| Formulário de inscrição | Radio: Aparente / Pelo botão (modal ou drawer acessível) |
| Cadastro obrigatório | Toggle; independente de estilo e formulário |
| Exibir guia Planos | Toggle visível em C; apenas na apresentação |
| Descrição comercial | Texto simples opcional, reutilizar descrição principal como fallback |
| Vídeo de apresentação | URL opcional validada |
| Benefícios profissionais | Lista simples opcional, ordenável |
| Depoimentos | Lista opcional de registros reais; sem depoimentos fictícios |

As quantidades, títulos, módulos, certificados e planos são calculados automaticamente; não oferecer campos manuais equivalentes. O administrador pode consultar prévia B/C, com formulário aparente ou por botão, sem gravar lead. Campos incompatíveis com o estilo ativo não têm efeito; ao mudar estilo, não descartar dados sem confirmação. Não construir admin customizado com base na imagem conceitual.

### 5.0.1 Leads (operação mínima proposta)

Listagem com nome, WhatsApp declarado, curso, data, origem/UTMs permitidas e estado de autorização comercial. Filtros por escola autorizada, curso, período e autorização. Busca por nome/telefone no escopo autorizado. Dados não são compartilhados entre escolas. Tratar exclusão/revogação e expiração conforme política; evitar exportação ou envio em massa por padrão. Nenhum disparo automático, pipeline CRM ou histórico de conversas. Se necessário exportar CSV, validar escopo, permissão, minimização e proteção contra fórmulas antes de habilitar (não aprovado como requisito).

### 5.1 Apostilas

Tabela: título, módulo (ou sem módulo), disponibilidade (gratuito público, gratuito mediante cadastro, premium), status, ordem, ações. Adição individual, importação de títulos premium e upload PDF em lote. Upload múltiplo deriva título do nome; escolha de módulo; público por padrão; revisão permite mudar para condicionado. Não exigir páginas, miniaturas ou descrição. Gratuito exige PDF válido; condicionado exige entrega privada autorizada; premium somente título. Revogar acesso público indevido ao alterar disponibilidade/despublicar.

### 5.2 Videoaulas

Tabela: título, módulo, disponibilidade em três níveis, status, ordem e ações. Novo item e Importar lista. Texto: um título por linha; `# Nome do módulo` inicia módulo; sem marcador, sem módulo; ignorar linhas vazias e limpar marcadores simples. Exemplo:

```text
Apresentação do curso
# Fundamentos
Perfil profissional
Comunicação empresarial
# Rotinas administrativas
Organização de documentos
Controle de estoque
```

Prévia com módulos, itens e duplicidades; confirmar antes de persistir. Importados começam premium; conteúdo gratuito público ou condicionado exige URL válida de provedor permitido. Não exigir duração, miniatura, professor ou link premium. Sem hospedagem de vídeo. Reutilizar parser nas apostilas premium. Sem Excel, scraping ou IA.

### 5.3 Módulos e ordenação

Módulos de PDF e vídeo são independentes, opcionais e gerenciados dentro de sua seção. Criar/renomear módulo por ação simples; reordenar módulos e itens, mover item entre módulos ou retirar do módulo. Preferir reordenação nativa do framework; setas como alternativa. Sem submódulos ou árvore complexa. Remover módulo mediante confirmação e preservar conteúdos na lista sem módulo. Escopo de ordem: itens sem módulo, módulos e itens dentro de cada módulo, conforme Parte I. As listas públicas podem expandir o primeiro módulo e recolher os demais; não criar opção administrativa para isso.

### 5.4 Certificados

Tabela: nome, carga horária, status e planos associados. Formulário: título, horas positivas, imagem pronta do modelo, descrição, requisitos de obtenção, ordem, status. Não criar preço, checkout ou editor de documento. Permitir associação muitos-para-muitos com planos do mesmo curso. Uma única operação de venda: plano. Exibir alerta se não houver plano ativo associado; não mostrar certificado órfão na página pública. Imagem deve ser um modelo ilustrativo, sem dados pessoais reais. Requisitos e carga horária devem refletir a formação efetivamente entregue externamente.

### 5.5 Planos

Tabela: ordem, nome, preço, status, recomendado, plano da barra e ações. Formulário: nome, descrição curta, preço em reais (persistir em centavos), lista repetível de benefícios, seleção múltipla de certificados do curso, texto do botão, link HTTPS de checkout, informação de entrega externa, status, texto opcional de destaque. Não cadastrar certificados como benefícios manuais duplicados: renderizar automaticamente os certificados associados. Permitir reordenação. Usar toggles/ações nativas para marcar recomendado e plano da barra, com exclusividade de cada marcação por curso e possibilidade de limpar. As duas marcações são independentes. Sem marcação de barra, usar primeiro plano ativo; se o escolhido for inativado/removido, retornar ao automático. Sem plano ativo, ocultar barra. Nenhum plano recomendado obrigatório.

Não criar tipos distintos de plano, cálculo de upgrade, pedidos ou pagamentos. Plano apenas de certificação é um plano comum. Alterar preço aqui não modifica checkout externo; exigir conferência operacional. Botões de conteúdo premium, certificado e barra levam à aba Planos, somente botões de compra de plano levam ao checkout. O preço não aparece nos cards de certificado (decisão posterior à v3.0); não confundir preço da barra genérica com preço da certificação.

## 6. Publicação, prévia e duplicação

- Rascunho por padrão. Prévia autenticada no layout público real, sem eventos, leads de produção ou checkouts reais. Não criar tela de preview personalizada.
- Publicação valida arquivos/URLs, vínculos, links dos planos e consistência; apresentação/captura valida configurações e informação de privacidade aplicável. Permitir seções vazias, abas automáticas no ambiente, única exceção: guia Planos da vitrine C. Premium exige destino comercial; sem qualquer conteúdo ou plano publicado, impedir publicação. Gratuito sem plano permitido com aviso.
- Duplicar na mesma escola em rascunho com novo slug, conteúdos, módulos, certificados, planos, associações remapeadas e opções da apresentação. Não clonar leads, sessões, consentimentos, métricas nem depoimentos que não correspondam à cópia. Revisar checkouts/pixel. Não compartilhar registros editáveis; proteger arquivos referenciados. Sem duplicação entre escolas.
- Despublicar ou arquivar retira acesso público à página e assets que não sejam publicados por outro curso. Invalidar cache correspondente. Confirmação para ações destrutivas. Registrar operações sensíveis de publicação, preço, checkout e permissões nos logs; não criar tela própria de auditoria neste momento.

## 7. Segurança, dados e rastreamento

Preservar tabelas e regras da Parte I, incluindo school_id e integridade. Não criar entidades de aluno, matrícula formal, pedido, pagamento ou certificado emitido. Leads e autorização de acesso gratuito são entidades comerciais distintas. Laravel policies, escopo escolar, validação de pertencimento em consultas, ações, relações, uploads, duplicação, widgets e leads. Não confiar em school_id do navegador. Validar uploads/URLs/strings, CSRF, rate limit, sessão e storage. Não aceitar scripts livres. Pixel/UTMs conforme Parte I; não inferir venda de clique. Minimizar dados e aplicar privacidade, autorização comercial e retenção validadas.

## 8. Entrega e critérios de aceite administrativos

| ID | Resultado esperado |
|---|---|
| A01 | Superadmin cria duas escolas com identidades distintas; admin restrito não acessa dados de outra por ID direto nem em filtros. |
| A02 | Admin cria curso rascunho com nome e slug sem preencher as demais seções. |
| A03 | Importação de grade de 50 aulas por texto cria módulos e itens corretamente, após prévia; sem necessidade de vídeo individual. |
| A04 | Upload múltiplo de PDFs permite revisão, módulo opcional e tratamento de falhas. |
| A05 | Aulas e apostilas sem módulo coexistem com módulos independentes; reordenação persiste. |
| A06 | Item gratuito público ou condicionado inválido não é publicado; premium não exige asset. |
| A07 | Certificado associado a múltiplos planos aparece automaticamente nas ofertas; órfão não aparece. |
| A08 | Ordem, recomendado e plano da barra funcionam independentemente; fallback da barra funciona. |
| A09 | Prévia não dispara pixel/eventos de produção; rascunho não é público; publicação incompleta recebe erro claro. |
| A10 | Duplicação gera rascunho independente e não duplica métricas; exige revisão de checkout/pixel. |
| A11 | Dashboard usa dados reais de eventos autorizados, respeita escola/curso/período e não apresenta vendas fictícias. |
| A12 | Operador publica a oferta piloto completa sem editar código ou acessar banco diretamente. |
| A13 | Admin configura apresentação ativa/inativa, B/C, formulário aparente/por botão, cadastro obrigatório e guia Planos apenas em C. |
| A14 | Dados curriculares e certificados aparecem automaticamente na prévia e apresentação, sem campos duplicados. |
| A15 | Admin consulta apenas leads de escolas autorizadas; prévia e duplicação não criam/copiam leads. |

Reutilizar T01–T50 da Parte I para regras públicas e integridade. Sem layout gráfico exclusivo do admin. Critério: operador cadastra curso, configura funil e publica usando formulários e tabelas padrão.

## 9. Controle de escopo e pontos pendentes

Não implementar dashboards customizáveis, gráficos avançados, gestão financeira, alunos/matrículas formais, CRM, automação de WhatsApp, permissões granulares, temas administrativos por escola, criação automática de cursos, emissão de certificados, integração de gateway, onboarding SaaS, assinaturas, construtor de páginas ou painel próprio de testes A/B.

Decisões técnicas propostas: Filament (ou equivalente existente), período inicial 7 dias, gestão de administradores restrita ao superadmin, campos comerciais opcionais e listagem mínima de leads. Validar compatibilidade com código atual; não houve auditoria. Estratégia A/B, detalhes de acesso/sessão, autorização e atribuição de vendas externas dependem das pendências da Parte I.

**Regra final:** o painel administrativo deve economizar tempo. Usar o mínimo de telas e código personalizado, sem eliminar regras de segurança e consistência necessárias à operação multi-escola.

---

# Parte III — Design system das páginas públicas

Padrão visual consolidado, refinamento em dispositivos reais durante implementação.

## 1. Objetivo e escopo

O EduFlow é uma plataforma multi-escola de funis de conversão educacional: captura leads, entrega conteúdo gratuito, apresenta prévias premium e certificações e encaminha a checkouts externos. Não há conta de aluno com senha, matrícula formal, controle financeiro, emissão de certificados ou hospedagem de aulas pagas.

O design combina credibilidade educacional, facilidade em celulares e apelo comercial. Quando a apresentação está ativa, a rota inicial mostra B ou C; quando desativada, abre a primeira aba disponível de estudos. Usar identidade configurada pela escola, não marca EduFlow como escola.

As imagens são referências de composição e não fontes de dados. Substituir textos, números, preços, fotos, modelos, benefícios e depoimentos ilustrativos por registros reais. Não implementar elementos contraditórios: duração não cadastrada, QR fictício, menu sem função, alegações de validade universal, downloads sem autorização ou certificado grátis não incluído.

## 2. Identidade visual multi-escola

A estrutura e a tipografia são compartilhadas. Cada escola fornece apenas logo, cor principal e cor comercial, conforme as decisões aprovadas. Nome e WhatsApp de suporte também são configurações da escola, não novos parâmetros de design.

| Token | Valor de referência | Uso |
|---|---|---|
| `--color-primary` | `#06498F` | Identidade, ícones ativos, cabeçalhos coloridos, barra comercial |
| `--color-cta` | `#087E30` | Botões comerciais e destaque de plano recomendado |
| `--color-background` | `#F5F7FA` | Fundo geral |
| `--color-surface` | `#FFFFFF` | Cards e superfícies de navegação |
| `--color-text` | `#0F172A` | Títulos e textos principais |
| `--color-muted` | `#64748B` | Textos secundários |
| `--color-border` | `#E2E8F0` | Contornos e divisores |

As duas primeiras cores são exemplos/defaults sugeridos e serão substituídas pela configuração da escola. As demais são globais. Tons suaves derivados da cor principal podem ser usados em caixas de ícones e seleção. Estados de gratuidade e erro devem ter significado semântico consistente e não depender exclusivamente de cor.

**Recomendação técnica complementar:** calcular automaticamente uma cor de texto legível sobre fundos de marca e CTA (branco ou escuro, conforme contraste), em vez de assumir que branco funciona sobre qualquer cor. Validar valores hexadecimais no backend; não aceitar CSS livre. Usar contraste mínimo de 4,5:1 para texto comum, 3:1 para texto grande e componentes gráficos relevantes, como referência de acessibilidade WCAG AA.

Logo: preservar a proporção, utilizar `object-fit: contain` e manter respiro. Evitar esticamento, cortes ou marcas embutidas nos componentes. Se não houver logo, exibir o nome da escola em texto. Mascotes não são componentes obrigatórios. Não criar editor de temas, seleção de fontes, posições de menus ou estilos arbitrários de botões.

## 3. Tipografia

Fonte: **Inter**, com fallback para fontes de sistema. Aplicar uma escala comum a todas as escolas e variantes.

| Elemento | Tamanho de referência | Peso |
|---|---:|---:|
| Título do curso | 26px | 800 |
| Título de seção | 20px | 700 |
| Título de card | 16px | 600 |
| Descrição | 14px | 400 |
| Preço comercial | 32px | 800 |
| Botão comercial | 16px | 700 |

Recomendações de implementação: usar unidades relativas (`rem`) quando conveniente; permitir quebra natural de títulos e ampliação de texto; evitar truncar nomes de conteúdos, benefícios e condições comerciais essenciais. Rótulos secundários podem usar 12–14px, desde que legíveis. Carregar apenas os pesos necessários e evitar atrasar a exibição do texto pela fonte.

## 4. Espaçamento, dimensões e iconografia

| Elemento | Referência |
|---|---:|
| Margem lateral no celular | 16px |
| Espaçamento entre cards | 8–12px |
| Espaçamento entre seções | 24px |
| Padding interno dos cards | 16px |
| Raio de cards | 12px |
| Raio de botões | 8px |
| Altura mínima de botão | 48px |
| Ícone padrão | 24px |
| Cabeçalho | 64px |
| Menu inferior | 64px |
| Barra comercial | 72px |
| Capa do curso | 16:9 |

Alturas são referências, não limites; permitir textos longos, zoom e áreas seguras. Capa na variante comercial do ambiente e na apresentação B/C se cadastrada; fallback textual.

Usar Lucide Icons com traços consistentes. Mapeamento sugerido:

| Função | Ícone Lucide |
|---|---|
| Apostilas / PDF | `book-open` / `file-text` |
| Videoaulas gratuitas | `circle-play` |
| Conteúdo premium | `lock` |
| Módulo | `folder` / `folder-open` |
| Certificados | `award` |
| Planos | `layers` |
| Suporte | `headset` |
| Voltar / avançar | `arrow-left` / `chevron-right` |
| Expandir módulo | `chevron-down` / `chevron-up` |
| Download / tela cheia | `download` / `maximize` |
| Benefício incluído | `check-circle` |

Não utilizar miniaturas individuais nas listas de apostilas ou videoaulas. O próprio player incorporado pode apresentar a prévia fornecida pelo serviço de vídeo. Imagens de capa e modelos de certificados são exceções intencionais.

## 5. Layout compartilhado do ambiente de estudos

```text
┌────────────────────────────────────┐
│ [Logo da escola]           Suporte │
├────────────────────────────────────┤
│ Identificação do curso             │
│ Título ou capa conforme variante   │
├────────────────────────────────────┤
│                                    │
│ Conteúdo da aba selecionada         │
│                                    │
├────────────────────────────────────┤
│ Plano selecionado  R$ X  Ver planos│  ← fixo quando aplicável
├────────────────────────────────────┤
│ Apostilas  Aulas  Certificados     │
│                         Planos     │  ← navegação inferior fixa
└────────────────────────────────────┘
```

### 5.1 Cabeçalho e identificação

Logo e suporte via WhatsApp; sem notificações, perfil de aluno, login ou hambúrguer sem finalidade. Título ou capa conforme variante; evitar repetição. No ambiente de estudos, priorizar entrega de material e barra comercial inferior. A apresentação B/C é tela independente de entrada, com CTA de inscrição, não uma oferta extra no topo do ambiente.

### 5.2 Navegação automática

Ordem no ambiente: Apostilas → Aulas → Certificados → Planos. Exibir automaticamente conforme registros publicados e elegíveis; Planos depende de ofertas ativas. Entrada abre primeira aba disponível após regras de cadastro aplicáveis. Sem configuração manual das abas de estudos. A única opção manual é guia Planos da vitrine C, independente do ambiente. Estado ativo perceptível além da cor; não publicar página vazia.

### 5.3 Barra comercial fixa

Exibe o nome/chamada e o preço real do plano selecionado, com CTA **Ver planos**. A seleção é independente do plano recomendado: usar o plano indicado pelo administrador, ou o primeiro plano ativo na ordem definida. Se o indicado for desativado, usar o primeiro ativo; sem plano ativo, ocultar. Não usar “a partir de” se o valor não corresponder ao menor preço disponível. Não apresentar desconto, prazo ou urgência não comprovados.

A barra direciona sempre à aba Planos, nunca diretamente ao checkout. Somente os botões de compra dos planos abrem checkouts externos. Na aba Planos, ocultar a barra comercial. Não variar a barra conforme compras anteriores: não há identificação de compradores nesta plataforma.

### 5.4 Exceções dos leitores

No leitor PDF e no player de vídeo, ocultar o menu inferior, manter botão Voltar e barra comercial fixa. No modo tela cheia do PDF, ocultar temporariamente os elementos comerciais e de navegação para privilegiar a leitura; restaurá-los ao sair. O player deve respeitar o modo tela cheia do provedor. Não inserir pop-ups automáticos durante a leitura ou reprodução.

## 6. Componentes reutilizáveis

| Componente | Comportamento |
|---|---|
| Cabeçalho da escola | Logo, nome quando necessário, suporte; versão compacta para leitores |
| Identificação do curso | Título simples ou capa comercial |
| Linha de conteúdo | Ícone padrão, título, indicação de gratuito/premium, ação de abertura |
| Módulo expansível | Título, contagem automática, seta de expansão; módulos opcionais |
| Card de certificado | Modelo cadastrado, nome, carga horária, descrição, condições e CTA |
| Formulário de inscrição | Nome/WhatsApp, privacidade, autorização comercial separada quando aplicável; reutilizado em apresentação e conteúdo condicionado |
| Resumo do curso | Quantidades automáticas, distinção público/condicionado/premium |
| Guias da apresentação C | Sobre, Conteúdo, Certificados e Planos opcional; sem duplicar menu de estudos |
| Card de plano | Nome, preço, benefícios, certificados vinculados, recomendação e checkout |
| Barra comercial | Plano selecionado e botão Ver planos |
| Navegação inferior | Abas disponíveis e estado ativo |
| Botão principal | CTA sólido, altura mínima de 48px |
| Botão secundário | Contorno na cor principal, para ações de suporte como download |
| Estado vazio/erro | Mensagem clara e ação de retorno/tentativa quando aplicável |

Gratuito público: ícone documento/reprodução e indicação “Gratuito”; condicionado: “Gratuito mediante cadastro”, ícone de inscrição/cadeado, abre formulário quando necessário; premium: “Disponível nos planos”, cadeado, leva a Planos. Não confundir os dois bloqueios. Não enviar URLs/arquivos condicionados sem autorização, nem conteúdo premium ao navegador. Materiais pagos são entregues externamente.

Módulos: opcionais e independentes entre apostilas e videoaulas. Quando existentes, mostrar o primeiro expandido e os seguintes recolhidos como padrão visual recomendado para ambas as listas (explicitamente aprovado para videoaulas). Permitir expansão por toque e listar diretamente itens sem módulo. Não exigir miniaturas, duração ou outros metadados de conteúdos premium.

## 7. Telas públicas

| Tela | Composição e regras |
|---|---|
| 00B — Apresentação minimalista | Cabeçalho, capa/título/descrição, benefícios, formulário aparente ou por botão, resumo automático. Continuação compacta conforme Parte I; sem menu inferior de estudo. |
| 00C — Vitrine de curso | Cabeçalho, capa/vídeo opcional, título, resumo, guias Sobre/Conteúdo/Certificados/Planos opcional, CTA de inscrição. Segunda dobra com módulos, apostilas, certificados e depoimentos opcionais. |
| Inscrição reutilizável | Formulário aparente ou modal/drawer acionado por botão; reaproveitar em conteúdo condicionado. Estado de validação, erro, envio e sucesso; retomar destino. |
| 01 — Inicial / Apostilas | Cabeçalho, identificação, lista pública/condicionada/premium, módulos opcionais, barra comercial e menu inferior. Duas variantes visuais existentes. |
| 02 — Leitor PDF | Cabeçalho compacto, voltar, nome, download, tela cheia, PDF.js, zoom, navegação e página atual; barra comercial sem menu inferior. Retomada local, respeitando autorização. |
| 03 — Lista de videoaulas | Contagens por disponibilidade, módulos, primeiro expandido; ícones padrão; premium vai a Planos, condicionado solicita inscrição; barra e menu inferior. |
| 04 — Player gratuito autorizado | Vídeo incorporado, título/descrição, próximas aulas, indicação atual; regra de bloqueio por disponibilidade; barra comercial sem menu inferior. |
| 05 — Certificados | Modelo real, ampliação, nome, carga horária, descrição/requisitos, sem preço no card; CTA para Planos com ofertas correspondentes destacadas. Barra e menu inferior. |
| 06 — Planos | Cards ordenados, preço, benefícios, certificados, destaque opcional, checkout externo. Menu inferior, sem barra redundante; duas variantes de cards existentes. |

### 7.0 Apresentação e formulário

Referências aprovadas 09 e 10 do índice visual. Visual da primeira dobra de B privilegia inscrição; C privilegia vitrine e descoberta. Ambos reutilizam tokens, cabeçalho, botões, listas e cards. Sem identidade fixa, sem excesso de selos. Resumo com três contagens e indicação compacta de disponibilidade. Guias C devem permitir leitura contínua e acesso às seções; comportamento de âncoras proposto na Parte I. Mostrar apenas seções elegíveis. Em telas estreitas, adaptar guias sem rolagem horizontal da página.

Formulário com rótulos claros, teclado adequado a telefone, validação acessível, botão com estado de envio, mensagem de erro sem perder dados e foco correto. Se em modal/drawer, suportar teclado, voltar/fechar e retornar foco; não abrir automaticamente. Cadastro opcional oferece ação secundária para continuar. CTA fixo, se utilizado, não deve cobrir teclado/formulário, conteúdo ou área segura. Em formulário aparente, proposta de CTA no rodapé rolar até formulário; em botão, abrir formulário. Após cadastro, permitir continuar estudos sem repetir a captura.

A segunda dobra C usa listas de módulos expansíveis (sem duração inventada), apostilas com lista reduzida e expansão, certificados em cards simples (carrossel opcional com indicação e controles acessíveis), depoimentos apenas reais. Downloads respeitam regras de acesso. O design do admin mostrado é somente referência de configuração; usar controles nativos.

### 7.1 Leitura de apostilas

PDF.js é a tecnologia recomendada, com carregamento sob demanda, zoom, navegação, download e modo tela cheia. A última página é armazenada localmente com chave que distingue escola, curso, documento e versão do PDF (recomendação técnica). A persistência depende do navegador/dispositivo e da disponibilidade de armazenamento; não prometer sincronização entre aparelhos. Se não for possível ler o PDF, disponibilizar download/abertura alternativa. A página visitada não é prova de conclusão. Não usar barras de progresso pedagógico complexas ou métricas de aprendizagem como requisito do MVP.

### 7.2 Certificados e planos

Certificados não possuem preço nem checkout próprios. Um plano pode ter zero, um ou vários certificados; um certificado pode estar em vários planos. Usar imagem cadastrada pelo administrador e identificá-la como modelo ilustrativo quando necessário. Não inventar QR Code, selo de reconhecimento oficial ou aceitação universal. Informar os requisitos reais de emissão e a instituição responsável. O certificado deve corresponder à formação efetivamente oferecida. A plataforma não emite certificados.

Ao clicar no CTA de certificado, mostrar todos os planos e sinalizar os que incluem o certificado escolhido, sem sobrescrever o selo editorial de recomendado. Uma indicação textual discreta como “Inclui o certificado selecionado” é uma implementação sugerida. Não pré-selecionar compra.

Nos planos, informar condições reais, inclusões/exclusões e certificação. Compra e acesso pago ocorrem externamente, sem promessa de desbloqueio premium no EduFlow. Exibir BRL conforme oferta. A guia Planos de C reutiliza os mesmos dados, sem nova oferta ou checkout.

## 8. Variantes visuais e testes A/B

A decisão comercial deve ser validada por teste, não pela suposição de que maior intensidade visual sempre converte mais. As variantes usam os mesmos dados, componentes e regras funcionais.

### 8.1 Tela inicial: Variante A minimalista × Variante B comercial

| Aspecto | A — Minimalista | B — Comercial |
|---|---|---|
| Identificação | Título textual | Capa fotográfica 16:9 |
| Cores | Uso moderado | Maior presença das cores configuradas |
| Sombras | Discretas | Mais perceptíveis |
| Preços e CTA | Evidentes, sem competir com o conteúdo | Maior destaque comercial |
| Selos de gratuidade | Discretos | Mais visíveis, sem exagero |
| Navegação e dados | Iguais | Iguais |

A variante B pode utilizar a capa e destacar visualmente a gratuidade e a oportunidade de compra. Não inserir argumentos adicionais exclusivos de uma variante durante o teste: benefícios e textos essenciais devem ser equivalentes. Cores de marca continuam sendo as mesmas duas configurações da escola, não uma paleta fixa inspirada em outra empresa. A referência comercial à Shopee indica intensidade e hierarquia, não reprodução da identidade dessa marca.

### 8.2 Tela Planos: Variante A completa × Variante B compacta

- A: benefícios e certificados associados visíveis sem interação; CTA por card.
- B: nome, preço, recomendação e CTA sempre visíveis; detalhes expansíveis em “Ver benefícios”. Exibir condições essenciais da oferta sem depender exclusivamente da expansão.
- Mesmos planos, ordem, preços, certificados, condições e links nas duas versões.

As variantes de tela inicial do ambiente e Planos são hipóteses separadas da configuração B/C e do modo de formulário. Testar uma variável por vez. Não criar duas aplicações nem gerenciador de experimentos.

### 8.3 Distribuição e medição (recomendação técnica)

Quando houver experimento controlado, distribuir visitantes em grupos comparáveis, manter variante no navegador, registrar configuração efetiva, origem, curso e eventos sem PII. Manter público, conteúdo, preço e oferta equivalentes. Medir apresentação, abertura de formulário, leads, acesso a materiais, interesse e cliques para checkout. Receita por visitante e vendas só com confirmação externa atribuível. Alternância manual não comprova causalidade.

Preservar UTMs quando compatíveis e consentimento aplicável. Eventos conforme Parte I: PageView, ViewContent, Lead no novo cadastro válido (proposto), InitiateCheckout no encaminhamento real; Purchase somente confirmação externa. Não disparar Lead ao abrir formulário ou checkout ao abrir guia Planos. Sem dados pessoais nos payloads.

Seleção de variantes e atribuição de compra dependem de validação; não criar painel avançado nesta fase.

## 9. Responsividade, acessibilidade e desempenho

- Mobile first: priorizar celulares, inclusive navegador interno do WhatsApp em Android e iOS.
- Sem rolagem horizontal na interface; zoom do PDF pode permitir deslocamento interno do documento.
- Garantir áreas seguras no rodapé (`env(safe-area-inset-bottom)`) e reservar espaço correspondente às barras fixas, inclusive quando o conteúdo cresce por quebra de linha.
- Em telas maiores, manter layout centralizado, largura confortável para leitura e comparação de planos. Não criar uma segunda experiência funcional.
- Usar HTML semântico: links para destinos, botões para ações, títulos hierárquicos, `aria-expanded` em módulos e benefícios expansíveis, rótulos acessíveis em ícones.
- Garantir foco visível e navegação por teclado. Imagens informativas devem ter texto alternativo; imagens puramente decorativas não precisam ser anunciadas.
- Imagens otimizadas (WebP/AVIF quando apropriado, fallback), tamanhos responsivos e lazy loading abaixo da dobra; evitar carregamento tardio da capa principal quando presente.
- Carregar PDF.js e player sob demanda, evitar animações/scripts pesados. Consentimento de marketing/rastreamento não condiciona acesso prometido. Respeitar privacidade e segurança da sessão.
- Prever carregamento, erro de PDF/vídeo, imagem ausente, seção vazia e link indisponível; manter o acesso ao restante da página.

## 10. Organização técnica sugerida

A implementação deve aproveitar a stack Laravel proposta para o MVP: Blade, Tailwind CSS, Alpine.js e PDF.js. O painel administrativo pode utilizar Filament conforme avaliação de compatibilidade; este padrão não se aplica ao painel.

Exemplo de tokens CSS (nomes e organização adaptáveis pelo DEV):

```css
:root {
    --color-primary: #06498F;
    --color-cta: #087E30;
    --color-background: #F5F7FA;
    --color-surface: #FFFFFF;
    --color-text: #0F172A;
    --color-muted: #64748B;
    --color-border: #E2E8F0;
    --font-family: 'Inter', system-ui, sans-serif;
    --radius-card: 12px;
    --radius-button: 8px;
    --spacing-page: 16px;
    --spacing-card: 16px;
    --spacing-section: 24px;
    --height-header: 64px;
    --height-nav: 64px;
    --height-commercial: 72px;
    --height-button-min: 48px;
}
```

Somente cores de identidade são substituídas pelas configurações da escola; cores de texto sobre fundos e tons derivados podem ser calculados automaticamente. Integrar tokens às classes Tailwind sem gerar classes dinâmicas não reconhecidas no build. Não armazenar HTML/CSS arbitrário no cadastro da escola.

Sugestão de estrutura (não obrigatória):

```text
resources/views/
  layouts/public.blade.php
  components/public/
    school-header.blade.php
    course-identity.blade.php
    bottom-navigation.blade.php
    commercial-bar.blade.php
    content-row.blade.php
    module-accordion.blade.php
    certificate-card.blade.php
    plan-card.blade.php
  public/courses/
    presentation.blade.php
    registration.blade.php
    materials.blade.php
    pdf-reader.blade.php
    lessons.blade.php
    video-player.blade.php
    certificates.blade.php
    plans.blade.php
```

Variantes podem ser propriedades dos componentes, atributos de tema ou classes controladas. Compartilhar dados e eventos. Não duplicar templates inteiros quando apenas apresentação visual muda. O DEV pode ajustar arquitetura de arquivos e nomes sem alterar comportamento aprovado.

## 11. Checklist de homologação visual e funcional

| ID | Critério de aceite |
|---|---|
| DS01 | Duas escolas de teste exibem suas respectivas logos e cores sem alterações de código. |
| DS02 | Todas as telas usam a escala tipográfica, espaçamentos, raios e iconografia compartilhados. |
| DS03 | Apresentação desativada abre primeira aba disponível; ativa mostra B/C conforme configuração. |
| DS04 | Abas aparecem somente quando houver conteúdo publicado e elegível. |
| DS05 | Listas suportam itens com e sem módulos; módulos de PDFs e vídeos são independentes. |
| DS06 | Público abre material autorizado; condicionado solicita inscrição; premium vai a Planos sem exposição de arquivos restritos. |
| DS07 | Listas não exigem miniaturas nem duração; títulos extensos continuam legíveis. |
| DS08 | Barra comercial usa o plano escolhido ou primeiro ativo, respeita desativação e leva a Planos. |
| DS09 | Leitor PDF permite zoom, navegação, download, retomada no mesmo navegador e tela cheia; falhas têm alternativa. |
| DS10 | Player mostra as próximas aulas, identifica a atual e não exibe menu inferior. |
| DS11 | Leitor PDF e player mantêm a barra comercial fora do modo tela cheia e não exibem menu inferior. |
| DS12 | Certificados mostram modelos reais cadastrados, sem preço no card; botão destaca os planos associados sem esconder outros. |
| DS13 | Planos mantêm a ordem, preços, condições, certificados e recomendação; botões apontam ao checkout correto. |
| DS14 | Aba Planos não exibe barra comercial redundante. |
| DS15 | Variantes A/B utilizam dados e regras iguais, com atribuição consistente do grupo de teste quando ativado. |
| DS16 | Interface não apresenta rolagem horizontal indevida, sobreposição de rodapé nem botões ilegíveis em celulares reais. |
| DS17 | Cores configuradas preservam contraste, foco e legibilidade; status não depende somente de cor. |
| DS18 | Ausência ou falha de mídia apresenta fallback adequado; não há controles sem função. |
| DS19 | Eventos comerciais distinguem visualização, clique para checkout e compra confirmada; ausência de integração não produz vendas fictícias. |
| DS20 | A comunicação informa que compra, conteúdo pago e emissão de certificado ocorrem externamente. |
| DS21 | B/C e os dois modos de formulário funcionam com os mesmos tokens e componentes; sem menu inferior de estudo na apresentação. |
| DS22 | Guia Planos da vitrine é opcional sem alterar a aba Planos de estudos. |
| DS23 | Segunda dobra C exibe listas expansíveis, títulos reais, certificações elegíveis e depoimentos somente quando cadastrados. |
| DS24 | Formulário acessível, teclado e CTA fixo não se sobrepõem; fluxo opcional permite continuar sem cadastro. |

## 12. Decisões e limites

**Aprovado:** logo e duas cores por escola; Inter; layout mobile-first; ícones padrão; módulos opcionais; navegação automática do ambiente; barra comercial para Planos; seis telas existentes e variantes; apresentação opcional B/C, modos de formulário independentes, cadastro obrigatório configurável, captura para conteúdo gratuito condicionado, dados autogerados, guia Planos de C opcional e depoimentos opcionais.

**Detalhamentos sugeridos:** contraste automático, alturas flexíveis, fallback de logo/capa, persistência local do PDF, âncoras das guias C, CTA que rola ao formulário aparente, acessibilidade, componentes e atribuição. Validar no código e em aparelhos reais. As dimensões são referências, não reprodução literal dos mockups.

**Pendências:** dados comerciais reais, imagens/logos/certificados/depoimentos autorizados, checkouts, entrega externa, atribuição de compras, sessão/privacidade, comportamento exato das guias, defaults e compatibilidade da infraestrutura. Não constitui auditoria de código ou prova de conversão.

**Fora do escopo:** construtor visual, temas ilimitados, tipografia customizada, animações complexas, conta/dashboard de aluno, checkout interno, emissão de certificado, ensino pago, CRM e automação WhatsApp.

Princípio final: capturar quando houver valor claro, demonstrar o conteúdo prometido e apresentar oferta transparente. Preservar confiança e simplicidade operacional.

---

# Parte IV — Referências visuais e histórico de alterações

Consultar [Referências do ambiente de estudos](../referencias/). O pacote contém as oito referências do ambiente de estudos fornecidas no projeto e duas imagens aprovadas para a nova apresentação. Propostas rejeitadas e a comparação inicial que incluía A não fazem parte da referência final.

## Alterações da v4.0

- Reposicionamento como funil de conversão educacional: captura, demonstração e conversão.
- Apresentação opcional B/C com dois modos de formulário, obrigatoriedade configurável e guia Planos opcional em C.
- Dados curriculares, quantidades e certificados reutilizados automaticamente; benefícios e depoimentos opcionais.
- Terceiro nível de conteúdo, gratuito mediante cadastro; inscrição reutilizável sem senha; autorização por curso.
- Propostas de armazenamento/gestão de leads, evento Lead, métricas de captura, controles de privacidade, sessão e segurança.
- Preservação de ambiente, leitores, módulos, ofertas, certificados, checkout externo, isolamento multi-escola, importações e variantes visuais anteriores.
- Consolidação de requisitos anteriores em documento único, com novos testes e pendências explicitadas.
