# Pendências, divergências e validações

**Revisão:** 12/12/2026. **Base:** arquivos locais, migrations, configuração, rotas e testes escritos. [Índice](README.md).

A revisão foi documental/estática. Não executou suítes, não verificou produção nem contas externas. “Implementado” significa presença no código local; não significa implantação ou homologação.

## 1. Pontos ainda não implementados

| ID | Item | Evidência e alcance |
|---|---|---|
| P03 | Retenção automática e gestão de exclusão de leads, interesses, eventos e tokens expirados | A agenda limpa objetos R2 e reconcilia Chait. Leads não tem exclusão administrativa ou revogação de token gratuito. Revogar matrícula e token de API já existe e é outra operação. |
| P04 | Experimentos A/B automáticos | Layouts manuais existem; não há sorteio, grupo persistente ou relatório de vencedor/receita por variante. |
| P05 | Detalhamento de métricas por tipo e filtro específico de robôs conhecidos | Dashboard agrega PDFs/vídeos e interesses; não foram localizados filtros específicos de bots na coleta. |
| P08 | Progresso sincronizado de apostilas e videoaulas | Nota atual em anot.md. Há última página local no leitor; não há conclusão/progresso pedagógico persistido no servidor ou retomada de vídeo sincronizada. |
| P09 | Confirmação financeira, reembolso/chargeback automático e atribuição de receita | API/webhooks concedem matrículas com dados mapeados. O fluxo legado do aluno não registra liquidação/receita. O licenciamento tem adaptador financeiro normalizado, com homologação de provedor real pendente. |
| P11 | Atualização dos textos legais padrão embutidos | SchoolLegalDocuments ainda contém a descrição de acesso pago externo e dados de captação, sem descrever integralmente conta, matrícula e emissão atuais. A revisão preservou esses textos por estarem em código. |
| P10 | Correção/segunda emissão excepcional e motivo de revogação | Emissão é única. O painel desativa/reativa, sem editar documento finalizado, cobrar correção ou exigir motivo. A proposta original previa revoked com motivo; o modelo atual usa disabled. |
| P12 | Propagação de atualizações de cursos para escolas parceiras | Pausada em 31/12/2026. Cada escola mantém a versão importada das aulas e apostilas. Novas importações usam a versão atual do catálogo. |

P03–P05 são pendências anteriores ainda aplicáveis. P08 vem das anotações atuais. P09 e parte de P10 descrevem limites de escopo e diferenças com planejamento; não são autorização para implementá-los.

### P03 — Retenção e gestão do ciclo de vida dos dados

[Agenda](../routes/console.php), [leads](../app/Filament/Resources/Leads/LeadResource.php) e [tokens](../app/Services/CourseAccess.php). Definir prazo, responsáveis e tratamento de backups/exportações antes de implementar limpeza ou exclusão. Não foi adotado prazo arbitrário.

### P04 — Experimentos A/B automáticos

[Renderização](../app/Http/Controllers/PublicCourseController.php) e [indicadores](../app/Filament/Widgets/CourseAnalytics.php). Definir divisão, persistência, duração e métrica. Escolha manual de layout não é experimento automático.

### P05 — Detalhamento e qualidade dos indicadores

[Widget](../app/Filament/Widgets/CourseAnalytics.php) e [coleta](../app/Http/Controllers/PublicTrackingController.php). Eventos por tipo existem, mas as colunas principais são agregadas. Proteções contra prefetch e limites de requisição não equivalem a um filtro de robôs conhecidos.

### P08 — Progresso das apostilas e videoaulas

[Anotações](anot.md), [leitor](../resources/js/image-reader.js) e [player](../resources/js/lesson-player.js). A retomada local de página existe. Definir se o pedido significa marcar conclusão, guardar posição de vídeo, mostrar percentual ou sincronizar entre aparelhos; esses comportamentos não têm implementação pedagógica encontrada.

### P09 — Pagamento e receita

[API](../app/Http/Controllers/ApiEnrollmentController.php), [webhook](../app/Http/Controllers/EnrollmentWebhookController.php) e [mapeamento](../app/Services/EnrollmentWebhookPayload.php). O webhook confia no evento destinado à matrícula e nos dados mapeados. Campos de plataforma não constituem integração financeira específica. Para a aquisição de créditos, a entrega local inclui pedidos, eventos autenticados, estornos e compensações. A integração real e a receita de venda ao aluno permanecem pendentes.

### P10 — Ciclo de vida do certificado

[Status](../app/Services/IssuedCertificateStatus.php), [listagem](../app/Filament/Resources/IssuedCertificates/IssuedCertificateResource.php) e [consulta pública](../app/Http/Controllers/CertificateVerificationController.php). A desativação é reversível e retorna 404 publicamente. Não há página “Revogado” com motivo auditado, edição posterior ou nova emissão. Isso difere das recomendações do anexo v4.1.

### P11 — Textos legais padrão embutidos

[SchoolLegalDocuments](../app/Services/SchoolLegalDocuments.php) ainda descreve a entrega paga como externa e usa a base anterior de captação. Atualizar os arquivos Markdown não altera o texto servido pela aplicação. A documentação atual descreve o produto; a revisão do texto padrão e dos documentos cadastrados por escola permanece separada, sem mudanças PHP nesta tarefa.

### P12 — Propagação de atualizações dos cursos

Definir quando e como oferecer às parceiras as edições, inclusões e retiradas de aulas e apostilas da escola oficial. Preparar arquivos compartilhados para novas importações não altera os cursos já importados. Antes de retomar a propagação, definir critérios de aprovação, conferir permissões e garantir histórico e reversão sem perda de acesso dos alunos. Ver [requisitos das escolas parceiras](EduFlow_PRD_Escolas_Parceiras_v1.0.md).

