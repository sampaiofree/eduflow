# Design system das páginas públicas

**Revisão:** 30/11/2026. **Base:** templates, CSS e JavaScript atuais; não constitui homologação visual em dispositivos. [Índice](../README.md) · [Produto](especificacao.md).

## 1. Identidade e composição

A interface pública compartilha estrutura, Inter, Lucide e componentes entre escolas. O painel usa Filament e tema próprio do painel, independente da aparência pública. A marca exibida é a escola, com suporte por WhatsApp quando configurado.

As cores de marca são `primary_color` e `cta_color`, com padrões `#06498F` e `#087E30`. [BrandColor](../../app/Services/BrandColor.php) calcula texto legível e tons de tinta derivados. As superfícies usam branco e tons slate. Não há editor de CSS, JavaScript, fontes ou estrutura arbitrária por escola.

| Variável real | Uso |
|---|---|
| `--school-primary` / `--color-brand` | Identidade, fundos e barra. |
| `--school-cta` / `--color-cta` | Botão principal e recomendado. |
| `--school-primary-ink` / `--color-brand-ink` | Texto e ícones sobre superfície clara. |
| `--school-cta-ink` / `--color-cta-ink` | Tom de CTA derivado para superfícies claras. |
| `--brand-foreground` / `--cta-foreground` | Texto sobre os fundos de marca e CTA. |
| `--footer-height` | Espaço reservado à altura medida do rodapé fixo. |

Os tokens sugeridos nas especificações antigas foram substituídos por estes nomes usados no [CSS](../../resources/css/app.css) e no [template principal](../../resources/views/public/course.blade.php). Não introduzir uma segunda paleta para reproduzir os mockups.

### Tipografia e dimensões atuais

| Elemento | Implementação de referência |
|---|---|
| Fonte | Inter local, pesos 400, 600, 700 e 800; fallback de sistema. |
| Título do curso | 26 px no celular e 36 px a partir de `md`, peso 800. |
| Título de seção | 20 px, peso 700. |
| Texto de linha/descrição | Geralmente 14 px; rótulos secundários de 12 px. |
| Página | Centralizada, máximo `max-w-6xl`, margem interna 16 px no celular e 32 px em `md`. |
| Botão principal | Em geral mínimo de 48 px e raio de 8 px; variante compacta tem ajustes próprios. |
| Botões de ícone | 44 px, ícones geralmente de 20 px. |
| Grupos de conteúdo | Contorno slate, raio de 12 px; cards comerciais usam também 16 px. |
| Capa | Quadro 16:9, altura máxima de 224 px no celular e 320 px em `md`; imagem inteira com `object-contain`. |

Esses valores descrevem classes atuais, não uma promessa de dimensão rígida em todas as telas. Texto, zoom e áreas seguras exigem espaço flexível. Logo recomendada: 600 × 200 px, preferencialmente PNG transparente. Sem logo, exibir nome. Capa recomendada: 960 × 540 px; sem ela, a inicial comercial também usa cabeçalho textual.

## 2. Variantes e telas

| Configuração | Variantes | Regra |
|---|---|---|
| Inicial | Comercial / Minimalista | Curso substitui escola; padrão Comercial. `inicio=comercial` ou `inicio=minimalista` também funciona no link público e é preservado na navegação. |
| Planos | Completos / Compactos | Curso substitui escola; padrão Completos. Override por query é restrito à prévia. |
| Certificados | Grade / Lado a lado | Curso substitui escola; padrão Grade. Override por query é restrito à prévia. |

