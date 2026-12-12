# EduFlow — Design System Administrativo

**Versão:** 1.0 · **Data:** 10/12/2026  
**Destinatário:** desenvolvedor frontend/backend do EduFlow  
**Status em 12/12/2026:** tema compartilhado implementado em resources/css/filament/admin/theme.css e registrado no AdminPanelProvider; azul primário #004DDA, sidebar #0F233B, modo claro padrão e largura de sidebar 16rem. Os critérios visuais abaixo preservam a direção aprovada e ainda exigem homologação em telas reais.  
**Escopo:** exclusivamente painel administrativo `/admin`.

## 1. Objetivo e precedência

Padronizar o painel administrativo com o visual das referências de Webhooks e Cadastro de ofertas aprovadas na conversa de planejamento: interface SaaS clara, barra lateral azul-marinho, ações em azul intenso, tipografia legível, formulários organizados e tabelas de fácil leitura.

O padrão deve ser utilizado em todas as telas administrativas existentes e futuras, sem reconstruir a aplicação nem substituir o Filament. A prioridade continua sendo produtividade, baixo custo de manutenção e reaproveitamento dos componentes nativos.

Este documento complementa o [guia atual do painel](produto/painel-administrativo.md). No ponto exclusivamente visual, substitui a orientação anterior de manter o tema padrão sem personalização: passa a ser permitido um tema administrativo compartilhado e limitado. Não altera os requisitos de negócio, permissões, menus ou funcionalidades aprovados nos documentos funcionais.

O [design system público atual](produto/design-system.md) continua aplicável ao ambiente público. Não aplicar o tema administrativo nas páginas comerciais, área de estudos ou login de aluno.

### Referências visuais

| Referência | Arquivo original | O que adotar |
|---|---|---|
| Cadastro de ofertas | `a_clean_modern_saas_style_dashboard_ui_in_portugu.png` | Principal referência: sidebar, cabeçalho, título, formulário em destaque e tabela |
| Lista de webhooks | `a_crisp_modern_web_dashboard_ui_screenshot_deskt.png` | Listagem, URL copiável, contextualização da escola e ações |
| Configuração de webhook | `a_clean_modern_saas_admin_ui_mockup_in_portuguese.png` | Formulário, mapeamento de campos e instruções de configuração |
| Visão geral dos três fluxos | `a_clean_ui_mockup_of_a_web_app_eduflow_with_mult.png` | Separação entre lista, configuração e ofertas |

As imagens são referências de direção visual, não especificações pixel a pixel. Os menus, nomes, logotipos de provedores, datas, URLs, quantidades e dados das imagens são ilustrativos. Não criar funcionalidades, menus de relatórios, alunos, matrículas, certificados ou novos cadastros globais apenas porque aparecem nos mockups. Preservar a estrutura real de navegação e os requisitos aprovados. A URL de exemplo não é um endereço de produção.

## 2. Identidade e paleta de cores

O painel administrativo usa a identidade **EduFlow**, única para todas as escolas. O seletor de escola identifica o contexto atual, mas não muda o tema do painel. As cores comerciais e o logotipo de cada escola continuam configurando somente a experiência pública e do aluno, conforme as especificações correspondentes.

Os valores abaixo foram aproximados a partir das imagens e normalizados para uma paleta consistente. Não são cores extraídas de um arquivo de design vetorial original.

### 2.1 Cores principais

