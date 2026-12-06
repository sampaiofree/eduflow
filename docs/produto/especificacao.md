# Especificação atual do produto

**Revisão:** 30/11/2026. **Base:** implementação local. Consulte também [painel](painel-administrativo.md), [design system](design-system.md) e [pendências](../pendencias.md).

## 1. Objetivo e limites

O EduFlow é uma plataforma de páginas de conversão educacional multi-escola. O visitante chega por anúncio, WhatsApp ou link, explora materiais, pode cadastrar nome e WhatsApp para liberar materiais adicionais e encontra planos com compra externa.

Uma aplicação e um banco compartilham a estrutura; cada escola possui marca, administradores autorizados, cursos e prefixos próprios no bucket público central. Curso e produto são a mesma entidade. A CR Cursos é o piloto, sem fluxo exclusivo de produto.

| Implementado | Fora do produto atual |
|---|---|
| Painel administrativo com isolamento por escola | Área de aluno, matrícula e recuperação de conta de aluno |
| Materiais públicos, após cadastro e prévias pagas | Hospedagem ou liberação de conteúdo comprado |
| Apostilas PDF e visuais por imagens; vídeos incorporados | Hospedagem de vídeo, provas, atividades e gamificação |
| Captação, interesses por curso, listagem e CSV de leads | Automação de WhatsApp, marketplace e afiliados |
| Certificados como benefícios de planos | Emissão, validação ou verificação de conclusão |
| Planos, checkout externo, UTMs e métricas de interesse | Carrinho, pedidos, gateway, webhook de pagamento, upgrades |
| Layouts predefinidos por escola e curso | Construtor de páginas, CSS/JS livre, fontes por escola |

O acesso gratuito ou por cadastro não gera obrigação de compra. A aplicação não identifica compradores nem confirma receita. Retomar a última página de uma apostila no navegador não representa progresso pedagógico em servidor.

## 2. Jornada e níveis de acesso

```mermaid
flowchart TD
    A[Link do curso] --> B[Página publicada da escola]
    B --> C[Material público]
    B --> D[Material após cadastro]
    D --> E[Nome e WhatsApp]
    E --> F[Materiais adicionais liberados]
    B --> G[Conteúdo pago ou certificado]
    G --> H{Ofertas já visíveis?}
    H -->|Sim| I[Planos]
    H -->|Não| E
    F --> I
    I --> J[Botão do plano]
    J --> K[Checkout e entrega externos]
```

| Nível persistido | Antes do cadastro | Depois do cadastro |
|---|---|---|
| `public` | Leitor ou player disponível | Continua disponível |
| `registered` | Solicita cadastro quando a captação está ativa | Leitor ou player disponível |
| `paid` | Prévia; leva a Planos ou ao cadastro, conforme visibilidade das ofertas | Continua sendo prévia comercial; leva a Planos |

Sem captação ativa, materiais `registered` também ficam acessíveis. Ativar captação requer política de privacidade da escola e ao menos um material publicado com acesso após cadastro.

O curso pode mostrar ofertas somente após o cadastro (`after_register`) ou imediatamente (`immediate`, modo híbrido). No primeiro caso, preços, planos e checkout ficam indisponíveis para quem ainda não se cadastrou; certificados podem continuar como apresentação e seu CTA solicita cadastro. No híbrido, o visitante pode comprar sem cadastrar, enquanto os materiais reservados continuam protegidos.

O cadastro exige nome e WhatsApp válido. A autorização de contato comercial é opcional e começa desmarcada. O telefone normalizado identifica um lead por escola; interesses em outros cursos da mesma escola são associados ao lead. O navegador recebe um token de acesso, com validade de 365 dias, válido para a escola. Não há senha, conta de aluno ou sincronização automática entre aparelhos. Limpar cookies ou trocar de navegador pode exigir novo cadastro.

Evidências: [controle de acesso](../../app/Services/CourseAccess.php), [cadastro](../../app/Http/Controllers/PublicRegistrationController.php) e [testes de captação](../../tests/Feature/CourseCaptureTest.php).

## 3. Escolas, identidade e administração

