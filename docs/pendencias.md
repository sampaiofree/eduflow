# Pendências, divergências e validações

**Revisão:** 30/11/2026. **Base:** diretório de trabalho atual, incluindo alterações ainda não commitadas. [Índice](README.md).

Este relatório compara as especificações/anotações existentes com código, migrations, configurações, rotas e testes escritos. A revisão foi documental e estática; não executou as suítes da aplicação, não acessou produção, contas de serviços ou dispositivos reais. Ausência de evidência de implantação não é ausência de implementação.

## 1. Resumo do que ainda falta

| ID | Situação | Item | Encaminhamento |
|---|---|---|---|
| P01 | Parcial | Requisitos de certificação obrigatórios no cadastro, sem exibição pública. | Completar a comunicação pública dos requisitos. |
| P02 | Divergência de produto / parcial | Download e abertura alternativa removidos; funções de tela cheia sem controle na interface. | Confirmar decisão do leitor antes de reintroduzir controles. |
| P03 | Não implementado | Retenção e limpeza de leads, interesses, eventos e tokens expirados; sem gestão administrativa de exclusão/revogação. | Definir política e procedimento, depois implementar o ciclo de vida aprovado. |
| P04 | Não implementado; evolução planejada | Distribuição/atribuição automática de variantes A/B. | Definir protocolo do experimento antes de implementar. |
| P05 | Parcial em relação à especificação anterior | Dashboard agrega tipos; não foi encontrado filtro específico de robôs conhecidos. | Rever detalhamento e filtragem das métricas conforme o planejamento original. |
| P06 | Anotação a esclarecer | “Usar player do edux”. | Identificar a referência e a mudança desejada; hoje há YouTube/Plyr e Vimeo. |
| P07 | Homologação a realizar / anotação a esclarecer | Banner compacto para mostrar apostilas na primeira dobra. | Definir aparelhos/viewport e conferir o layout atual antes de propor ajustes. |

P01 trata uma informação essencial da oferta. P02 exige conciliar especificação e comportamento deliberadamente testado. P03 depende de uma decisão de operação dos dados. P04–P07 não devem ser tratados automaticamente como bloqueios de toda publicação; seu alcance depende da decisão de produto e da homologação aplicável.

## 2. Evidências e trabalho restante

### P01 — Requisitos de certificação na página pública

**Situação: parcial.** O campo `requirements` existe no modelo e no formulário, e sua presença é exigida para publicar um certificado. O card público renderiza título, horas, descrição, imagens e CTA, mas não renderiza `requirements`. A descrição não substitui automaticamente esse campo.

**Evidências:** [validação](../app/Services/CourseRecordWriter.php), [formulário](../app/Filament/Resources/Courses/RelationManagers/CertificatesRelationManager.php), [card público](../resources/views/public/certificate-card.blade.php).

**Trabalho restante:** apresentar os requisitos nas duas variantes públicas, respeitando quebra de linha e escaping; cobrir essa exibição com teste e homologar a legibilidade. A regra planejada de informar condições reais de obtenção ainda não está integralmente atendida pelo campo específico.

### P02 — Controles e alternativa de leitura

**Situação: divergência e integração parcial.** As especificações anteriores incluíam download, abertura alternativa em falha e tela cheia. A interface atual de apostilas não oferece esses controles; oferece nova tentativa, retorno e suporte. O endpoint rejeita `download`, e o teste público exige ausência das ações de arquivo. Portanto, a remoção de download tem evidência de comportamento deliberado, não apenas código esquecido.

Há `toggleFullscreen` nos leitores PDF/visual e um helper compartilhado, porém nenhum botão/atalho no template os aciona. O zoom por gesto existe; não confundir ausência de botão com ausência de zoom. A tela cheia do player de vídeo pertence a outro fluxo, via provedor.

**Evidências:** [template do leitor](../resources/views/public/material-reader.blade.php), [helper](../resources/js/material-reader.js), [PDF](../resources/js/pdf-reader.js), [visual](../resources/js/image-reader.js), [endpoint](../app/Http/Controllers/PublicAssetController.php) e [teste público](../tests/Feature/PublicCourseTest.php).

**Trabalho restante:** confirmar se download/abertura alternativa continuam descartados e se tela cheia deve voltar à interface. Caso aprovada, integrar controle acessível, comportamento de barras e testes. A documentação atual descreve a interface existente; não reintroduz o requisito sem essa decisão.

