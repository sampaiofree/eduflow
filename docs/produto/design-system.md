# Design system das páginas públicas e do aluno

**Revisão:** 12/12/2026. **Base:** templates, estilos e módulos JavaScript locais; sem homologação em dispositivos. [Índice](../README.md) · [Produto](especificacao.md).

## 1. Identidade

As páginas públicas e do aluno usam marca e cores da escola, Inter, Lucide e componentes compartilhados. O painel usa identidade EduFlow e [tema administrativo próprio](../EduFlow_Design_System_Administrativo_v1.0.md).

primary_color e cta_color têm padrões #06498F e #087E30. BrandColor calcula tons e contraste. O CSS usa --school-primary, --school-cta, --school-primary-ink, --school-cta-ink, --brand-foreground e --cta-foreground, com aliases --color-brand/--color-cta e derivados.

Não há editor de fontes, CSS, scripts ou estrutura arbitrária por escola. Use os componentes em [views públicas](../../resources/views/public) e as classes compartilhadas de [app.css](../../resources/css/app.css).

## 2. Composição e variantes

| Tela/configuração | Comportamento atual |
|---|---|
| Inicial de estudos | Comercial ou Minimalista; curso pode substituir o padrão da escola |
| Planos | Completos ou Compactos |
| Certificados | Grade ou Lado a lado, com galeria/ampliação |
| Apresentação/vitrine | Composição compartilhada, resumo, benefícios, vídeo e depoimentos opcionais |
| Cadastro | Aparente ou por botão; nome, WhatsApp, aviso e autorização comercial opcional |
| Estudos | Abas derivadas: Apostilas, Aulas, Certificados, Planos |
| Meus Cursos | Cursos com matrícula ativa e certificados finalizados |
| Acesso do aluno | Login, troca obrigatória inicial, recuperação e redefinição |
| Conferência de certificado | Nome com alteração única, CPF opcional, datas, prévia e confirmação |
| Documento emitido | Visualização/download de frente e verso quando houver |
| Verificação pública | Dados do registro ativo, sem CPF nem documento privado |

Os campos B/C de apresentação permanecem no modelo, mas não representam dois renderizadores independentes. As variantes visuais são escolhas manuais; não há experimento A/B automático.

A query inicio pode escolher a inicial pública. Overrides de planos/certificados por query são restritos à prévia. A prévia simula visitante/cadastrado sem compra ou rastreamento de produção.

## 3. Conteúdos e navegação

Listas usam ícone, título, descrição e estado de acesso; módulos de apostilas/aulas são independentes. Conteúdo público abre; reservado pode solicitar cadastro; pago depende de login e vínculo a plano adquirido. A matrícula não desbloqueia itens pagos de outros planos automaticamente. No aluno, listas/próximas aulas ocultam esses conteúdos; links diretos levam a Planos, que mantém as ofertas de aquisição.

A apresentação é uma entrada comercial; o aluno autenticado entra direto nos estudos, sem captação ou barra comercial. No visitante, a barra pode mostrar plano/preço/CTA para Planos, ser desligada no curso ou dar lugar à chamada de cadastro. A área segura e o espaço do rodapé são tratados no layout.

A aba Planos pode ser ocultada no fluxo de captação, mas a rota direta permanece pública. Não descrever ausência da aba como bloqueio de toda compra.

Certificados exibem horas, descrição, requisitos e imagens demonstrativas. O CTA diferencia Ver planos, Gerar certificado, Visualizar certificado e emissão temporariamente indisponível. Planos apresentam benefícios, totais de conteúdo, certificados e entrega, com indicação de adquirido no contexto de aluno. Upsell apresenta comparação antes da saída para checkout.

## 4. Leitor, imagens e vídeo

O leitor operacional usa imagens WebP, não PDF.js. Tem anterior/próxima, posição, gesto de troca, zoom, botão de tela cheia e Escape para sair. Páginas próximas são preparadas para navegação. A última página fica em localStorage com chave por escola/curso/material/versão; não é progresso pedagógico.

Não há botão de download ou abertura alternativa da apostila. Falhas oferecem nova tentativa, retorno e suporte. Há endpoint de diagnóstico de leitura. Versões leves em reading_path podem ser usadas com fallback para a original.

A URL pública R2 é opcional no fluxo público; imagens conhecidas podem ser acessadas diretamente conforme a política do bucket. A mídia dos estudos autenticados passa pelas rotas autorizadas. Endpoints de imagem do backend usam revalidação, não o prazo fixo de sete dias descrito anteriormente.

YouTube usa melhoria Plyr 3.7.8 por CDN com fallback nativo; Vimeo usa iframe. Tela cheia do vídeo depende do provedor/navegador. A referência histórica a player Edux não identifica uma integração implementada.

Templates de emissão e PNGs finais ficam criptografados, separados das galerias comerciais. A prévia é marcada sem validade. O QR final aponta ao registro público, sem dar acesso ao arquivo com CPF.

## 5. Homologação visual

Confira Android, iPhone, navegador do WhatsApp e desktop; a presença de foco, áreas seguras e estados não comprova acessibilidade completa.

| Área | Conferência |
|---|---|
| Marca/apresentação | Duas escolas, com/sem logo/capa, títulos longos, vídeo, depoimentos e primeira dobra |
| Cadastro/login | Teclado virtual, validação, foco, modal, senha temporária e recuperação |
| Leitura/player | Gestos, zoom, tela cheia, retomada, falha de rede, setas e próximas aulas |
| Direitos | Visitante, cadastro gratuito, aluno, planos distintos e matrícula revogada |
| Planos/upsell | Totais, diferença real, aceitar/recusar, oferta alterada e saída correta |
| Certificados | Galeria, requisitos, nomes longos, programa, CPF opcional, datas e QR em impressão |
| Acessibilidade | Teclado, contraste, texto ampliado, leitor de tela e estado além da cor |
| Barras/cache | Área segura, sem sobreposição e atualização de imagem após substituição |

As notas sobre setas de leitura e página de certificados ainda precisam de critério visual; consulte [pendências](../pendencias.md). Os mockups preservados são conceitos, sem comprovar dados comerciais ou recursos.