| Token CSS | HEX | Uso |
|---|---|---|
| `--admin-primary` | `#004DDA` | Ação principal, item selecionado, links e ícones de destaque |
| `--admin-primary-hover` | `#003CB5` | Hover/pressed de botão principal |
| `--admin-primary-soft` | `#F1F6FE` | Formulário em destaque, fundo leve de seção |
| `--admin-primary-border` | `#BFDBFE` | Borda de destaque e informações |
| `--admin-sidebar` | `#0F233B` | Fundo da navegação lateral |
| `--admin-sidebar-hover` | `#1E3A5F` | Hover e expansão de grupo lateral |
| `--admin-sidebar-active` | `#004DDA` | Item atual da navegação |
| `--admin-sidebar-text` | `#FFFFFF` | Texto principal da sidebar |
| `--admin-sidebar-muted` | `#CBD5E1` | Ícones e textos secundários da sidebar |
| `--admin-background` | `#F5F7FB` | Fundo do conteúdo administrativo |
| `--admin-surface` | `#FFFFFF` | Cabeçalho, cards, inputs e tabelas |
| `--admin-text` | `#0F172A` | Texto e títulos principais |
| `--admin-muted` | `#475569` | Textos auxiliares, descrições, metadados |
| `--admin-border` | `#D8E1EC` | Bordas de cards e divisores |
| `--admin-input-border` | `#8495AC` | Contorno de campos de formulário, quando necessário para distinção visual |
| `--admin-table-header` | `#F0F2F6` | Cabeçalho de tabela |
| `--admin-row-hover` | `#F8FAFC` | Hover de linha |
| `--admin-focus` | `#004DDA` | Indicador de foco de teclado |

Não usar gradientes, efeitos de vidro ou sombras pesadas. O azul intenso deve indicar ações reais, seleção ou links; não transformar toda superfície em azul. Usar fundo branco como padrão, com azul suave apenas para dar destaque a uma seção importante (por exemplo, formulário de nova oferta).

### 2.2 Estados semânticos

| Estado | Texto/ícone | Fundo suave | Aplicação |
|---|---|---|---|
| Sucesso | `#166534` | `#DCFCE7` | Ativo, salvo, teste recebido |
| Atenção | `#92400E` | `#FEF3C7` | Pendente, revisão necessária |
| Erro | `#991B1B` | `#FEE2E2` | Inválido, falha, ação destrutiva |
| Informação | `#1D4ED8` | `#DBEAFE` | Orientações e informação contextual |
| Neutro | `#475569` | `#F1F5F9` | Inativo, rascunho, não configurado |

Status: utilizar texto legível, eventualmente acompanhado de ícone ou ponto. Nunca comunicar estado exclusivamente pela cor. O verde não substitui o azul das ações principais. Não atribuir cor fixa a planos como Básico/Profissional/Completo: esses nomes são dados configuráveis, não categorias universais. Os exemplos coloridos dos mockups são apenas ilustrativos.

### 2.3 Contraste e foco

- Adotar contraste de pelo menos 4,5:1 para texto normal e 3:1 para texto grande e componentes gráficos essenciais.
- Branco sobre `#004DDA`: contraste aproximado de 6,83:1. Branco sobre `#003CB5`: 9,08:1. O texto secundário `#475569` foi escolhido para ser legível também em superfícies claras.
- Usar foco visível de 2px, com afastamento suficiente do elemento; na sidebar escura, preferir anel claro.
- Bordas decorativas podem ser suaves; controles precisam continuar identificáveis. Validar contraste no navegador, inclusive estados de erro, hover e foco.

## 3. Tipografia

**Fonte recomendada:** Inter, mantendo a identidade tipográfica do projeto. Fallback: `ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif`.

| Elemento | Tamanho | Peso | Altura de linha |
|---|---:|---:|---:|
| Marca EduFlow | 22px | 700 | 28px |
| Título principal da página (H1) | 28px | 700 | 36px |
| Título de seção (H2) | 20px | 650–700 | 28px |
| Título de card (H3) | 16px | 600 | 24px |
| Texto padrão | 14px | 400 | 22px |
| Rótulo de formulário | 14px | 600 | 20px |
| Item de navegação | 14px | 500 | 20px |
| Botão | 14px | 600 | 20px |
| Cabeçalho de tabela | 13px | 600 | 20px |
| Conteúdo de tabela | 14px | 400 | 20px |
| Ajuda, breadcrumb e metadado | 12–13px | 400–500 | 18px |
| Código/JSON/identificadores | 13px | 400–500 | 20px |

Usar fonte monoespaçada do sistema em payloads e campos técnicos (`ui-monospace, SFMono-Regular, Consolas, monospace`). Evitar caixa alta em títulos e descrições. Não misturar famílias de fontes. Usar unidades relativas quando possível e preservar zoom de 200% sem perda de funcionalidade.

