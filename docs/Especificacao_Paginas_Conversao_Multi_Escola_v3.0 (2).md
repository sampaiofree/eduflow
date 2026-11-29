# Plataforma de Conversão Educacional Multi-Escola

## Especificação funcional e técnica — v3.0 | MVP

**Projeto piloto:** CR Cursos  
**Data:** 28/11/2026  
**Destinatário:** desenvolvedor responsável pela implementação  
**Status:** escopo funcional consolidado após aprovação do responsável pelo produto. Recomendações técnicas e pendências estão identificadas separadamente.

> **Documento principal para implementação.** Esta versão substitui integralmente as especificações v1.0 (EAD Multi-Escola) e v2.0 (Páginas de Conversão). Em caso de divergência, seguir a v3.0. Não incorporar funcionalidades descartadas das versões anteriores.

---

## 1. Objetivo do produto

Construir uma aplicação web multi-escola para criar páginas públicas de cursos com aparência de ambiente educacional, cuja finalidade principal é gerar vendas por meio de entrega gratuita de materiais e apresentação de ofertas comerciais.

A página não é uma área de membros, não é uma plataforma EAD e não processa pagamentos. É uma vitrine educacional interativa, otimizada para visitantes que chegam de anúncios ou do WhatsApp. O produto pago é entregue exclusivamente pela plataforma externa já utilizada pela escola.

### 1.1 Princípios

- Entregar valor imediatamente, sem login ou cadastro de visitantes.
- Oferecer uma experiência mobile-first, bonita, objetiva e com pouco ruído visual.
- Priorizar a conversão para checkouts externos, sem interromper a leitura nem criar uma falsa impressão de acesso pago nesta página.
- Reduzir o trabalho administrativo para publicar novos cursos, especialmente com importação em lote.
- Usar um único layout-base e um único sistema comercial para todas as escolas.
- Manter configurações de marca, conteúdo, planos e rastreamento independentes por escola.

### 1.2 Escopo

| Dentro do MVP | Fora do MVP |
|---|---|
| Login de administradores | Login, cadastro e identificação de alunos |
| Cadastro de escolas e marca própria | Matrículas, área de membros e recuperação de acesso |
| Cadastro de cursos/produtos | Hospedagem e liberação de aulas ou PDFs pagos |
| Apostilas gratuitas e prévias premium | Progresso de aprendizagem em servidor |
| Videoaulas gratuitas incorporadas | Provas, atividades, gamificação |
| Módulos opcionais e importação em lote | Emissão e validação de certificados |
| Modelos de certificado vinculados a planos | Checkout interno, pedidos, pagamentos, webhooks |
| Planos comerciais e links externos | Upgrades individuais, créditos e cálculo de diferenças |
| Barra comercial fixa e navegação automática | Marketplace, afiliados, automação de WhatsApp |
| Pixel Meta, UTMs e métricas de cliques | Assinaturas SaaS, cobrança de escolas, domínios personalizados |

A retomada local de página de PDF permanece no MVP; não representa acompanhamento pedagógico. O sistema não deve criar dívida nem obrigação de compra pela utilização do material gratuito.

## 2. Jornada do visitante

```mermaid
flowchart TD
    A[Anúncio / WhatsApp / link público] --> B[Página pública do curso]
    B --> C[Apostilas e aulas gratuitas]
    B --> D[Modelos de certificados]
    C --> E[Barra comercial ou conteúdo premium]
    D --> F[Aba Planos com certificados correspondentes destacados]
    E --> G[Aba Planos]
    F --> H[Botão de compra do plano escolhido]
    G --> H
    H --> I[Checkout externo]
    I --> J[Entrega e certificação na plataforma externa]
```

- Todos os visitantes visualizam a mesma versão publicada do curso; não há estados individuais de comprador.
- A compra pode ocorrer a qualquer momento, sem exigir consumo prévio de conteúdo.
- O visitante não precisa voltar ao site para desbloquear o que comprou. A entrega e o suporte pós-compra são responsabilidade da operação externa.
- Conteúdo bloqueado é somente uma prévia comercial: comunicar que o conteúdo integral será disponibilizado na plataforma de ensino indicada no plano.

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
- Autenticação é exclusivamente administrativa; visitantes nunca precisam se autenticar.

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
| Administradores / Configurações | Contas administrativas e vínculos autorizados |