### P03 — Retenção e gestão do ciclo de vida dos dados

**Situação: não implementado.** Tokens de acesso expiram após 365 dias e têm campo `revoked_at`, mas não foi encontrada tarefa de limpeza de tokens, eventos, leads ou interesses. A tarefa agendada limpa somente objetos órfãos do R2. A especificação anterior previa retenção limitada para rastreamento, sem definir prazo.

O recurso Leads oferece consulta, filtros, WhatsApp autorizado e CSV. Não expõe edição/exclusão de lead ou ação de revogação de acesso. O campo de revogação no banco não equivale a um procedimento administrativo pronto. A gestão dessas ações é uma necessidade a definir; não havia fluxo detalhado aprovado na documentação anterior.

**Evidências:** [migrations de captação](../database/migrations/2026_11_30_100651_add_course_capture.php), [acesso/expiração](../app/Services/CourseAccess.php), [recurso Leads](../app/Filament/Resources/Leads/LeadResource.php), [agendamento](../routes/console.php), [limpeza atual](../app/Console/Commands/PruneOrphanedFiles.php).

**Trabalho restante:** definir prazos, responsáveis e tratamento de exportações/backups; implementar limpeza/revogação/exclusão conforme essa definição, com autorização por escola e testes que preservem dados ainda válidos. Não adotar um prazo arbitrário só para preencher a lacuna.

### P04 — Experimentos A/B automáticos

**Situação: não implementado como experimento.** As variantes visuais e os padrões por escola/curso existem. A inicial também pode ser escolhida pelo parâmetro público `inicio`. Não há sorteio, persistência de grupo, identificação de variante em `analytics_events`, relatório por experimento ou atribuição de receita por variante.

**Evidências:** [seleção de layouts](../app/Http/Controllers/PublicCourseController.php), [configuração de escola](../app/Filament/Resources/Schools/Pages/EditSchool.php), [eventos](../app/Services/CourseTracking.php), [dashboard](../app/Filament/Widgets/CourseAnalytics.php).

**Trabalho restante:** decidir objetivo, divisão de tráfego, duração, persistência, privacidade e métrica de sucesso. Implementar o mínimo do experimento aprovado sem presumir necessidade de um gerenciador completo. Receita/conversão de compra depende de uma futura integração externa, fora do fluxo atual. Escolha manual de layout não deve ser anunciada como teste A/B automático.

### P05 — Detalhamento e qualidade dos indicadores

**Situação: parcial em relação ao detalhamento originalmente descrito.** Existem eventos distintos `pdf_open`, `video_open`, `premium_click` e `certificate_click`. O widget atual soma PDFs e vídeos em “Materiais abertos” e soma pago/certificado em uma coluna de interesse. Não há colunas separadas para essas quatro contagens.

O planejamento também previa desconsiderar robôs conhecidos. Existem limites de requisição, cliques confiáveis no navegador, espera pela ativação de páginas em prerender e exclusão de prefetch no registro de interesses, mas não foi encontrado filtro específico de User-Agent/robôs na coleta de eventos. Essas proteções não comprovam tráfego livre de automação.

**Evidências:** agregações de `opens` e `interest_clicks` no [widget](../app/Filament/Widgets/CourseAnalytics.php), [coleta](../app/Http/Controllers/PublicTrackingController.php), [cliente](../resources/js/course-registration.js) e [registro de interesse](../app/Http/Controllers/PublicCourseController.php). Há detalhe de checkout por plano; esse recurso não está pendente.

**Trabalho restante:** confirmar o detalhamento por tipo e adaptar a tabela preservando filtros e escopo de escola; os eventos necessários já existem. Definir a filtragem de robôs conhecidos prevista no planejamento e cobrir os casos de tráfego especulativo/automatizado, sem afirmar que uma lista de agentes eliminaria toda automação.

### P06 — Anotação “Usar player do edux”

**Situação: referência a esclarecer.** Nota original preservada: “Usar player do edux”. Não foi encontrada integração identificada como Edux. A implementação atual usa YouTube com Plyr 3.7.8 via CDN e fallback nativo; Vimeo usa incorporação nativa.

**Evidências:** [provedores aceitos](../app/Services/VideoUrl.php), [template](../resources/views/public/lesson-player.blade.php), [melhoria YouTube](../resources/js/lesson-player.js).