## 4. Espaçamento, geometria e densidade

Unidade-base: 4px. Escala preferencial: 4, 8, 12, 16, 20, 24, 32 e 40px. Evitar medidas diferentes para componentes equivalentes.

| Elemento | Medida de referência |
|---|---|
| Sidebar desktop expandida | 248–256px (padrão sugerido: 256px) |
| Sidebar recolhida | Usar largura nativa do Filament |
| Cabeçalho superior | 64–72px |
| Margens do conteúdo desktop | 24–32px |
| Margens tablet | 20–24px |
| Margens mobile | 16px |
| Distância entre seções | 24px |
| Padding de card/seção | 20–24px; 16px em telas menores |
| Distância entre campos | 16px |
| Distância entre label e input | 6–8px |
| Raio de card | 12px |
| Raio de input e botão | 8px |
| Raio de item da sidebar | 8px |
| Raio de status | 999px (pílula) |
| Altura de input e botão | 40–44px desktop; alvo de 44px no mobile |
| Linha da tabela | Aproximadamente 52px, podendo expandir |
| Ícone comum | 18–20px; título 24px |
| Caixa de ícone em título | 40–48px, raio 10px |

Borda de 1px em cards e tabelas, sombra discreta opcional (`0 1px 3px rgb(15 23 42 / 6%)`). Não adicionar card dentro de card apenas para decoração. As alturas são referências, nunca limites rígidos que cortem conteúdo.

## 5. Layout-base do painel

```text
┌─────────────────┬───────────────────────────────────────────────────────┐
│ EduFlow         │ [ Escola atual ▼ ]                    [ Usuário ▼ ] │
├─────────────────┼───────────────────────────────────────────────────────┤
│ Dashboard       │ Escolas > Integrações > Ofertas                       │
│ Cursos          │                                                       │
│ Leads           │ [ícone] Título da página           [ + Nova ação ]   │
│ Escolas         │         Descrição curta                              │
│   ...           │                                                       │
│   Integrações   │ ┌───────────────────────────────────────────────────┐ │
│ Administradores │ │ Seção principal / formulário / listagem          │ │
│ (se autorizado) │ └───────────────────────────────────────────────────┘ │
│                 │                                                       │
│                 │ ┌───────────────────────────────────────────────────┐ │
│                 │ │ Seção complementar, quando necessária            │ │
│                 │ └───────────────────────────────────────────────────┘ │
└─────────────────┴───────────────────────────────────────────────────────┘
```

### 5.1 Barra lateral

- Fundo azul-marinho contínuo; marca EduFlow branca no topo (utilizar a marca real disponível; não redesenhar a partir dos mockups).
- Ícones de contorno e texto claro. Item selecionado com fundo azul, texto branco e raio de 8px. Grupos expandidos podem ter fundo azul-marinho mais claro.
- Subitens recuados e claramente associados ao grupo. Preservar indicação do item ativo ao navegar para edição ou subpágina.
- Reutilizar menu, controle de acesso, expansão e recolhimento do Filament. Não criar sidebar paralela, novos destinos sem função ou navegação duplicada.

### 5.2 Cabeçalho superior

Fundo branco com divisor inferior. Seletor de escola à esquerda, quando aplicável; menu de conta à direita. Manter a escola atual explícita em operações multi-escola. Usar os mecanismos de contexto e autenticação já existentes. Não introduzir notificações, busca global, avatar com upload ou central de ajuda somente por aparecerem em imagens de referência.

### 5.3 Área principal

Breadcrumb acima do título, quando houver nível hierárquico. Título à esquerda, descrição curta abaixo, ação principal à direita. Caixa de ícone opcional somente quando ajudar a identificação. Conteúdo alinhado em uma única grade; largura fluida, sem rolagem horizontal da página. Formulários longos podem ter largura limitada de aproximadamente 960–1200px; listagens podem usar toda a largura disponível. Uma ação primária visual por seção ou fluxo.