**Curso e produto são a mesma entidade.** Não criar catálogo separado de produtos, ofertas, certificados avulsos ou módulos no menu principal.

### 4.2 Editor de curso

```text
Cursos / Produtos
  └── Editar curso
       ├── Informações gerais
       ├── Apostilas
       ├── Videoaulas
       ├── Certificados
       └── Planos
```

- Informações gerais: nome, slug, descrição curta, escola, status e pixel específico opcional. Informações essenciais de entrega e suporte quando não estiverem nos planos ou na configuração da escola.
- Apostilas e Videoaulas: cada seção gerencia seus próprios conteúdos e módulos, inclusive cadastro em lote e ordenação.
- Certificados: modelos, cargas horárias, requisitos e vínculos a planos.
- Planos: preços, benefícios, links, recomendação, ordenação e escolha do plano da barra comercial.

Não criar seção independente de módulos nem aba de configuração de navegação pública. A navegação deriva dos conteúdos cadastrados.

### 4.3 Fluxo de publicação

Criar curso em rascunho → adicionar conteúdo → cadastrar certificados, se houver → cadastrar planos e vincular certificados → conferir prévia → publicar.

Recomendação operacional: disponibilizar prévia autenticada no próprio layout público, sem disparar métricas de produção nem encaminhar para compras por engano. Publicação valida consistência de arquivos, vídeos, planos, certificados, preços e links. Não exigir todas as quatro seções preenchidas. Permitir curso apenas com planos, ou conteúdo gratuito sem planos; neste último caso não haverá CTA comercial. Se houver conteúdo premium publicado, exigir ao menos um plano ativo com destino de compra válido. Sinalizar páginas sem ofertas no painel, pois não atendem ao objetivo de vendas.

A duplicação deve copiar a estrutura do curso para um novo rascunho na mesma escola, incluindo conteúdos, módulos, certificados, planos, associações e ordem. Gerar novo slug, remapear IDs e exigir revisão dos links de checkout e do pixel antes de publicar. Reutilização segura dos arquivos gratuitos ou cópia física é escolha técnica; não apagar um arquivo ainda usado por outro curso. Duplicação entre escolas fica fora do MVP, salvo aprovação futura.

## 5. Conteúdo: apostilas e videoaulas

### 5.1 Regras compartilhadas

Cada conteúdo tem título, ordem, tipo (`pdf` ou `video`), disponibilidade (`free` ou `premium`), status de publicação e módulo opcional.

| Disponibilidade | Comportamento público | Dados necessários |
|---|---|---|
| Gratuito | Abre leitor PDF ou player de vídeo | Título e arquivo PDF/link autorizado |
| Premium | Mostra cadeado; clique leva à aba Planos | Apenas título; descrição opcional |

Não exigir duração, professor, miniatura, anexo ou URL de aula premium. Usar ícones padrão: documento, reprodução, cadeado e pasta. Não cadastrar arquivos pagos nesta aplicação. Conteúdo gratuito pode ter indicação visual discreta de disponibilidade; não utilizar muitos selos ou cards grandes.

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
- O administrador pode tornar uma aula gratuita posteriormente e fornecer link de vídeo válido antes de publicá-la.
- Reconhecer `#` como marcador, remover espaços e marcadores simples de lista (`-`, `•`), sem alterar o título substantivo.
- Não criar módulos vazios silenciosamente. Sinalizar linhas inválidas ou cabeçalhos sem conteúdo.
- Alertar duplicidades dentro do lote e em relação aos registros existentes, no contexto do curso/tipo/módulo; permitir título repetido intencional mediante confirmação. Não sobrescrever dados automaticamente.
- Recomendação: reaproveitar módulo existente de mesmo nome na mesma seção após explicitar isso na prévia; manter os demais registros inalterados. Confirmar importação em transação, evitando registros parciais ou duplicação por duplo clique.
- Não implementar IA, importação Excel, integração com plataformas de aula ou scraping para importar grades.