**Trabalho restante:** fornecer a referência do player desejado e definir se a intenção é aparência, controles ou provedor. Não é possível afirmar que outro player atende à anotação nem definir a integração apenas pelo nome.

### P07 — Anotação “Banner principal mais compacto”

**Situação: atendimento não comprovado.** Nota original preservada: “Banner principal mais copactar para a lista de apostilas mostrar na primeira dobra”. O CSS atual já limita a capa a 224 px no celular/320 px em telas maiores e sobrepõe o card de título. Isso não garante primeira linha visível em todos os aparelhos, títulos ou avisos.

**Evidências:** [CSS do hero](../resources/css/app.css) e [composição](../resources/views/public/course.blade.php).

**Trabalho restante:** definir viewport/aparelhos de referência e conferir com título, descrição, captação e aviso de rastreamento reais. Ajustar a composição somente se a homologação demonstrar necessidade. Nenhum mockup ou teste de presença de HTML comprova a primeira dobra.

## 3. Configuração e homologação não comprovadas

Estes itens têm suporte no projeto ou procedimento descrito, mas não foram verificados nos ambientes correspondentes. Não são declarações de falha nem uma lista de recursos ausentes no código.

| Item | O que verificar antes da operação correspondente |
|---|---|
| Produção, domínio e versões | Commit/branch publicados, migrations aplicadas, HTTPS, `/up`, assets, limites e extensão GD/WebP; [deploy](operacao/deploy.md). |
| R2 por escola | Credenciais restritas, teste/salvamento, CORS, objetos legados, backup e leitura real. Trocar bucket não migra mídias. |
| Oferta e certificação | Preços, checkout, entrega, logo/capas/modelos, material, carga horária, instituição emissora e condições reais. Seeds/mockups não comprovam oferta válida. |
| Captação e avisos | Privacidade configurada, materiais reservados, estratégia de visibilidade e distinção entre consentimento de rastreamento e contato comercial. |
| Meta e UTMs | Pixel/token efetivos, worker, eventos de teste, recusa/aceite e compatibilidade do checkout real com query/fragmento/UTMs. A implementação não prova recebimento externo. |
| Filas e scheduler | Worker ativo, falhas de jobs acompanhadas e agendamento de limpeza em uma réplica. |
| Uploads e escala | Temporários do Livewire usam disco local efêmero; uma réplica não garante durabilidade e pode haver reenvio. Armazenamento temporário compartilhado e validação do fluxo são necessários antes de operar com várias réplicas. |
| Backup e recuperação | Banco, `APP_KEY` e objetos coerentes, restauração ensaiada; não reativar limpeza antiga que desconhece páginas visuais. |
| Dispositivos e acessibilidade | Android, iPhone, navegador WhatsApp, teclado, foco, contraste, zoom, gestos, formulários e barras; [matriz visual](produto/design-system.md#5-homologação-visual). |

## 4. Recursos que já existem

A descrição antiga de “adiados” no README estava desatualizada. Foram encontradas implementações para consentimento configurável, eventos internos deduplicados, UTMs, dashboard comercial de interesse, captação/leads, CSV, material reservado por cadastro e envio de Lead à API de Conversões. Também existem escolhas manuais de layouts, galeria de certificados, textos por curso, R2 por escola, importações revisadas e apostilas visuais. Consulte [produto](produto/especificacao.md) e [arquitetura](tecnico/arquitetura.md).

Esses achados significam presença no diretório de trabalho. Não significam que o código já tenha sido commitado, implantado, homologado ou aprovado por uma execução de testes nesta revisão.

## 5. Exclusões deliberadas

Permanecem fora do produto atual: área de aluno e matrículas, pagamentos/pedidos/carrinho, confirmação de compra e evento `Purchase`, entrega de conteúdo pago, emissão/validação de certificado, provas e progresso pedagógico em servidor, upgrades individuais, automação de WhatsApp, marketplace, afiliados, assinaturas SaaS, permissões granulares, construtor de páginas, scripts livres, importação Excel/IA/scraping e duplicação entre escolas.

Essas exclusões não devem virar tarefas de implementação apenas por aparecerem em um mockup ou numa especificação antiga. Cadastro de lead e liberação de material reservado já existem e não representam área de aluno nem liberação de uma compra.