## 6. Componentes e padrões reutilizáveis

| Componente | Padrão visual e funcional | Reaproveitamento recomendado |
|---|---|---|
| Botão primário | Fundo azul, texto branco, ícone opcional à esquerda | Action/Button nativo |
| Botão secundário | Branco, contorno, texto escuro ou azul; não competir com o primário | Action/Button outlined |
| Ação destrutiva | Texto/contorno vermelho; preenchido somente em confirmação | DeleteAction/modal |
| Card/seção | Branco, borda suave, raio 12px, título e descrição quando úteis | Section do Filament |
| Campo de formulário | Label acima, input branco, mensagem de ajuda abaixo | TextInput, Select, Textarea |
| Checkbox/toggle | Usar apenas para regra funcional real; label clicável e clara | Checkbox/Toggle |
| Tabela | Cabeçalho cinza-claro, linhas brancas, divisores leves | Table, TextColumn, filtros |
| Status | Texto + ícone/ponto opcional, cor semântica suave | Badge de coluna |
| Abas | Texto com sublinhado azul no estado atual, sem excesso de bordas | Tabs nativas |
| Modal | Fundo branco, título claro, descrição, ações no rodapé | Action modal |
| Mensagem informativa | Fundo azul muito claro, ícone de informação, instrução objetiva | Section/Callout existente |
| Notificação | Mensagem curta, sucesso ou erro, sem bloquear o trabalho | Notification |
| Campo copiável | Valor somente leitura, botão Copiar com feedback | Action de cópia ou pequena view compartilhada |
| Editor de JSON | Textarea monoespaçada, quebra/scroll interno, validação | Textarea; sem editor sofisticado obrigatório |

Não desenvolver biblioteca própria de componentes se a versão instalada do Filament já oferece equivalente. Centralizar pequenas adaptações em componentes Blade/tema compartilhados, evitando CSS duplicado por recurso.

### 6.1 Botões e ações

Texto de ação no infinitivo: **Criar webhook**, **Adicionar oferta**, **Salvar alterações**, **Cancelar**, **Copiar URL**. Ícones complementam o texto, não o substituem nas ações principais. Em linhas de tabela, ícones de editar/excluir podem ser suficientes quando acompanhados de nome acessível e tooltip. Desabilitar envio durante processamento; não simular sucesso antes de confirmação. Ações destrutivas exigem confirmação e regras de domínio correspondentes.

### 6.2 Formulários

Campos obrigatórios devem ser identificados; mensagens de validação junto ao campo e em português. Placeholder é exemplo, não substitui label. Organizar por assunto, com uma coluna em celular e até duas ou três em desktop quando os campos forem curtos e relacionados. Textos extensos e payload ocupam largura suficiente. Ações Salvar/Cancelar alinhadas à direita no desktop e adaptadas para toque no celular. Em selects dependentes, alterar o pai limpa o filho incompatível (por exemplo, curso e plano). Preservar valores informados se houver erro de validação.

### 6.3 Tabelas e listagens

Cabeçalho de seção com contagem quando calculada a partir de dados reais, busca e filtros existentes/relevantes. Nome ou identificador principal com peso médio; dados complementares em texto secundário. Coluna de ações no final. Permitir busca por termos úteis ao contexto e paginação nativa quando necessária. Não inventar filtros de status onde a entidade não possui status. Em telas estreitas, priorizar colunas essenciais e permitir rolagem apenas dentro da tabela ou layout responsivo nativo; ações devem continuar acessíveis.

### 6.4 Estados de interface

- Vazio: explicar o que falta e apresentar a ação de criação, se autorizada.
- Carregando: feedback visual nativo, sem bloquear outras seções desnecessariamente.
- Erro de validação: explicar como corrigir, não apenas informar código técnico.
- Falha de serviço: mensagem objetiva e opção de nova tentativa quando segura.
- Sucesso: feedback discreto, atualização real da listagem.
- Sem permissão: respeitar o controle de acesso existente; nunca mostrar dados de outra escola em estados de erro, busca ou sugestão.

