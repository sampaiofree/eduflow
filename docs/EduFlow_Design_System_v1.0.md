# EduFlow — Design System das páginas públicas

**Versão:** 1.0  
**Data:** 28/11/2026  
**Status:** padrão visual aprovado; refinamento em dispositivos reais durante a implementação  
**Público:** desenvolvedor responsável pela interface pública  
**Documentos complementares:** `Especificacao_Paginas_Conversao_Multi_Escola_v3.0.md` e `EduFlow_Anexo_Painel_Administrativo_v3.1.md`.

## 1. Objetivo e escopo

O EduFlow é uma plataforma multi-escola de páginas públicas de conversão educacional. Sua interface entrega conteúdo gratuito, apresenta conteúdos premium, demonstra certificações disponíveis e encaminha visitantes a checkouts externos. Não é uma área de membros: não há login de aluno, matrícula, liberação de conteúdo pago, controle financeiro, emissão de certificados ou hospedagem de videoaulas pagas nesta versão.

O design deve combinar credibilidade educacional, facilidade de uso em celulares e apelo comercial. A página inicial apresenta conteúdo imediatamente, sem dashboard intermediária. O visual não deve depender da marca CR Cursos ou exibir a marca EduFlow como se fosse a escola.

Este documento especifica a interface pública, não o painel administrativo. As imagens conceituais aprovadas servem como referências de composição, não como especificações pixel a pixel nem como fonte de dados comerciais. Textos, preços, quantidades, imagens e benefícios ilustrativos devem ser substituídos pelos registros reais do curso. Elementos dos mockups que contradizem as regras funcionais (miniaturas individuais de aulas, durações não cadastradas, QR fictício, menus sem função, alegações de validade universal) não devem ser implementados.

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

Alturas de cabeçalho e rodapé são referências, não limites rígidos: permitir expansão para textos longos, zoom e áreas seguras do aparelho. A capa é utilizada na variante comercial; a minimalista não exige imagem.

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

## 5. Layout compartilhado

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

Logo da escola e suporte via WhatsApp. Não inserir notificações, perfil de aluno, login ou menu hambúrguer sem finalidade. Mostrar o título do curso ou capa conforme variante; evitar repetir o mesmo título dentro de banners e cards sem necessidade. Não incluir oferta extra no topo da página inicial: a opção aprovada prioriza a entrega do material e a barra comercial inferior.

### 5.2 Navegação automática

Ordem padrão: Apostilas → Aulas → Certificados → Planos. Mostrar somente se houver conteúdo publicado naquela seção; certificados precisam estar vinculados a pelo menos um plano ativo; Planos depende de ofertas ativas. Abrir automaticamente a primeira aba disponível, salvo quando o visitante acessar um destino específico por link/navegação. Não oferecer configuração manual de exibição de abas. O item ativo deve ser distinguível por texto/peso ou indicador além da cor. Se nenhuma seção estiver disponível, apresentar estado vazio adequado; recomenda-se impedir publicação de uma página comercial sem plano ativo.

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
| Card de plano | Nome, preço, benefícios, certificados vinculados, recomendação e checkout |
| Barra comercial | Plano selecionado e botão Ver planos |
| Navegação inferior | Abas disponíveis e estado ativo |
| Botão principal | CTA sólido, altura mínima de 48px |
| Botão secundário | Contorno na cor principal, para ações de suporte como download |
| Estado vazio/erro | Mensagem clara e ação de retorno/tentativa quando aplicável |

Conteúdo gratuito: usar ícone de documento ou reprodução e indicação textual “Gratuito” ou “Aula gratuita”. Conteúdo premium: cadeado e texto “Disponível nos planos”; o card permanece clicável e direciona a Planos. Não enviar ao navegador arquivos ou URLs de conteúdo premium. Estes registros são apenas demonstração comercial; os materiais pagos serão entregues externamente.

Módulos: opcionais e independentes entre apostilas e videoaulas. Quando existentes, mostrar o primeiro expandido e os seguintes recolhidos como padrão visual recomendado para ambas as listas (explicitamente aprovado para videoaulas). Permitir expansão por toque e listar diretamente itens sem módulo. Não exigir miniaturas, duração ou outros metadados de conteúdos premium.