Cada escola configura nome, slug único, logo, duas cores HEX, WhatsApp, status, dados legais, avisos, termos/privacidade, Pixel Meta, token de Conversões e opções de rastreamento. Escolas inativas não expõem seus cursos. O curso usa slug único dentro da escola e não pode ser transferido para outra escola após criado.

O superadministrador gerencia contas e vínculos; o administrador de escola opera apenas escolas autorizadas. Há um painel comum, seleção de contexto quando necessária, perfil administrativo e bloqueio de contas inativas. O último superadministrador ativo não pode ser desativado ou rebaixado. Não há permissões granulares, assinatura SaaS ou painéis independentes.

A identidade pública usa logo e cores da escola, com variantes predefinidas. O suporte usa o WhatsApp configurado. Cursos podem substituir layouts e Pixel herdados da escola. A precedência e a aplicação dos padrões estão no [painel](painel-administrativo.md).

## 4. Conteúdos e importação

Conteúdos possuem título, descrição opcional, tipo (`pdf` ou `video`), nível de acesso, status (`draft`/`published`), ordem e módulo opcional. O tipo `pdf` agrupa tanto arquivos PDF quanto apostilas visuais (`material_format=images`).

- PDFs e aulas têm módulos opcionais e independentes. Itens sem módulo aparecem antes dos grupos. Remover um módulo preserva seus conteúdos. A ordenação considera itens sem módulo, ordem dos módulos e itens de cada módulo.
- Importação de texto usa um título por linha e `# Nome` como início de módulo. Ignora linhas vazias, limpa marcadores simples, aponta duplicidades e cabeçalhos inválidos, permite revisão e confirmação. Reutiliza módulos compatíveis. Itens importados por texto começam pagos e em rascunho, sem mídia.
- Upload múltiplo aceita até 20 PDFs por lote, com títulos derivados dos nomes, revisão de módulo/acesso/ordem e tratamento individual de falhas. Os itens começam em rascunho; é possível repetir a tentativa sem duplicar os já gravados.
- O editor de apostila também aceita um PDF individual ou várias imagens ordenadas como páginas de um único material. Permite revisar, substituir, remover e ordenar páginas, inclusive por nome natural de arquivo. Trocas de formato preservam o endereço do conteúdo e exigem confirmação no editor.
- Imagens são convertidas para WebP com miniaturas. O limite é 120 páginas por material, 5 MiB por imagem, 8 milhões de pixels e dimensão máxima de 4096 px na validação de páginas. PDFs aceitam até 20 MiB; listas de texto, até 500 itens.
- Material publicado acessível exige mídia válida. Vídeos usam URLs HTTPS de YouTube ou Vimeo. Conteúdo pago não exige arquivo ou vídeo e não entrega mídia paga.

Evidências: [importação](../../app/Services/ContentImport.php), [páginas visuais](../../app/Services/MaterialPages.php), [limites](../../config/eduflow.php) e [testes de material visual](../../tests/Feature/VisualMaterialTest.php).

## 5. Certificados e planos

Certificado é um benefício; plano é a oferta vendável. O certificado tem título, horas positivas, descrição, requisitos, status, ordem e até seis imagens de modelo, com rótulos opcionais. Não tem preço, checkout ou documento emitido. Para publicar, exige imagens, requisitos e associação com plano ativo. Na página pública, perde visibilidade quando não possui plano ativo associado.

Um plano tem nome, subtítulo, preço em centavos, benefícios, certificados do mesmo curso, link HTTPS, texto de botão, informação de entrega, destaque, status e ordem. Plano ativo exige checkout e entrega preenchidos. Um plano pode incluir nenhum ou vários certificados; um certificado pode pertencer a vários planos. A certificação avulsa usa um plano comum, sem fluxo separado.