## 7. Aplicação prática — Integrações

Esta seção registra a organização visual mais recente solicitada pelo responsável, posterior aos protótipos iniciais. Não substitui a documentação técnica de segurança, contratos e persistência do webhook.

| View | Cabeçalho e ação principal | Conteúdo |
|---|---|---|
| Webhooks da escola | Webhooks de matrícula / Criar webhook | Lista de webhooks, nome livre, URL copiável, situação da configuração, ações existentes |
| Configuração de webhook | Conectar plataforma de pagamento / Salvar mapeamento | Nome, URL pronta, instruções, receber evento de teste ou colar payload, quatro seletores |
| Cadastro de ofertas | Cadastro de ofertas / Salvar oferta ou Adicionar oferta | Formulário e tabela dos vínculos entre código da oferta, curso e plano |

### 7.1 Lista de webhooks

A escola pode criar mais de um webhook. Cada webhook tem sua URL e mapeamento de campos próprios, genéricos para todas as ofertas correspondentes. Apresentar a URL em campo de leitura e ação Copiar; se houver segredo no endereço, mascarar visualmente e copiar o valor real apenas mediante autorização do operador, sem expor em logs. O botão Criar webhook abre o cadastro. Não mostrar ofertas dentro da edição/listagem de webhooks. Não colocar toggle global de ativação de matrícula automática. Eventuais indicadores de configuração devem representar condições reais (por exemplo, mapeamento completo ou incompleto), não um estado inventado a partir do mockup.

### 7.2 Configuração e mapeamento

No topo, título e URL, com instrução direta: “Copie e cole esta URL na configuração de webhook da sua plataforma de pagamento.”

Separar entrada de teste em duas abas: **Receber evento** e **Colar payload**. Depois de analisar o evento/JSON, exibir seletores para Nome, E-mail, WhatsApp e Código da oferta, com amostras dos valores (mascarar dados pessoais reais quando apropriado). Em desktop, payload e mapeamento podem ficar lado a lado; em celular, payload primeiro e campos abaixo. Não exigir conhecimento de caminhos JSON. Teste não deve gerar matrícula, notificações ou alterações em alunos. Não inserir seleção de curso/plano, ofertas vinculadas ou botão “Ativar matrícula automática” nesta view.

### 7.3 Cadastro de ofertas

Formulário de cadastro em seção com fundo azul suave, conforme a imagem principal. Campos visuais: Código da oferta, Curso, Plano. Curso filtra os planos disponíveis. Listagem abaixo com código, curso, plano e ações; busca, data e status somente quando realmente sustentados pela implementação. Não solicitar código de produto quando a regra usa código de oferta.

**Ressalva funcional a validar no anexo de webhooks:** como uma escola poderá receber vendas de múltiplas plataformas, códigos de oferta podem coincidir. A referência de ofertas aprovada não mostra a origem. Recomenda-se acrescentar um seletor “Webhook de origem” (ou determinar a origem por contexto inequívoco) e a coluna correspondente quando houver múltiplos webhooks. O vínculo seria por integração + código da oferta, sem limitar o webhook a uma única oferta. Esta é uma proposta de integridade, não autorização para modificar automaticamente a modelagem ou criar nova integração específica por oferta.

## 8. Responsividade e acessibilidade

| Largura aproximada | Comportamento |
|---|---|
| Até 767px | Sidebar em menu móvel, margem 16px, uma coluna, botões e campos acessíveis ao toque |
| 768–1023px | Layout intermediário, sidebar recolhível, formulários com uma ou duas colunas conforme espaço |
| A partir de 1024px | Sidebar desktop, cabeçalho, grid de duas/três colunas quando adequado |

Aproveitar os breakpoints e comportamento responsivo do tema Filament existente; os números são referência de layout, não obrigação de implementar breakpoints próprios. Testar a 360px, 768px, 1280px e 1440px; sem clipping de títulos, sobreposição de conteúdo ou elementos fora do viewport. Garantir labels associados, navegação por teclado, foco visível, nome acessível em ações por ícone, ordem semântica de títulos e mensagens de erro compreensíveis. Respeitar preferência de redução de movimento. Interface em pt-BR. Datas e valores formatados conforme o contexto, nunca usar data de exemplo como dado real.