### 5.4 Cadastro em lote de apostilas

Dois caminhos:

1. **Upload múltiplo:** selecionar/arrastar vários PDFs; derivar título do nome do arquivo sem extensão; permitir escolher módulo existente, criar módulo ou deixar sem módulo. Por padrão, disponibilizar como gratuito. Prévia permite revisar títulos, arquivos, destino e ordem antes de confirmar.
2. **Importar lista:** mesmo formato por texto e `#` usado nas videoaulas, para criar prévias premium sem enviar PDFs.

Não exigir upload de PDF para uma prévia premium. Se um item importado for posteriormente marcado gratuito, exigir arquivo válido antes de publicá-lo. Ao mudar um PDF gratuito para premium, retirar o arquivo do acesso público; cópias já baixadas não podem ser revogadas.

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

Profissional recomendado; Básico primeiro na ordem e, por padrão, usado na barra. As apostilas gratuitas são acessíveis antes da compra, independentemente do plano. As 240h representam dois certificados separados, não um documento adicional de 240h. Não incluir os antigos bônus, carta de estágio ou oferta de 210h automaticamente.

Certificado vendido isoladamente é uma possibilidade suportada pela arquitetura, não uma quarta oferta já aprovada. Valor, nome, carga horária, requisitos e link desse eventual plano ainda não foram definidos. Não publicar exemplos de preços como ofertas reais.

## 7. Interface pública: mobile-first

### 7.1 Layout-base

- Cabeçalho compacto com logo, nome do curso e ícone de suporte (se WhatsApp configurado).
- Conteúdo gratuito imediatamente visível. Sem tela inicial intermediária, dashboard, banners grandes ou oferta duplicada no topo (opção B aprovada).
- Navegação inferior fixa e barra comercial fixa acima dela; respeitar área segura e espaço de rolagem. Desktop adapta largura e disposição sem duplicar controles.
- Fundo claro, texto escuro, ícones padronizados, hierarquia visual simples e cores da escola. Não usar miniaturas individuais de apostilas/aulas.
- Uma ação comercial principal por tela. Sem pop-up automático, contagem regressiva fictícia ou mensagens que pressionem o visitante por ter recebido material gratuito.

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

Ordem fixa das abas: Apostilas → Aulas → Certificados → Planos. A primeira disponível abre por padrão. Não criar configuração de visibilidade ou ordenação das abas; a ordenação configurável aprovada é a dos planos e dos conteúdos. Links internos podem apontar para uma aba existente; se a aba deixou de existir, retornar para a primeira disponível. Se nenhuma existir, não publicar página vazia.

### 7.3 Leitor de apostilas

Ao tocar em uma apostila gratuita, abrir uma tela interna com PDF.js, sem renderizar todos os documentos na listagem. Incluir voltar à lista, página atual/total, anterior/próxima, zoom, tela cheia e download. Priorizar área útil de leitura; em tela cheia esconder temporariamente menu e barra comercial, restaurando ao sair.

Salvar a última página em `localStorage` no mesmo navegador, usando chave composta por escola, curso, ID do PDF e versão do arquivo, por exemplo `reading:v1:school:course:content:version`. Persistir durante a leitura com debounce e restaurar após carregar o PDF, validando intervalo. Se o navegador bloquear armazenamento, o arquivo mudar ou o cache for apagado, iniciar normalmente na primeira página. Não sincronizar entre aparelhos; não criar contas de visitantes nem gravar progresso individual no servidor.

O PDF.js é a recomendação técnica para consistência em navegadores móveis; não depender de iframe apontando diretamente ao PDF. Renderizar páginas sob demanda, liberar canvas fora da área visível, otimizar arquivos e suportar HTTP Range quando possível. Fornecer alternativa de download/abertura em caso de falha. PDFs gratuitos são públicos e baixáveis; não implementar DRM.