## 7. Especificação das seis telas públicas

| Tela | Composição e regras |
|---|---|
| 01 — Inicial / Apostilas | Cabeçalho, identificação do curso, lista de PDFs gratuitos/premium com módulos opcionais, barra comercial e menu inferior. Sem dashboard, sem oferta redundante no topo. Duas variantes visuais para teste. |
| 02 — Leitor PDF | Cabeçalho compacto com voltar, nome do material, download e tela cheia; PDF.js com zoom, navegação e página atual; barra comercial sem menu inferior. Retomar última página por `localStorage`, sem autenticação. |
| 03 — Lista de videoaulas | Contagem automática de aulas e gratuitas, módulos opcionais, primeiro expandido e demais recolhidos; ícones padrão; clique premium vai a Planos; barra comercial e menu inferior. |
| 04 — Player gratuito | Vídeo incorporado de provedor permitido, título e descrição se houver, lista de próximas aulas abaixo com a aula atual identificada; bloqueadas vão a Planos; barra comercial, sem menu inferior. |
| 05 — Certificados | Imagem real do modelo enviado pela escola, ampliação, nome, carga horária, descrição e requisitos; **sem preço no card**; CTA Quero meu certificado leva a Planos e destaca ofertas associadas sem ocultar as demais; barra comercial e menu inferior. |
| 06 — Planos | Cards na ordem definida pelo administrador, preço, benefícios, certificados vinculados, destaque opcional de recomendado e CTA para checkout externo. Menu inferior, sem barra comercial redundante. Duas variantes de cards para teste. |

### 7.1 Leitura de apostilas

PDF.js é a tecnologia recomendada, com carregamento sob demanda, zoom, navegação, download e modo tela cheia. A última página é armazenada localmente com chave que distingue escola, curso, documento e versão do PDF (recomendação técnica). A persistência depende do navegador/dispositivo e da disponibilidade de armazenamento; não prometer sincronização entre aparelhos. Se não for possível ler o PDF, disponibilizar download/abertura alternativa. A página visitada não é prova de conclusão. Não usar barras de progresso pedagógico complexas ou métricas de aprendizagem como requisito do MVP.

### 7.2 Certificados e planos

Certificados não possuem preço nem checkout próprios. Um plano pode ter zero, um ou vários certificados; um certificado pode estar em vários planos. Usar imagem cadastrada pelo administrador e identificá-la como modelo ilustrativo quando necessário. Não inventar QR Code, selo de reconhecimento oficial ou aceitação universal. Informar os requisitos reais de emissão e a instituição responsável. O certificado deve corresponder à formação efetivamente oferecida. A plataforma não emite certificados.

Ao clicar no CTA de certificado, mostrar todos os planos e sinalizar os que incluem o certificado escolhido, sem sobrescrever o selo editorial de recomendado. Uma indicação textual discreta como “Inclui o certificado selecionado” é uma implementação sugerida. Não pré-selecionar compra.

Nos cards de planos, informar condições de preço reais (ex.: pagamento único, se aplicável), o que está e não está incluído quando relevante e os benefícios de certificação. Indicar claramente que a compra e o acesso pago ocorrem na plataforma externa. Não prometer liberação de aulas no EduFlow. Exibir preço em BRL conforme a oferta, sem valores fictícios.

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

A tela inicial e a tela de planos são hipóteses de teste diferentes. Recomenda-se testar uma variável de cada vez para distinguir seus efeitos. Não criar duas aplicações nem um gerenciador avançado de experimentos no MVP.

### 8.3 Distribuição e medição (recomendação técnica)

Distribuir visitantes aleatoriamente em grupos comparáveis (ex.: 50/50), mantendo a variante no mesmo navegador durante o teste. Registrar variante, curso, origem e cliques relevantes, sem dados pessoais desnecessários. Manter público, preço, conteúdo e oferta equivalentes. Medir abertura de materiais, visitas à aba Planos, interesse por certificados e taxa de saída para checkout. Usar receita por visitante e conversão de compra quando houver confirmação externa atribuível; sem dados de vendas confirmadas, relatar somente sinais de intenção de compra, não vencedores em receita.