**Tema:** conteúdo em modo claro e sidebar escura, como nas referências aprovadas. Não criar um segundo tema/dark mode customizado nesta entrega. Se o painel já oferecer modo escuro funcional, preservar sua funcionalidade ou validar com o responsável antes de mudar a disponibilidade.

## 9. Diretriz de implementação Laravel + Filament

### 9.1 Arquitetura visual

Criar um único tema administrativo. O ponto de entrada deve ser o provider do painel existente. Verificar no repositório a versão de Filament e o pipeline de assets antes de implementar; usar as APIs de tema suportadas por essa versão. Não editar arquivos em `vendor/`, não sobrescrever o HTML inteiro do Filament e não alterar autenticação, routes, policies, guards ou regras de negócio por causa do redesign.

Estrutura ilustrativa, a adaptar à organização real:

```text
resources/css/filament/admin/theme.css        # tema e tokens administrativos
resources/views/filament/components/          # apenas componentes que faltam no Filament
app/Providers/Filament/                     # provider existente do painel
```

O nome dos arquivos acima não exige mudança da estrutura atual. Configurar a cor primária nativamente quando possível, complementar apenas sidebar, superfícies e detalhes necessários. Manter tokens e classes de estilo do frontend público separados. Utilizar os ícones de contorno já adotados no painel (Heroicons, se forem os nativos disponíveis), sem instalar outra coleção apenas para copiar os ícones das imagens. Reutilizar o seletor de contexto escolar e ações existentes.

### 9.2 Tokens de referência (CSS)

```css
/* Tokens compartilhados do tema admin — não importar no ambiente público. */
:root {
    --admin-primary: #004DDA;
    --admin-primary-hover: #003CB5;
    --admin-primary-soft: #F1F6FE;
    --admin-primary-border: #BFDBFE;
    --admin-sidebar: #0F233B;
    --admin-sidebar-hover: #1E3A5F;
    --admin-sidebar-active: #004DDA;
    --admin-sidebar-text: #FFFFFF;
    --admin-sidebar-muted: #CBD5E1;
    --admin-background: #F5F7FB;
    --admin-surface: #FFFFFF;
    --admin-text: #0F172A;
    --admin-muted: #475569;
    --admin-border: #D8E1EC;
    --admin-input-border: #8495AC;
    --admin-table-header: #F0F2F6;
    --admin-row-hover: #F8FAFC;
    --admin-focus: #004DDA;
    --admin-success: #166534;
    --admin-success-soft: #DCFCE7;
    --admin-warning: #92400E;
    --admin-warning-soft: #FEF3C7;
    --admin-danger: #991B1B;
    --admin-danger-soft: #FEE2E2;
    --admin-info: #1D4ED8;
    --admin-info-soft: #DBEAFE;
    --admin-neutral: #475569;
    --admin-neutral-soft: #F1F5F9;
    --admin-font: 'Inter', ui-sans-serif, system-ui, sans-serif;
    --admin-sidebar-width: 16rem;
    --admin-topbar-height: 4rem;
    --admin-radius-card: .75rem;
    --admin-radius-control: .5rem;
    --admin-space-section: 1.5rem;
    --admin-control-height: 2.75rem;
    --admin-shadow-card: 0 1px 3px rgb(15 23 42 / 6%);
}
```

Este bloco é a referência de tokens, não um tema funcional completo. Mapear os valores às variáveis e componentes reais da versão instalada. Não aplicar seletores CSS globais que afetem outros painéis ou páginas públicas. Não copiar cores inline para cada view.

### 9.3 Ordem sugerida para implantação

1. Aplicar o tema global no painel existente: paleta, fonte, sidebar, topbar, espaçamento, botões e tabelas. Homologar em duas telas já existentes antes de avançar.
2. Utilizar os componentes padronizados nas três telas de webhook/ofertas, sem duplicar a estrutura global.
3. Revisar o restante dos recursos administrativos existentes e remover diferenças visuais pontuais, sem refatorar regras de negócio.