## 2. Pontos antigos resolvidos e diferenças atuais

| Referência | Situação encontrada |
|---|---|
| P01 — requisitos no card público | Implementado em certificate-card.blade.php, fora da distinção de layout. Retirado da lista de ausentes. |
| P02 — tela cheia do leitor | Botão e Escape estão ligados a toggleFullscreen. Retirado como ausência. |
| P02 — download/abertura alternativa | Continuam ausentes na apostila, com comportamento deliberado. Certificados emitidos têm download próprio. |
| Área de membros v4.0 | Implementados guard student, login/recuperação, Meus Cursos, união de direitos, matrícula manual/API e mídia paga. |
| Certificados v4.1 | Implementados conferência, alteração única do nome, CPF opcional, datas, PNG definitivo, QR e verificação. |
| Modelos universais | Implementados modelo escolar/personalizado, campos dinâmicos e programa. |
| SMTP / Chait | Implementados configuração, teste, envio em fila, diagnóstico e reenvio de acesso. |
| Webhooks / ofertas | Implementados múltiplos webhooks por escola, teste/mapeamento, várias ofertas e reprocessamento de pendências. |
| Upsell | Implementado antes do checkout; não é upgrade financeiro de matrícula. |
| Tema administrativo | Implementado no provider e CSS compartilhado. Homologação visual não comprovada. |
| PDF / PDF.js | Removidos do fluxo operacional. Tipo pdf/campos/trechos legados não comprovam leitor ativo. |

Diferenças explícitas dos anexos: a consulta real usa /verificar-certificado/{schoolId}/{token}; a matrícula de referência prioriza número de videoaulas elegíveis antes de antiguidade; há recurso global de certificados emitidos por escola; estados finais são issued/disabled; apresentação usa renderização compartilhada, embora campos B/C permaneçam.

## 3. Anotações e decisões que precisam ser esclarecidas

| Referência | Situação e próximo esclarecimento |
|---|---|
| P06 — “Usar player do edux” | Referência histórica preservada. Não há integração identificada como Edux; hoje há YouTube/Plyr e Vimeo. Identificar produto/controles pretendidos antes de definir trabalho. |
| P07 — banner compacto / primeira dobra | Intenção histórica sem viewport/critério de aceite. Conferir a apresentação atual em aparelhos de referência. |
| Setas de leitura | Nota atual pede melhorar o design. Botões de anterior/próxima já existem; falta critério visual, não a função. |
| Página de certificados | Nota atual pede melhorar a apresentação. Galeria, layouts e fluxo de emissão já existem; definir o ajuste desejado. |

As notas atuais permanecem em [anot.md](anot.md), sem inventar uma solução visual ou alterar interface nesta revisão.

## 4. Configuração e homologação ainda não comprovadas

| Item | Validação necessária |
|---|---|
| Produção | Commit publicado, migrations, HTTPS, APP_URL, /up, assets e recursos de runtime |
| R2 e acesso | Credenciais, objetos, URL pública/CORS, acesso pago por endpoint e exposição direta do bucket |
| SMTP / Chait | Envio e recebimento reais, fluxos, segredos, recuperação e estados de entrega |
| Idempotência Chait | Confirmar suporte do destino antes de ativar EDUFLOW_CHAIT_IDEMPOTENCY_CONFIRMED |
| Webhooks | Configurar origem para enviar somente eventos de concessão; testar repetição, múltiplas ofertas e processamento parcial |
| Certificados | GD com FreeType/WebP, arte e programa, nomes longos, memória, CPF, QR em tela/impressão e domínio permanente |
| Oferta e formação | Conferir preço, horas, entrega, instituição e adequação da emissão baseada em declaração |
| Fila e scheduler | Worker, falhas e agenda de limpeza/reconciliação ativos |
| Histórico Vite | Comando existe; o disco padrão vite-assets não está definido na configuração local. Não tratá-lo como fluxo pronto de deploy. |
| Uploads e escala | Temporários Livewire locais precisam ser considerados antes de múltiplas réplicas |
| Backup | Banco, APP_KEY, objetos .enc e demais mídias; testar restauração |
| Dispositivos | Android/iPhone/WhatsApp, teclado, foco, contraste, zoom, barras, login e downloads |

Esses itens têm implementação ou procedimento relacionado; ausência de homologação não significa recurso ausente.

## 5. Exclusões deliberadas

Continuam fora do escopo atual: gateway/carrinho/pedidos, hospedagem própria de vídeo, prova e aprovação pedagógica, certificado PDF/assinatura digital, emissão em lote, envio automático do certificado final, marketplace/afiliados, assinatura SaaS, permissões granulares, editor livre de páginas/scripts, importação Excel/IA/scraping e duplicação entre escolas.

Área de membros, matrículas, mídia paga, comunicação de acesso, upsell e emissão de certificados já não pertencem à lista de exclusões.


## Pendências do licenciamento (19/12/2026)

A implementação local está fechada por flags. A regressão de referência em SQLite isolado apresenta 24 casos preexistentes com falha ou erro, relacionados a variantes/apresentação, certificados e gestão de envio; consulte as evidências na [seção 08 do MVP](EduFlow_Licenciamento_MVP_v1.0.txt). O fluxo gratuito fictício e os cenários transacionais foram validados localmente. O adaptador financeiro implementa o formato normalizado do apêndice, mas a publicação dos pacotes pagos continua bloqueada até validação autêntica do provedor. A homologação dos serviços próprios das escolas, as combinações remanescentes da matriz e os ensaios em dispositivos reais permanecem pendentes antes da liberação piloto.