Essas variantes estão implementadas como escolha manual. Não há sorteio 50/50, persistência de grupo experimental, evento com variante ou análise de vencedor. A distribuição A/B continua em [P04](../pendencias.md#p04--experimentos-ab-automáticos).

| Tela | Composição atual |
|---|---|
| Apostilas/inicial | Título, descrição expansível quando necessário, lista de materiais, suporte e barras aplicáveis. Comercial com capa tem card sobreposto; Minimalista mostra a marca acima do título. |
| Leitor | Cabeçalho de retorno/título, posição, área de leitura, anterior/próxima e total. PDF tem campo de página; visual usa imagem e gestos. Sem menu inferior; mantém barra aplicável. |
| Videoaulas | Lista com ícones, contagem, módulos opcionais e acesso de cada item. |
| Player | Incorporação YouTube/Plyr ou Vimeo, título, descrição expansível e lista de outras aulas; sem capa e menu inferior. |
| Certificados | Título/descrição configuráveis, modelos, horas, descrição e CTA, sem preço próprio. Grade usa galeria; Lado a lado usa a primeira imagem. |
| Planos | Título/descrição configuráveis, preço, entrega, benefícios, certificados e CTA externo. Completos mostra detalhes; Compactos recolhe benefícios. Sem barra comercial redundante. |
| Cadastro | Diálogo com nome, WhatsApp, aviso de privacidade, contato comercial opcional, erros e confirmação. |
| Rastreamento | Aviso configurável; pode ser informativo ou exigir aceitar/recusar, conforme escola. |

Imagens de certificado podem ser ampliadas em diálogo. O CTA destaca planos correspondentes sem esconder os demais; o recomendado mantém sua indicação. Requisitos cadastrados ainda não são renderizados: [P01](../pendencias.md#p01--requisitos-de-certificação-na-página-pública).

## 3. Componentes e navegação

Os componentes reais ficam em [views públicas](../../resources/views/public). Reutilize os includes de marca, suporte, listas, linhas, barra, cards, galeria, introdução de oferta, cadastro e aviso de rastreamento. Não há a árvore hipotética `components/public/courses` das primeiras especificações.

- Abas derivam dos dados elegíveis: Apostilas → Aulas → Certificados → Planos. A primeira disponível é a entrada padrão. Captação pode ocultar Planos antes do cadastro.
- A linha usa ícone de arquivo/reprodução se disponível ou cadeado se reservada/paga. Os rótulos distinguem cadastro de compra. Conteúdo pago encaminha a Planos ou ao cadastro conforme visibilidade das ofertas.
- Itens sem módulo aparecem primeiro. Módulos usam agrupamentos expansíveis, com o primeiro aberto. Não há miniaturas individuais ou duração obrigatória nas listas.
- Navegação inferior fixa tem ícone, texto e indicador da aba ativa. A alternância de listas de apostilas/aulas pode ocorrer sem recarregar o documento, mantendo URL; outras navegações mostram estado de carregamento conforme o [módulo de navegação](../../resources/js/course-navigation.js).
- A barra comercial usa chamada, preço e botão para Planos. A barra de cadastro pode substituí-la quando há material reservado e nenhuma oferta visível. As barras respeitam `safe-area-inset-bottom`, e sua altura é medida para reservar espaço.
- Estados de carregamento/erro oferecem feedback. Falha de mídia não é confirmação de ausência de curso; a oferta pode continuar disponível durante falha de R2.

## 4. Leitura, imagens e vídeo

O [leitor compartilhado](../../resources/views/public/material-reader.blade.php) usa uma página por vez, sem controle de download/abertura alternativa. PDF.js renderiza em canvas com limite de resolução e zoom por gesto; imagens mantêm a página atual e vizinhas em memória, com descarte dos blobs fora da janela. A última página usa chave `reading:v1` com escola, curso, material e versão; falha de armazenamento local não impede leitura.

Há funções de tela cheia nos módulos JavaScript, mas nenhum controle do template as aciona. Não documentar tela cheia como capacidade disponível ao visitante de apostilas. Download, alternativa em caso de falha e controle de tela cheia têm tratamento específico em [P02](../pendencias.md#p02--controles-e-alternativa-de-leitura). A interface oferece nova tentativa, retorno e suporte quando o material falha.

Capas têm variantes WebP responsivas e versionadas; certificados usam imagens e miniaturas. Imagens públicas de marca/capa/certificado podem ficar no cache privado do navegador por sete dias. Páginas de apostilas visuais e PDFs são entregues com `private, no-store`, mediante verificação de acesso. O sistema não promete DRM ou revogação de bytes já recebidos.

YouTube carrega Plyr 3.7.8 de CDN sob demanda; falha/timeout volta à incorporação nativa. Vimeo usa seu iframe. A tela cheia do player depende do provedor e do navegador. Não existe integração identificada como Edux: [P06](../pendencias.md#p06--anotação-usar-player-do-edux).

## 5. Homologação visual

O CSS possui foco visível, link para pular ao conteúdo, estados ativos, áreas seguras e respeito à preferência de movimento reduzido. Esses mecanismos não comprovam conformidade completa de acessibilidade. Confira contraste, teclado, ampliação de texto, leitores de tela e gestos em aparelhos reais antes de declarar aprovação.

Os antigos critérios DS01–DS20 estão consolidados nesta matriz. Os [testes de apresentação](../../tests/Feature/CoursePresentationTest.php), [certificados](../../tests/Feature/CertificateFlowTest.php), [captação](../../tests/Feature/CourseCaptureTest.php) e [JavaScript](../../tests/JavaScript) apoiam as regras; não substituem inspeção em dispositivos.

| Critérios | Conferência necessária |
|---|---|
| Marca, tipografia e composição (DS01–DS03) | Duas escolas; com/sem logo e capa; títulos e descrições longos; aparência de ambos os inícios. |
| Abas, módulos e disponibilidade (DS04–DS07) | Seções vazias, módulos independentes, material público/reservado/pago antes e depois do cadastro. |
| Barra, leitura e player (DS08–DS11) | Plano escolhido/fallback, barra de cadastro, retomada, zoom, erros, próximas aulas; divergências de leitura em P02. |
| Certificados, planos e variantes (DS12–DS15) | Galeria/ampliação, destaques, ordem, benefícios compactos; requisitos em P01 e experimentos em P04. |
| Celulares, acessibilidade e falhas (DS16–DS18) | Android, iPhone e WhatsApp; sem sobreposição, foco, contraste, teclado virtual e recuperação de mídia. |
| Eventos e comunicação comercial (DS19–DS20) | Consentimento, ausência de eventos na prévia e indicação de compra/entrega externa, sem vendas ou certificados emitidos fictícios. |

A nota “banner principal mais compacto para a lista de apostilas mostrar na primeira dobra” não tem dimensões/dispositivo de aceite nem homologação registrada. O layout atual já limita a altura e sobrepõe um card, mas o atendimento dessa intenção fica em [P07](../pendencias.md#p07--anotação-banner-principal-mais-compacto).

Os [oito mockups preservados](../README.md#referências-visuais) são referências conceituais. Preços, QR codes, miniaturas, menus e controles desenhados não são requisitos novos nem funcionalidades comprovadas.