Não migrar para SPA, novo framework de UI ou painel independente para atender a esta especificação. Não introduzir dependências pagas. Customizar somente o necessário para aproximar o visual aprovado.

## 10. Critérios de aceite visual e funcional

| ID | Critério |
|---|---|
| ADM-DS01 | Sidebar azul-marinho, item atual azul e texto legível em todas as páginas. |
| ADM-DS02 | Topbar e cards claros, títulos e ações com hierarquia consistente. |
| ADM-DS03 | Fonte Inter (ou fallback previsto), escala tipográfica e espaçamentos compartilhados. |
| ADM-DS04 | Ações primárias azuis; secundárias e destrutivas visualmente distintas. |
| ADM-DS05 | Tabelas com cabeçalho cinza-claro, divisores discretos e ações acessíveis. |
| ADM-DS06 | Formulários possuem labels, ajuda e validação em português; não perdem valores em erros. |
| ADM-DS07 | Estados de sucesso, erro, atenção e inatividade incluem texto, não apenas cor. |
| ADM-DS08 | URL de webhook em destaque, copiável, com feedback; segredos tratados conforme autorização. |
| ADM-DS09 | Listagem permite acessar diferentes webhooks da mesma escola. |
| ADM-DS10 | Configuração de webhook apresenta os dois modos de teste e quatro campos de mapeamento, sem ofertas vinculadas. |
| ADM-DS11 | Cadastro de ofertas é view separada, com curso e plano dependentes. |
| ADM-DS12 | Nenhum botão global de ativação de matrícula automática é introduzido. |
| ADM-DS13 | Interface funciona nas larguras 360, 768, 1280 e 1440px; sem rolagem horizontal global. |
| ADM-DS14 | Navegação por teclado, foco e contraste atendem às metas de acessibilidade. |
| ADM-DS15 | Trocar de escola mantém o tema administrativo e respeita contexto/permissões existentes. |
| ADM-DS16 | Não são criados menus ou funcionalidades apenas para reproduzir elementos ilustrativos. |
| ADM-DS17 | A identidade e a interface pública/do aluno permanecem inalteradas. |
| ADM-DS18 | Componentes e estilos são centralizados no tema existente; não há alteração em vendor ou substituição do Filament. |

## 11. Limites e decisões técnicas propostas

Aprovação visual: direção SaaS clara com sidebar azul-marinho, azul nas ações, formulários e tabelas conforme as referências. Também são decisões recentes do responsável: separar as três views, permitir múltiplos webhooks e remover o controle global de ativação da matrícula automática.

Valores HEX, Inter no admin, escala tipográfica, dimensões, breakpoints, estados de foco e organização CSS são decisões técnicas propostas nesta documentação para padronizar os mockups. Podem ser ajustadas após homologação em telas reais, mantendo a direção visual. A associação da oferta à origem do webhook é uma ressalva funcional que precisa ser validada no planejamento técnico correspondente.

Nesta revisão, a presença do tema e das telas de webhooks/ofertas foi conferida nos arquivos locais. Isso não comprova homologação visual, segurança ou execução de testes. A revisão alterou apenas documentação. A documentação não autoriza novos módulos, funcionalidades comerciais ou alterações de banco por si só.

**Regra final:** reproduzir a linguagem visual das referências, não copiar cada pixel. O painel deve permanecer simples de desenvolver, simples de operar e consistente em todas as escolas.

## Estado funcional conferido em 12/12/2026

Múltiplos webhooks, teste/mapeamento e cadastro de ofertas são implementados no contexto da escola. O campo plataforma da oferta é informativo; a resolução atual do código é única por escola, sem associação obrigatória ao webhook de origem. Matrículas no detalhe de Leads e Certificados emitidos são recursos reais, conforme o guia atual, mesmo quando não aparecem nas referências iniciais. As imagens citadas neste anexo são referências de planejamento; sua disponibilidade não foi usada como prova de implementação.