### 7.4 Videoaulas e conteúdos premium

Vídeos gratuitos reproduzidos por player incorporado de provedor permitido, como YouTube/Vimeo, com URL validada e integração compatível com o navegador. Não aceitar HTML de iframe arbitrário. Vídeos premium e PDFs premium mostram apenas o título, eventual descrição e cadeado. Ao tocar, direcionar para a aba Planos (opção A aprovada), sem janela comercial e sem checkout direto.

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
- `InitiateCheckout`: ação efetiva no CTA do plano que encaminha ao checkout externo, uma vez por tentativa. Não disparar ao clicar em aba Planos, certificado, conteúdo bloqueado ou barra comercial.
- `Purchase`: **não implementar neste MVP**. Só a plataforma de pagamento ou futura integração com confirmação real pode registrá-lo. Não atribuir o valor do plano como receita confirmada.
- Implementar consentimento/privacidade conforme requisitos aplicáveis; não carregar rastreadores não essenciais quando não autorizados. Material e compra continuam utilizáveis sem pixel, cookies de marketing ou rastreamento bloqueado. Não usar dados pessoais, contatos, conteúdo de formulários ou identificadores secretos no pixel. Testar com ferramentas oficiais da Meta antes de publicar.

### 8.2 UTMs e encaminhamento externo

Preservar `utm_source`, `utm_medium`, `utm_campaign`, `utm_content` e `utm_term` quando presentes e compatíveis com o provedor do checkout. Recomenda-se manter atribuição da entrada durante a navegação na mesma página/sessão, conforme consentimento aplicável. Não encaminhar parâmetros arbitrários, telefone, CPF, e-mail ou URL completa de origem. Não substituir parâmetros essenciais preexistentes no link cadastrado; preservar codificação, query e fragmento. Definir precedência de UTMs de campanha versus UTMs fixas do checkout e testar com o provedor real antes de produção.

O clique comercial deve ser registrado sem atrasar nem impedir a compra. Sugestão: rota controlada pelo backend resolve o plano ativo e destino cadastrado; evento de pixel é disparado no clique real quando permitido, sem depender de callback de terceiros para redirecionar. Não contar prefetch, robôs conhecidos ou simples visita à rota de planos como início de checkout. Usar deduplicação básica por ação e sessão quando disponível.

### 8.3 Dashboard do administrador

Filtros: escola autorizada, curso, período, origem/UTM quando disponível.

| Indicador | Interpretação |
|---|---|
| Visualizações de página | Acessos contabilizados |
| Sessões/visitantes estimados | Sessões anônimas observáveis; não são alunos únicos identificados |
| Apostilas abertas | Aberturas do leitor, não conclusão |
| Aulas gratuitas abertas | Aberturas do player, não tempo assistido |
| Cliques em conteúdo premium | Interesse por conteúdo pago |
| Cliques em certificados | Interesse em certificação |
| Visualizações da aba Planos | Interesse nas ofertas |
| Cliques para checkout por plano | Saídas comerciais, não compras |
| Taxa de clique para checkout | Sessões observadas com pelo menos um clique / sessões observadas no mesmo escopo e período |

Sem integração de pagamento, não apresentar receita, ticket médio, CAC por comprador ou taxa de vendas como dados próprios. Se o denominador for zero ou desconhecido, mostrar `—`. Indicar que bloqueios de rastreamento e consentimento podem reduzir cobertura.

Eventos internos sugeridos: `page_view`, `pdf_open`, `video_open`, `premium_click`, `certificate_click`, `plans_view`, `checkout_click`. Não criar perfil pessoal de visitante. Usar retenção limitada e metadados permitidos; evitar IP integral quando desnecessário. O painel não deve misturar eventos de prévia administrativa com tráfego de produção.

## 9. Arquitetura técnica proposta (flexível para o DEV)