Os certificados associados aparecem automaticamente nos benefícios dos planos. Cards de certificado não apresentam preço; o CTA destaca as ofertas relacionadas sem ocultar as demais nem mudar a recomendação. Quando as ofertas dependem do cadastro, o CTA solicita o cadastro primeiro. Os requisitos estão cadastrados e validados, mas sua exibição pública está pendente: [P01](../pendencias.md#p01--requisitos-de-certificação-na-página-pública).

Recomendação e plano da barra são escolhas independentes, armazenadas no curso. A barra usa o plano escolhido se ativo ou o primeiro ativo na ordem; sem plano visível, não aparece. Mostra chamada configurável e preço exato, com botão para Planos. Não abre checkout diretamente e fica oculta na própria aba Planos. Quando há material reservado, visitante não cadastrado e nenhum plano visível, pode aparecer uma barra de cadastro.

Preços, benefícios e condições do EduFlow precisam corresponder ao checkout externo; alterar o cadastro não altera a plataforma de pagamento. A formação e a emissão são responsabilidades da escola/plataforma externa. Não anunciar reconhecimento, QR de validação, carga horária ou entrega sem comprovação.

### Piloto CR Cursos

O [seeder](../../database/seeders/PilotSchoolSeeder.php) cria a escola e o curso Auxiliar Administrativo em rascunho, sem conteúdo fictício publicado, sem senha e sem links de compra. Os planos ficam inativos:

| Plano inicial | Preço de referência | Benefícios cadastrados | Certificações |
|---|---:|---|---|
| Básico | R$ 9,90 | 10 videoaulas básicas | Nenhuma |
| Profissional | R$ 49,90 | Aulas básicas e avançadas | Auxiliar Administrativo, 40h |
| Completo | R$ 97,00 | Aulas básicas e avançadas; Informática | Auxiliar Administrativo, 40h; Informática, 200h |

Profissional é o recomendado e Básico o plano da barra. As 240h são duas formações, sem emissão de um terceiro certificado. Não há preço definido para uma quarta oferta de certificado avulso. Bônus antigos, carta de estágio e oferta de 210h não integram o piloto. Revise os valores e toda a entrega antes de ativar os planos; o seed não é comprovação comercial.

## 6. Página pública, leitores e publicação

As seções aparecem na ordem Apostilas, Aulas, Certificados e Planos, somente quando elegíveis. A entrada sem seção abre a primeira disponível. Não existe configuração manual de abas. Há variantes de inicial, planos e certificados; são escolhas manuais, sem distribuição A/B automática.

O leitor usa PDF.js para PDFs e imagens WebP para apostilas visuais. Os arquivos validados são públicos no CDN, inclusive em cursos em rascunho. Publicação e cadastro controlam a página e a disponibilidade do leitor no site. Há navegação por página, indicador de posição, retomada local por escola/curso/material/versão, zoom por gesto e estados de erro com nova tentativa, retorno e suporte. PDFs oferecem campo para ir a uma página; apostilas visuais também aceitam gesto horizontal de troca. Sem menu inferior nos leitores ou no player; a barra aplicável permanece. Download e tela cheia dos materiais têm divergências registradas em [P02](../pendencias.md#p02--controles-e-alternativa-de-leitura).

YouTube usa incorporação com melhoria via Plyr e retorno ao iframe nativo se o carregamento falhar; Vimeo usa incorporação nativa. O player mostra as demais aulas e identifica a atual. O provedor de vídeo controla sua própria tela cheia.

A publicação exige escola ativa, R2 configurado, conteúdo publicado ou plano ativo, mídias válidas, consistência de associações e revisão comercial de cópias. Conteúdo pago publicado exige plano ativo. Um curso exclusivamente gratuito ou somente com planos é permitido; não é necessário preencher todas as seções.

A prévia é autenticada, permite comparar layouts e simular antes/depois do cadastro. Não dispara rastreamento de produção nem permite compra. A duplicação fica na mesma escola, cria rascunho e novo slug, copia arquivos e relações e exige revisão comercial; não clona métricas, leads ou o token Meta do curso. Despublicar/arquivar retira as páginas e novos acessos às mídias; arquivos já recebidos pelo navegador não podem ser recolhidos.

## 7. Rastreamento e indicadores

Há aviso informativo configurável e opção de exigir aceite. Quando o aceite é obrigatório, rastreamento interno e Meta aguardam autorização; recusa mantém os materiais e a compra utilizáveis. Sem essa exigência, o rastreamento pode estar autorizado desde a entrada. A escolha é por escola, em cookie de 365 dias; a configuração precisa corresponder à operação real de privacidade.

| Canal | Comportamento atual |
|---|---|
| Eventos internos | `page_view`, `pdf_open`, `video_open`, `premium_click`, `certificate_click`, `plans_view`, `checkout_click`, `registration_open`; `registration_success` registrado no servidor. |
| Pixel Meta | `PageView`, `ViewContent` na página do curso e `InitiateCheckout` no CTA real do plano; usa somente o Pixel efetivo, respeitando a preferência. |
| API de Conversões | Job de `Lead` para lead novo, com Pixel e token efetivos configurados e rastreamento permitido. Não envia nome ou WhatsApp. |
| UTMs | Cinco chaves permitidas, preservadas na navegação e encaminhadas ao checkout quando autorizado. Parâmetros já cadastrados no checkout prevalecem; query e fragmento são preservados. |
| Dashboard | Contagens operacionais, visitas, sessões observadas, materiais abertos, interesse pago/certificado, Planos, leads, interesses, saídas e taxas; filtros e detalhe por plano. |

Reenvios com o mesmo identificador de evento são deduplicados por escola. Sessões observadas não são pessoas únicas. Consentimento, bloqueadores e JavaScript indisponível reduzem cobertura. A taxa de saída usa sessões com visita e checkout no mesmo recorte; a de captação usa sessões elegíveis com cadastro. Sem denominador, exibe traço. Cliques nunca representam compra confirmada. A coleta não tem filtro específico de robôs conhecidos; o detalhamento e a qualidade dos indicadores estão registrados em [pendências](../pendencias.md).

Não há evento `Purchase`, atribuição de receita, taxa de vendas ou teste A/B com vencedor calculado. Retenção e limpeza dos dados de rastreamento estão em [pendências](../pendencias.md).

## 8. Cenários de aceite e evidências

Esta matriz consolida os critérios públicos T01–T33 das especificações anteriores, atualizando os cenários de cadastro e leitura. Referências indicam testes escritos; homologação externa continua separada.

| Cenários | Evidência ou verificação |
|---|---|
| Marcas distintas, isolamento e IDs de outra escola (T01–T02) | [Administração](../../tests/Feature/AdministrationTest.php), [arquivos](../../tests/Feature/FileOperationsTest.php) e [storage](../../tests/Feature/SchoolStorageTest.php). |
| Primeira aba, seções ausentes, curso somente com plano ou gratuito (T03–T06) | [Página pública](../../tests/Feature/PublicCourseTest.php), [integridade](../../tests/Feature/CourseIntegrityTest.php); cadastro pode ser solicitado conforme estratégia. |
| Leitura, retomada, substituição e falhas (T07–T09) | [PDF](../../tests/JavaScript/pdf-reader.test.mjs), [imagens](../../tests/JavaScript/image-reader.test.mjs), [material visual](../../tests/Feature/VisualMaterialTest.php); controles divergentes em P02. |
| Bloqueios, módulos, importação, uploads e ordenação (T10–T16) | [Captação](../../tests/Feature/CourseCaptureTest.php), [importação](../../tests/Feature/ContentImportTest.php), [ações administrativas](../../tests/Feature/AdministrativeActionsTest.php). |
| Certificados, associações, órfãos e oferta avulsa (T17–T20) | [Certificados](../../tests/Feature/CertificateFlowTest.php); exibição dos requisitos pendente em P01. |
| Ordem, recomendado e barra (T21–T24) | [Integridade](../../tests/Feature/CourseIntegrityTest.php) e [apresentação](../../tests/Feature/CoursePresentationTest.php). |
| Checkout, Pixel, consentimento e UTMs (T25–T29) | [Captação](../../tests/Feature/CourseCaptureTest.php), [Pixel](../../tests/JavaScript/meta-pixel.test.mjs); validar provedores reais antes das campanhas. |
| Rascunho, prévia e duplicação (T30–T31) | [Página pública](../../tests/Feature/PublicCourseTest.php), [integridade](../../tests/Feature/CourseIntegrityTest.php). |
| Android, iPhone, WhatsApp e coerência da oferta (T32–T33) | Homologação manual; não comprovada nesta revisão. |