Preservar a variante/UTMs na saída para checkout apenas quando o provedor suportar parâmetros e respeitando privacidade. O Pixel Meta deve seguir as regras da especificação funcional: `PageView`, `ViewContent`, `InitiateCheckout` no encaminhamento comercial conforme definição do projeto, e `Purchase` somente quando houver confirmação real de compra pela plataforma externa ou integração válida. Não disparar evento de checkout ao mero abrir a aba Planos.

A seleção de variante por escola e mecanismo de atribuição de compra ainda dependem da implementação e da validação dos checkouts; não são justificativa para adicionar um painel completo de experimentação nesta fase.

## 9. Responsividade, acessibilidade e desempenho

- Mobile first: priorizar celulares, inclusive navegador interno do WhatsApp em Android e iOS.
- Sem rolagem horizontal na interface; zoom do PDF pode permitir deslocamento interno do documento.
- Garantir áreas seguras no rodapé (`env(safe-area-inset-bottom)`) e reservar espaço correspondente às barras fixas, inclusive quando o conteúdo cresce por quebra de linha.
- Em telas maiores, manter layout centralizado, largura confortável para leitura e comparação de planos. Não criar uma segunda experiência funcional.
- Usar HTML semântico: links para destinos, botões para ações, títulos hierárquicos, `aria-expanded` em módulos e benefícios expansíveis, rótulos acessíveis em ícones.
- Garantir foco visível e navegação por teclado. Imagens informativas devem ter texto alternativo; imagens puramente decorativas não precisam ser anunciadas.
- Imagens otimizadas (WebP/AVIF quando apropriado, fallback), tamanhos responsivos e lazy loading abaixo da dobra; evitar carregamento tardio da capa principal quando presente.
- Carregar PDF.js e player apenas quando necessários. Evitar animações pesadas e scripts de terceiros desnecessários. Preservar consentimento e políticas de privacidade aplicáveis.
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
| DS03 | Página inicial abre a primeira aba disponível, sem dashboard, oferta no topo ou login. |
| DS04 | Abas aparecem somente quando houver conteúdo publicado e elegível. |
| DS05 | Listas suportam itens com e sem módulos; módulos de PDFs e vídeos são independentes. |
| DS06 | Conteúdos gratuitos abrem o material; premium encaminham a Planos sem expor arquivos restritos. |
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

## 12. Decisões e limites

**Aprovado:** identidade configurável por logo e duas cores; Inter e escala visual acima; layout mobile first; ícones padrão; conteúdo gratuito em primeiro plano; módulos opcionais; navegação automática; barra comercial configurável direcionando à aba Planos; seis telas públicas; leitores sem menu inferior; certificados sem preço próprio; duas propostas visuais para a tela inicial e duas para a tela Planos.

**Detalhamentos técnicos sugeridos neste documento:** contraste automático, fallback de logo, alturas flexíveis, chave versionada de leitura local, expansão inicial equivalente para módulos de apostilas, acessibilidade, estrutura de componentes e estratégia de atribuição de variantes. Devem ser ajustados durante a implementação, preservando os requisitos funcionais. Os valores de dimensão e tipografia são referências aprovadas a validar em celulares reais, e não uma exigência de reprodução literal dos mockups.

**Pendências de implementação:** arquivos reais de logo, capas e certificados de cada escola; conteúdos e condições comerciais reais; links de checkout; atribuição de compras externas; compatibilidade com a infraestrutura escolhida. Este documento não constitui auditoria de código nem comprovação de desempenho ou conversão.

**Fora do escopo:** construtor visual, temas ilimitados, personalização de tipografia, animações complexas, dashboard de aluno, login de aluno, checkout interno, emissão de certificado e plataforma de ensino paga.

Princípio final: a página pública deve facilitar o acesso ao conteúdo prometido e tornar a oferta comercial clara. O padrão visual só é útil se acelerar a implementação, preservar a confiança e permitir medir o resultado comercial.
