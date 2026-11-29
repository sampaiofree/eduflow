# EduFlow — Painel administrativo
## Anexo de implementação v3.1 | MVP

**Data:** 28/11/2026  
**Base:** `Especificacao_Paginas_Conversao_Multi_Escola_v3.0.md`, especialmente seções 3–6, 8–10.  
**Escopo:** administração apenas. Complementa a especificação v3.0, não a substitui integralmente. A interface pública segue as decisões e referências visuais posteriores. Não implementar funcionalidades descartadas das versões 1.0 e 2.0.

## 1. Objetivo e direção técnica

O painel existe para publicar páginas comerciais rapidamente, não para administrar um EAD. Priorizar componentes prontos, produtividade e simplicidade. Não há necessidade de wireframes administrativos personalizados.

**Recomendação ao DEV:** utilizar Filament Panel Builder (open source) para autenticação, CRUDs, tabelas, formulários, ações, notificações e widgets. Selecionar a versão estável compatível com o Laravel/PHP/Livewire do projeto. Não é obrigatório migrar um painel existente se ele já cumprir os requisitos com menos trabalho. Usar tema padrão, sem design customizado, plugins pagos ou segundo painel. Manter o frontend público independente da interface administrativa.

Referência técnica: [Filament — painel administrativo](https://filamentphp.com/build-a-laravel-admin-panel) e [documentação](https://filamentphp.com/docs).

Usar recursos nativos sempre que possível. Customizações específicas limitadas a importação de conteúdo por texto, upload múltiplo com revisão, ordenação/agrupamento, configuração comercial e pré-visualização da página pública. Implementar regras de negócio em serviços/actions Laravel reutilizáveis, não exclusivamente em componentes do painel.

## 2. Navegação e acesso

Um único painel em `/admin`, com login somente para administradores. Idioma pt-BR, valores em BRL, fuso definido na operação. Sem login público.

| Menu | Operação |
|---|---|
| Dashboard | Indicadores básicos e atalhos para cursos |
| Escolas | Gerenciar escola, logo, cores, contato e pixel |
| Cursos / Produtos | CRUD, duplicar, visualizar e publicar |
| Administradores | Criar contas, definir tipo e vínculos com escolas |

Configurações de perfil e senha podem permanecer no menu de conta padrão. Não criar menu global para módulos, apostilas, videoaulas, planos ou certificados. Um administrador vinculado a uma escola não precisa escolher a escola repetidamente; se tiver mais de uma, usar seletor de contexto. Superadmin cria e gerencia escolas e vínculos; admin de escola opera apenas as escolas autorizadas. Por simplicidade, no MVP a criação de outros administradores e a atribuição de papéis ficam com o superadmin (recomendação operacional, não decisão anterior explícita). Não construir permissões granulares ou painel separado por escola.

## 3. Dashboard: mínimo necessário

Usar widgets padrão. Filtro por período (padrão sugerido: últimos 7 dias), escola autorizada e curso (todos ou um). Não construir gráficos complexos; uma tabela de desempenho por curso basta. Mostrar link para Cursos e ação Novo curso conforme permissão.

| Indicador | Definição |
|---|---|
| Visitas | Eventos válidos de visualização pública; não chamar de pessoas únicas se não houver identificação anônima confiável |
| Aberturas de conteúdo | Eventos de abertura de PDF ou aula gratuita |
| Cliques para checkout | Eventos de clique efetivo em botão de compra de plano |
| Taxa de saída para checkout | Preferir sessões com ao menos um clique / sessões com visita, no mesmo escopo e período, se houver sessão anônima permitida e confiável |

Se não houver identificação de sessão, mostrar somente `cliques por 100 visitas` (cliques / visitas × 100), sem tratar como taxa de pessoas ou conversão em vendas; pode superar 100. Divisor zero: exibir traço. Registrar e apresentar métricas considerando consentimento e bloqueios aplicáveis. Não disparar eventos em prévias administrativas. Deduplicar reenvios do mesmo evento, não interações distintas reais. Usar os eventos da v3.0, inclusive cliques em certificados e premium; mostrar contagem por plano em uma tabela simples, no dashboard ou detalhe do curso. Não criar menu de relatórios separado.

Tabela sugerida: Curso | Status | Visitas | Cliques para checkout | Indicador de saída | Ações (editar, abrir página). Paginação padrão. Sem faturamento, lucro, vendas confirmadas, CAC, ticket médio ou ROAS: não existe confirmação de pagamento nesta aplicação. `Purchase` continua fora do MVP.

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
| Informações gerais | Nome, slug, descrição curta, pixel específico opcional, dados de entrega/suporte quando necessários, status |
| Apostilas | Lista, módulos opcionais, upload múltiplo e importação de títulos |
| Videoaulas | Lista, módulos opcionais, importação de títulos e links gratuitos |
| Certificados | Modelos e requisitos de certificação |
| Planos | Ofertas, preços, benefícios, checkouts e destaques |

A capa/banner do curso foi introduzida após a v3.0 nas referências de teste A/B. **Recomendação de implementação a validar:** adicionar um campo opcional de upload de capa horizontal em Informações gerais, usado apenas na variante comercial; sem imagem, usar cabeçalho textual. Não criar editor de banners. As variantes públicas de tela inicial e planos solicitadas para teste devem reutilizar dados e componentes, não duplicar cadastros. Mecanismo de distribuição A/B, atribuição externa e escolha futura de estilo por escola ainda não foram definidos em detalhe; não criar um gerenciador de experimentos no admin nem adicionar configurações arbitrárias neste anexo. Alinhar esse mecanismo com o responsável antes de implementar o teste.

### 5.1 Apostilas

Tabela: título, módulo (ou sem módulo), disponibilidade, status, ordem, ações. Adicionar individualmente, importar lista de títulos premium ou enviar PDFs em lote. Upload múltiplo deriva título do nome do arquivo; escolher módulo existente, criar um novo ou nenhum; gratuitos por padrão. Mostrar prévia/revisão antes de confirmar. Permitir corrigir títulos, destino e ordem e reenviar arquivos com falha. Não exigir número de páginas manual, miniaturas ou descrição para cadastrar. Gratuito publicado exige PDF válido; premium é somente prévia de título, sem arquivo pago. Remover acesso público a arquivos ao despublicar ou mudar para premium.

### 5.2 Videoaulas

Tabela: título, módulo, gratuito/premium, status, ordem e ações. Ações Novo item e Importar lista. Importação em texto: um título por linha; `# Nome do módulo` inicia módulo; sem marcador, itens sem módulo; ignorar linhas vazias, limpar marcadores simples. Exemplo:

```text
Apresentação do curso
# Fundamentos
Perfil profissional
Comunicação empresarial
# Rotinas administrativas
Organização de documentos
Controle de estoque
```

Prévia com módulos, itens e alerta de duplicidades; confirmar antes de persistir. Por padrão, itens importados são premium. Para tornar uma aula gratuita, cadastrar URL válida de provedor permitido. Não exigir duração, miniatura, professor ou link para aula premium. Sem upload/hospedagem de vídeos. Reutilizar parser de importação nas apostilas premium. Não criar importação Excel, scraping ou IA.

### 5.3 Módulos e ordenação

Módulos de PDF e vídeo são independentes, opcionais e gerenciados dentro de sua seção. Criar/renomear módulo por ação simples; reordenar módulos e itens, mover item entre módulos ou retirar do módulo. Preferir reordenação nativa do framework; setas como alternativa. Sem submódulos ou árvore complexa. Remover módulo mediante confirmação e preservar conteúdos na lista sem módulo. Escopo de ordem: itens sem módulo, módulos e itens dentro de cada módulo, conforme v3.0. As listas públicas podem expandir o primeiro módulo e recolher os demais; não criar opção administrativa para isso.

### 5.4 Certificados

Tabela: nome, carga horária, status e planos associados. Formulário: título, horas positivas, imagem pronta do modelo, descrição, requisitos de obtenção, ordem, status. Não criar preço, checkout ou editor de documento. Permitir associação muitos-para-muitos com planos do mesmo curso. Uma única operação de venda: plano. Exibir alerta se não houver plano ativo associado; não mostrar certificado órfão na página pública. Imagem deve ser um modelo ilustrativo, sem dados pessoais reais. Requisitos e carga horária devem refletir a formação efetivamente entregue externamente.

### 5.5 Planos

Tabela: ordem, nome, preço, status, recomendado, plano da barra e ações. Formulário: nome, descrição curta, preço em reais (persistir em centavos), lista repetível de benefícios, seleção múltipla de certificados do curso, texto do botão, link HTTPS de checkout, informação de entrega externa, status, texto opcional de destaque. Não cadastrar certificados como benefícios manuais duplicados: renderizar automaticamente os certificados associados. Permitir reordenação. Usar toggles/ações nativas para marcar recomendado e plano da barra, com exclusividade de cada marcação por curso e possibilidade de limpar. As duas marcações são independentes. Sem marcação de barra, usar primeiro plano ativo; se o escolhido for inativado/removido, retornar ao automático. Sem plano ativo, ocultar barra. Nenhum plano recomendado obrigatório.

Não criar tipos distintos de plano, cálculo de upgrade, pedidos ou pagamentos. Plano apenas de certificação é um plano comum. Alterar preço aqui não modifica checkout externo; exigir conferência operacional. Botões de conteúdo premium, certificado e barra levam à aba Planos, somente botões de compra de plano levam ao checkout. O preço não aparece nos cards de certificado (decisão posterior à v3.0); não confundir preço da barra genérica com preço da certificação.

## 6. Publicação, prévia e duplicação

- Rascunho por padrão. Prévia autenticada no layout público real, sem eventos comerciais de produção e sem redirecionar para checkouts reais acidentalmente. Não criar tela de preview personalizada.
- Publicar valida arquivos/URLs, vínculos de certificados, links dos planos e consistência da página. Permitir seções vazias; abas surgem automaticamente conforme os registros públicos disponíveis. Sem abas configuráveis. Se houver conteúdo premium publicado, exigir destino comercial válido. Se não houver nenhum conteúdo ou plano publicado, impedir publicação. Curso gratuito sem plano é permitido pela v3.0, mas emitir aviso comercial.
- Duplicar dentro da mesma escola, criando rascunho com novo slug, conteúdos, módulos, modelos, planos e associações remapeadas. Exigir revisão dos checkouts e pixel antes da publicação; não clonar métricas. Não compartilhar registros editáveis entre cópias; arquivos reutilizados não podem ser removidos enquanto referenciados. Sem duplicação entre escolas no MVP.
- Despublicar ou arquivar retira acesso público à página e assets que não sejam publicados por outro curso. Invalidar cache correspondente. Confirmação para ações destrutivas. Registrar operações sensíveis de publicação, preço, checkout e permissões nos logs; não criar tela própria de auditoria neste momento.

## 7. Segurança, dados e rastreamento

Preservar tabelas e regras da v3.0, inclusive `school_id` nas entidades críticas e integridade das relações. O painel não cria entidades de aluno, matrícula, pedido, pagamento ou certificado emitido. Usar Laravel policies, escopo da escola e validação de pertencimento em toda consulta e ação. Confirmar isolamento em filtros de relacionamento, upload/download, importação, duplicação e widgets. Não aceitar `school_id` do navegador como autorização. Validar uploads, URLs de vídeo/checkout, strings, CSRF e armazenamento; limitar acesso a arquivos em rascunho. Não permitir inserir scripts livres. Pixel por escola com override por curso, UTMs e eventos conforme v3.0. Nenhuma venda confirmada inferida de clique. Seguir consentimento/privacidade aplicáveis e não guardar dados pessoais desnecessários.

## 8. Entrega e critérios de aceite administrativos

| ID | Resultado esperado |
|---|---|
| A01 | Superadmin cria duas escolas com identidades distintas; admin restrito não acessa dados de outra por ID direto nem em filtros. |
| A02 | Admin cria curso rascunho com nome e slug sem preencher as demais seções. |
| A03 | Importação de grade de 50 aulas por texto cria módulos e itens corretamente, após prévia; sem necessidade de vídeo individual. |
| A04 | Upload múltiplo de PDFs permite revisão, módulo opcional e tratamento de falhas. |
| A05 | Aulas e apostilas sem módulo coexistem com módulos independentes; reordenação persiste. |
| A06 | Item gratuito inválido não é publicado; conteúdo premium não exige asset. |
| A07 | Certificado associado a múltiplos planos aparece automaticamente nas ofertas; órfão não aparece. |
| A08 | Ordem, recomendado e plano da barra funcionam independentemente; fallback da barra funciona. |
| A09 | Prévia não dispara pixel/eventos de produção; rascunho não é público; publicação incompleta recebe erro claro. |
| A10 | Duplicação gera rascunho independente e não duplica métricas; exige revisão de checkout/pixel. |
| A11 | Dashboard usa dados reais de eventos autorizados, respeita escola/curso/período e não apresenta vendas fictícias. |
| A12 | Operador publica a oferta piloto completa sem editar código ou acessar banco diretamente. |

Reutilizar testes T01–T33 da v3.0 para regras públicas e integridade. Nenhuma obrigação de produzir layouts gráficos exclusivos do admin. Critério de qualidade: o operador consegue cadastrar e publicar um curso rapidamente usando formulários, tabelas e ações padrão.

## 9. Controle de escopo e pontos pendentes

Não implementar: dashboards customizáveis, gráficos avançados, gestão financeira, alunos/matrículas, permissões granulares, temas administrativos por escola, criação automática de cursos, emissão de certificados, integração de gateway, onboarding SaaS, assinaturas, personalização estrutural da página ou painel próprio de testes A/B.

Decisões técnicas propostas neste anexo: Filament (ou painel existente equivalente), período inicial de 7 dias, restrição da gestão de administradores ao superadmin, capa opcional para variante comercial, tabelas simples e organização das ações. A escolha da stack e a compatibilidade com o código existente dependem de avaliação do DEV; não houve auditoria do repositório. A estratégia detalhada de teste A/B e a medição de receita por visitante dependem de atribuição e dados do checkout externo, que ainda não foram definidos. Isso não bloqueia o CRUD administrativo.

**Regra final:** o painel administrativo deve economizar tempo. Usar o mínimo de telas e código personalizado, sem eliminar regras de segurança e consistência necessárias à operação multi-escola.