Monólito modular Laravel, Blade, Tailwind CSS, Alpine.js, MySQL e PDF.js. Utilizar versões suportadas e compatíveis com infraestrutura existente. Não exigir SPA, microsserviços, aplicação nativa ou Redis neste MVP. O desenvolvedor poderá aproveitar stack existente se preservar requisitos e simplicidade. A aplicação precisa de armazenamento de PDFs e imagens; vídeo gratuito por incorporação externa.

### 9.1 Modelo relacional sugerido

| Tabela | Campos essenciais (além de timestamps quando aplicáveis) |
|---|---|
| `users` | `id`, `name`, `email`, `password`, `is_superadmin`, `status` |
| `schools` | `id`, `name`, `slug`, `logo_path`, `primary_color`, `cta_color`, `whatsapp`, `meta_pixel_id`, `legal_info`, `terms_url`, `privacy_url`, `status` |
| `school_user` | `school_id`, `user_id` |
| `courses` | `id`, `school_id`, `title`, `slug`, `description`, `status`, `meta_pixel_id` opcional, `bar_plan_id` opcional |
| `modules` | `id`, `school_id`, `course_id`, `type` (`pdf`/`video`), `title`, `sort_order` |
| `contents` | `id`, `school_id`, `course_id`, `module_id` opcional, `type`, `title`, `description` opcional, `is_free`, `status`, `sort_order`, `pdf_path` opcional, `file_version`, `video_url` opcional |
| `certificates` | `id`, `school_id`, `course_id`, `title`, `hours`, `model_image_path`, `description`, `requirements`, `sort_order`, `status` |
| `plans` | `id`, `school_id`, `course_id`, `name`, `subtitle`, `price_cents`, `benefits` JSON, `checkout_url`, `button_text`, `delivery_info`, `sort_order`, `is_recommended`, `highlight_text`, `status` |
| `certificate_plan` | `school_id`, `course_id`, `certificate_id`, `plan_id` |
| `analytics_events` | `id`, `school_id`, `course_id`, `content_id`/`certificate_id`/`plan_id` opcionais, `event_type`, `anonymous_session_id` opcional, UTMs permitidas, `created_at` |

Dez tabelas propostas, sem contar tabelas padrão de infraestrutura do Laravel. `certificates` armazena somente modelos de certificações anunciadas, não certificados emitidos. `bar_plan_id = null` representa seleção automática. A seleção recomendada pode ser implementada por referência única em `courses` em vez de booleano em `plans`, caso simplifique a integridade; não duplicar as duas fontes de verdade.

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
```

### 9.2 Integridade e segurança

- Slug de escola único, slug de curso único por escola, vínculos `school_user` e `certificate_plan` únicos. Índices por escola, curso, tipo, status, ordem e data conforme consultas.
- Todas as relações devem pertencer à mesma escola e curso. Um módulo PDF não pode conter aula de vídeo. Validar associação plano–certificado e plano da barra no servidor.
- Garantir no máximo um recomendado por curso com restrição/modelagem ou transação e bloqueio apropriados. Ordenação determinística, inclusive em caso de empate.
- Usar dinheiro em centavos inteiros, nunca float em regras comerciais. Validar preços e URLs no backend.
- Tenant middleware, policies, queries e route model binding delimitados pelo contexto de escola autorizado. Não usar IDs enviados pelo frontend como prova de autorização. Testar ataques por acesso direto a IDs de outra escola, inclusive uploads, duplicação e relatórios.
- Páginas e assets em rascunho devem permanecer privados. Servir PDF e imagem apenas quando públicos/autorizados; evitar vazamento por diretório público, cache ou URL permanente de asset despublicado. Não armazenar arquivos premium para bloquear apenas na interface.
- Validar MIME real, tamanho e extensão de uploads; nomes seguros e aleatórios. Restringir fontes de vídeo e links de checkout a URLs HTTPS válidas e destinos confiáveis; não aceitar `javascript:`, iframes livres ou redirecionamento fornecido pelo visitante.
- Escapar/sanitizar textos; CSRF, rate limiting, HTTPS, senhas seguras, backups e teste de restauração. Registrar alterações administrativas relevantes, especialmente links, publicação e permissões, sem armazenar segredos.
- Administradores não inserem scripts de terceiros fora dos campos de configuração previstos. Não permitir compartilhamento automático de dados privados entre escolas.

### 9.3 Rotas indicativas

```text
GET  /{school}/{course}                       # primeira aba disponível
GET  /{school}/{course}/apostilas
GET  /{school}/{course}/apostilas/{content}   # leitor gratuito
GET  /{school}/{course}/aulas
GET  /{school}/{course}/aulas/{content}       # player gratuito
GET  /{school}/{course}/certificados
GET  /{school}/{course}/planos                # seleção opcional de certificado validada
GET  /{school}/{course}/planos/{plan}/ir       # resolve checkout cadastrado
POST /{school}/{course}/events                # eventos permitidos
/admin/...                                    # CRUD autenticado
```

Rotas/nomes são sugestões. Se navegação for interna via Alpine, manter URLs compartilháveis ou parâmetros de aba validados quando viável. Todos os endpoints públicos consultam somente registros publicados do curso/escola resolvidos. A rota de checkout nunca aceita uma URL de destino enviada pelo visitante; resolve exclusivamente um plano válido. Para registrar clique, preferir evento acionado por interação real, não simples GET especulativo.

## 10. Ordem de implementação e homologação

| Fase | Entrega mínima |
|---|---|
| 1. Fundação | Login administrativo, escolas, identidade, isolamento e CRUD de cursos |
| 2. Conteúdo | Módulos opcionais, cadastros individuais e em lote, página pública, leitor PDF e vídeo gratuito |
| 3. Comercial | Certificados, planos, ordenação, destaques, abas automáticas, barra e checkout externo |
| 4. Operação | Prévia/publicação, duplicação, pixel, UTMs, métricas, testes e documentação de instalação |

Entregar incrementalmente, sem acrescentar funcionalidades não aprovadas. As fases não são estimativas de prazo. O DEV deve revisar a modelagem antes de construir e demonstrar cada entrega.

### 10.1 Critérios de aceite

| ID | Cenário | Resultado esperado |
|---|---|---|
| T01 | Duas escolas com marcas diferentes | Cada curso usa somente marca e configuração da escola correta |
| T02 | Admin A consulta/edita ID, arquivo ou relatório de B | Acesso negado sem vazamento |
| T03 | Visitante acessa curso publicado | Sem login/cadastro e sem dashboard; primeira aba disponível |
| T04 | Curso sem vídeos/certificados | Abas correspondentes não aparecem |
| T05 | Curso só com aulas ou planos | Abre primeira aba existente; sem abas vazias |
| T06 | Curso sem planos | Barra escondida; não mostra destinos comerciais inválidos |
| T07 | PDF gratuito abre no celular | Leitura, zoom, páginas, tela cheia e download funcionam |
| T08 | Reabrir PDF no mesmo navegador | Retoma página salva por documento e versão |
| T09 | Storage indisponível ou PDF substituído | Leitura continua; página inicial ou posição válida da versão atual |
| T10 | Conteúdo premium por clique ou URL direta | Clique vai a Planos; nenhum arquivo/vídeo pago acessível |
| T11 | Curso com PDFs sem módulo e vídeos em módulos | Organização independente funciona sem exigir correspondência |
| T12 | Importar texto simples sem `#` | Aulas premium criadas diretamente no curso na ordem da lista |
| T13 | Importar lista com `#`, linhas vazias e duplicatas | Prévia correta, alerta de duplicatas, confirmação antes de gravar |
| T14 | Upload múltiplo de PDFs | Títulos derivados dos arquivos, destino escolhido, falhas sinalizadas |
| T15 | Marcar aula gratuita sem URL válida ou PDF sem arquivo | Publicação do item impedida até completar os dados |
| T16 | Reordenar módulos, conteúdos e planos | Ordem persiste e aparece na página pública |
| T17 | Certificado em dois planos, outro sem certificado | Associação correta e benefícios exibidos automaticamente |
| T18 | Clicar em Quero meu certificado | Aba Planos mostra todas as ofertas e destaca as correspondentes |
| T19 | Desativar último plano associado a certificado | Certificado e CTA deixam de ser exibidos |
| T20 | Criar plano apenas de certificação | Mesmo cadastro, card e fluxo de checkout dos demais planos |
| T21 | Alterar ordem e plano recomendado | Ordem muda; apenas um recomendado, independente da posição |
| T22 | Barra em modo automático | Exibe primeiro plano ativo, mesmo que não seja o mais barato |
| T23 | Selecionar outro plano na barra, depois desativá-lo | Exibe preço correto e volta ao primeiro ativo quando necessário |
| T24 | Clicar na barra ou conteúdo bloqueado | Vai à aba Planos; não dispara checkout nem `InitiateCheckout` |
| T25 | Clicar no CTA de plano válido | Vai ao checkout correto e registra clique, nunca venda confirmada |
| T26 | Checkout inválido ou plano inativo | Sem redirecionamento indevido; orientação clara de suporte |
| T27 | Pixel escolar e override de curso | Carrega somente pixel efetivo, respeitando consentimento |
| T28 | Navegação e compra com rastreamento bloqueado | Conteúdo e checkout continuam funcionando |
| T29 | UTMs no acesso e checkout com query própria | Preserva parâmetros permitidos sem danificar URL |
| T30 | Curso em rascunho e prévia administrativa | Sem acesso público ou métricas de produção |
| T31 | Duplicar curso | Novo rascunho, associações remapeadas e original intacto |
| T32 | Uso no Android, iPhone e navegador interno do WhatsApp | Leitor, vídeo, abas, barra e links funcionam sem sobreposição |
| T33 | Regras comerciais divergentes do checkout | Revisão administrativa obrigatória; não prometer entrega incorreta |

Testar regras de isolamento e integridade com testes automatizados. Validar interface em dispositivos reais, incluindo aparelhos de menor desempenho. Para eventos Meta, conferir disparo e ausência de `Purchase` indevido em homologação. Documentar configuração de ambiente, instalação, storage, backups e cadastro inicial. Nenhuma credencial real em código ou seeds.

## 11. Pendências de implantação e decisões técnicas

O planejamento funcional está encerrado. As pendências abaixo não justificam ampliar o MVP, mas precisam ser resolvidas nos momentos indicados.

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

A stack, nomes de tabelas/rotas, regras detalhadas de exclusão de módulo, prévia, duplicação, deduplicação, limites de upload e tratamento de sessões anônimas são recomendações de implementação consolidadas nesta versão. O DEV pode ajustar detalhes sem ampliar escopo ou alterar comportamento aprovado; divergências funcionais devem voltar ao responsável pelo produto.

## 12. Regra de controle de escopo

Uma funcionalidade só entra neste MVP se contribuir diretamente para **entregar conteúdo gratuito, apresentar ofertas, encaminhar ao checkout, medir interesse comercial ou operar escolas com segurança**.

Não implementar módulos de aluno, pedidos, pagamentos, emissão de certificados ou liberação de conteúdo, mesmo que apareçam em protótipos ou especificações anteriores. Não tornar o produto um construtor de páginas. A interface pública deve transmitir profissionalismo e explicar que a aquisição ocorre externamente, sem simular acesso adquirido, confirmação de compra ou certificação inexistente.

### Referências internas

- `Especificacao_Paginas_Conversao_Multi_Escola_v2.0.md` — base revisada e substituída por esta versão.
- `Especificacao_EAD_Multi_Escola_v1.0.md` — versão histórica, fora do escopo atual.
- `Manual_Identidade_Visual_CR_Cursos.docx` — referência de identidade para a escola piloto.
- `Apostila_Metodo_Entrega_Antecipada_WhatsApp_v1.1.md` — princípios de entrega de valor, clareza comercial e medição de conversão.
- Decisões aprovadas na conversa de planejamento: plataforma pública, módulos opcionais independentes, importação em lote, planos únicos com certificados vinculados, navegação automática, barra configurável e rastreamento Meta.

**Fim da especificação v3.0.**
