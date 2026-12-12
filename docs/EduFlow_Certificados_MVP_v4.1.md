# EduFlow — Emissão de certificados

> **Revisão de implementação — 12/12/2026: Emissão implementada.** Há conferência, alteração única de nome, CPF opcional criptografado, datas, prévia, emissão definitiva PNG, download, QR, verificação e modelos padrão da escola/personalizados.
>
> Diferenças atuais: estados draft/issued/disabled; desativação reversível sem motivo obrigatório e consulta pública 404; rota /verificar-certificado/{schoolId}/{token}; matrícula de referência prioriza mais videoaulas elegíveis e depois antiguidade/ID; há listagem administrativa de emitidos. A proposta de revoked com motivo/página pública não foi implementada dessa forma. Os demais detalhes propositivos abaixo são planejamento preservado. Consulte a [especificação atual](produto/especificacao.md), o [painel](produto/painel-administrativo.md), a [arquitetura](tecnico/arquitetura.md) e as [pendências](pendencias.md). Esta revisão é estática, sem execução de testes ou validação de produção.

## Planejamento original preservado

## Anexo funcional e técnico v4.1 | MVP

**Data:** 08/12/2026  
**Projeto piloto:** CR Cursos  
**Destinatário:** desenvolvedor responsável pelo EduFlow  
**Base:** Área de Membros MVP v4.0, especificação v3.0, anexo administrativo v3.1, Design System v1.0 e decisões de planejamento de certificados.  
**Status:** especificação funcional consolidada; recomendações técnicas e pendências explicitadas. Não representa código implementado ou homologado.

## 1. Objetivo e controle de escopo

Acrescentar emissão de certificados em imagem, com liberação imediata após matrícula paga, reaproveitando o cadastro de certificados, os vínculos com planos e a aba Certificados existente. Não construir uma aplicação separada, um editor gráfico genérico ou um sistema de avaliação.

Este anexo complementa a v4.0 e substitui somente as regras anteriores que excluíam emissão e verificação de certificados. As regras de autenticação, matrícula manual/API, multi-escola, planos, acesso a conteúdo e captação permanecem. A v4.0 continua sendo pré-requisito; a existência da sua documentação não significa que as funcionalidades já estejam implementadas.

**Entregar:** imagens base de frente e verso, mapeamento visual de campos, prévia para conferência pelo aluno, alteração única de nome, CPF opcional, datas editáveis antes da emissão, geração definitiva em imagem, visualização/download posterior e verificação pública por link/QR Code.

**Fora do MVP:** PDF, assinatura digital, progresso, controle de aulas concluídas, avaliação, prova, aprovação pedagógica automática, emissão em lote, checkout próprio de segunda via, cobrança automática de correção, editor de design avançado, envio automático do certificado por e-mail/WhatsApp e botão de suporte WhatsApp. As integrações de matrícula e comunicação da v4.0 permanecem independentes.

## 2. Reaproveitamento do projeto

| Componente | Uso no MVP |
|---|---|
| `certificates` | Cadastro existente do certificado, título, carga horária, requisitos, imagens demonstrativas e status; acrescentar configurações de emissão |
| `certificate_plan` | Relação existente muitos-para-muitos entre certificados e planos; continua como fonte de direito |
| `plans` | Planos e checkouts já cadastrados; sem novo produto obrigatório |
| `leads` | Identidade do aluno, conforme v4.0; não criar cadastro paralelo |
| `enrollments` | Matrículas previstas na v4.0; concessão e revogação de acesso |
| `CourseData`, `PublicCourseController`, views existentes | Reaproveitar dados e componentes da aba Certificados; distinguir visitante e aluno autenticado |
| `CourseRecordWriter`, `CoursePublishing`, `CourseDuplication` | Adaptar cadastro, validação, duplicação e publicação quando necessário |
| `SchoolStorage`, `CourseFiles`, `PublicAssetController` | Reaproveitar infraestrutura de mídia com proteção efetiva de modelos de emissão e documentos pessoais |
| Filament / recurso Cursos | Acrescentar bloco de configuração ao formulário atual de certificado |

Na inspeção anterior do repositório `sampaiofree/eduflow` (branch `main`), foram identificados `Certificate`, `Plan::certificates()`, `CourseData`, as rotas de assets e o armazenamento R2 configurável por escola. O caminho de listagem atual filtra certificados associados a planos ativos; a visualização de aluno precisará contemplar também direitos adquiridos de planos que deixaram de ser vendidos, conforme a v4.0. Não há garantia de que todos os nomes/arquivos continuam idênticos após alterações posteriores.

## 3. Direito à emissão

### 3.1 Regra central

Um aluno pode emitir um certificado quando:

1. Tem sessão autenticada de aluno, da mesma escola, com troca de senha inicial concluída conforme v4.0.
2. Possui matrícula ativa no curso, em pelo menos um plano associado ao certificado em `certificate_plan`.
3. O certificado pertence ao curso/escola e está publicado e habilitado para emissão.
4. O modelo de emissão está completo e válido.
5. Ainda não existe emissão definitiva daquele certificado para aquele aluno.

Não exigir aula concluída, progresso, prova, prazo de espera ou outra regra pedagógica automatizada. A disponibilidade para emissão é imediata após a matrícula válida, mas a emissão é iniciada pelo aluno, nunca automaticamente no recebimento da compra.

A autorização deve ser centralizada em serviço de domínio reutilizável, integrado à lógica de direitos da v4.0. Token de captação gratuita, cookie de visitante, ID fornecido pelo frontend ou mera visualização da aba não concedem direito de emissão. Todas as operações verificam escola, curso, aluno e certificado no servidor.

### 3.2 Múltiplos planos e certificados

- Um plano pode incluir vários certificados; um certificado pode pertencer a vários planos, como hoje.
- Os direitos são a união de todas as matrículas ativas, sem hierarquia ou comparação de preço.
- Se duas matrículas dão direito ao mesmo certificado, o aluno pode emitir somente um documento definitivo desse certificado.
- Inativar comercialmente um plano não retira direitos já adquiridos por matrículas ainda ativas (regra proposta na v4.0). Não exigir `plans.status = active` para reconhecer direito já adquirido.
- Reembolso/revogação antes da emissão impede emitir quando não restar outra matrícula ativa que conceda aquele certificado. Regras de documentos já emitidos: seção 8.

## 4. Administração: configuração no certificado existente

Dentro do editor de curso, na seção Certificados, manter todos os campos e imagens demonstrativas atuais. Acrescentar um bloco **Emissão do certificado**.

| Campo | Comportamento |
|---|---|
| Habilitar emissão | Toggle, desativado por padrão em certificados existentes |
| Imagem base da frente | Obrigatória para emissão; arte final sem dados pessoais reais |
| Imagem base do verso | Opcional tecnicamente; obrigatória na operação se o certificado anunciado tiver verso |
| Mapear campos | Editor visual simples sobre a frente/verso |
| Prévia de teste | Renderiza com nome, CPF e datas fictícios, sem emitir documento nem criar link válido |

A imagem demonstrativa existente continua pública e independente das imagens base. Não substituir automaticamente o modelo demonstrativo pelo template limpo ou por um certificado real de aluno.

O administrador prepara a arte em ferramenta externa, incluindo identidade visual, textos fixos, títulos, carga horária, assinaturas institucionais quando aplicáveis e demais elementos estáticos. O EduFlow apenas posiciona dados variáveis e QR Code. Não criar editor de textos ricos, fontes enviadas pelo usuário, camadas gráficas livres ou elementos arbitrários.

### 4.1 Editor mínimo de mapeamento

Na própria edição do certificado, mostrar a imagem da frente ou verso, em escala responsiva. O administrador escolhe um dos campos disponíveis e marca sua posição na imagem. Permitir reposicionar e ajustar tamanho por controles simples; arrastar é opcional, não requisito de um editor avançado.

Campos disponíveis:

| Campo | Obrigatoriedade |
|---|---|
| Nome do aluno (`student_name`) | Obrigatório |
| CPF (`cpf`) | Obrigatório mapear para que a opção de inclusão esteja disponível; texto só aparece se selecionado pelo aluno |
| Data de início (`start_date`) | Obrigatório |
| Data de conclusão (`completion_date`) | Obrigatório |
| QR Code (`qr_code`) | Obrigatório na frente |

Textos fixos ficam na arte. Para o CPF opcional, não deixar um rótulo fixo vazio na imagem: o renderizador escreve, por exemplo, `CPF: 000.000.000-00` somente quando o campo estiver selecionado. Para datas, o rótulo pode estar na arte ou ser incluído pelo renderizador, desde que não se repita. Não adicionar editor de conteúdo variável genérico neste MVP.

Cada texto tem página, posição, largura disponível, tamanho de fonte, alinhamento e cor (cor única padrão é aceitável para reduzir escopo). QR tem posição e tamanho quadrado. Proposta: fonte fixa fornecida pela aplicação, com suporte a acentos, sem upload de fontes; permitir ajuste de tamanho, alinhamento e cor apenas se necessário para legibilidade. Texto longo deve reduzir fonte até um mínimo legível ou bloquear a emissão com mensagem clara; nunca cortar nome silenciosamente.

Utilizar coordenadas relativas à imagem original, não à tela. Uma implementação simples usa posições normalizadas de 0 a 1 e tamanho de fonte proporcional à largura original. O ponto `(x,y)` representa o canto superior esquerdo da região. O QR deve preservar proporção quadrada e margem silenciosa, sem distorção. Exemplo ilustrativo de `layout_map`:

```json
{
  "student_name": {"page":"front","x":0.12,"y":0.42,"width":0.76,"font_ratio":0.028,"align":"center","color":"#172033"},
  "cpf": {"page":"front","x":0.12,"y":0.52,"width":0.76,"font_ratio":0.014,"align":"center","color":"#172033"},
  "start_date": {"page":"back","x":0.12,"y":0.74,"width":0.30,"font_ratio":0.014,"align":"left","color":"#172033"},
  "completion_date": {"page":"back","x":0.55,"y":0.74,"width":0.30,"font_ratio":0.014,"align":"left","color":"#172033"},
  "qr_code": {"page":"front","x":0.82,"y":0.68,"size":0.10}
}
```

Neste exemplo, `font_ratio` e `size` são relativos à largura original da página; a altura física do QR deve ser igual à largura em pixels. O exemplo pressupõe verso. Se não houver verso, mapear todos os campos na frente. As coordenadas são ilustrativas e não um modelo de arte aprovado.

Validar limites da imagem, campos obrigatórios, referências a página existente, tamanhos, cores, formatos e legibilidade antes de habilitar emissão. Ao trocar a imagem base, exigir revisão do mapa; não presumir compatibilidade de proporção/posições. Usar o mesmo renderizador para a prévia administrativa e a emissão definitiva. QR de teste deve ser claramente fictício e não apontar para documento válido.

## 5. Experiência do aluno

### 5.1 Aba Certificados existente

Reutilizar layout e cards atuais. A aba continua existindo para visitantes e alunos, com modelos comerciais e certificações de outros planos visíveis.

| Estado | Ação do card |
|---|---|
| Visitante ou lead gratuito | Comportamento comercial existente: Quero meu certificado / Ver planos |
| Aluno sem direito a determinado certificado | Cadeado ou indicação Disponível em outro plano; Ver planos com planos correspondentes destacados |
| Aluno com direito e configuração de emissão válida | **Gerar certificado** |
| Aluno com direito, configuração ausente ou indisponível | Informar indisponibilidade temporária; não incentivar recompra do plano adquirido |
| Aluno com certificado já emitido | **Visualizar certificado**, baixar frente/verso e copiar link de verificação |

Manter aba Planos conforme v4.0 e checkouts atuais. Não alterar a barra comercial de aluno nem adicionar oferta fixa de certificado. Certificados sem direito mas sem plano ativo comprável não devem ter CTA de compra sem destino válido.

### 5.2 View de conferência

Ao clicar em Gerar certificado, abrir uma view simples integrada ao ambiente de estudos. O clique inicial abre a conferência; não gera o documento definitivo.

Composição de referência, sem necessidade de novo design system:

```text
← Certificados
Gerar certificado
[Prévia da frente do certificado]
[Prévia do verso, quando houver]

Nome: Maria Silva       [Alterar nome]
[ ] Mostrar CPF no certificado
    CPF: [000.000.000-00] (somente se marcado)
Data de início:      [dd/mm/aaaa]
Data de conclusão:   [dd/mm/aaaa]

Confira os dados. Após a emissão, não será possível
alterar os dados ou gerar novamente este certificado.
[ ] Confirmo os dados e as informações declaradas.
[Gerar meu certificado]
```

A prévia deve refletir os dados informados (sob demanda ou ao confirmar alterações). Usar marca visível **PRÉVIA — SEM VALIDADE** e não disponibilizar QR verificável antes da emissão. Não entregar template limpo ao aluno por URL pública. O servidor renderiza a prévia com a mesma lógica do resultado definitivo; a interface pode solicitar atualização sem montar editor próprio. Não armazenar uma imagem definitiva para cada alteração de formulário.

### 5.3 Nome: alteração única

- Preencher inicialmente com `leads.name`.
- A ação Alterar nome abre aviso e exige checkbox de ciência antes de permitir confirmar o novo nome.
- Sugestão de texto: **“O nome deste certificado pode ser alterado apenas uma vez. Confira a grafia antes de salvar. Se for necessária uma nova emissão para correção, o valor de referência será o do plano adquirido: R$ X.”**
- Exibir valor real do plano que concede o certificado, quando determinável, e explicar que a correção/reemissão adicional não está disponível automaticamente nesta versão. Não oferecer botão de pagamento que não entregue a reemissão.
- A alteração é específica deste certificado e não modifica `leads.name` nem outros certificados. O aluno deve informar seu próprio nome correto; não permitir transferência do certificado a terceiros.
- A alteração só é consumida ao confirmar e salvar um nome efetivamente diferente, normalizando espaços. Abrir aviso, cancelar ou salvar sem mudança não consome a oportunidade.
- Persistir a alteração no servidor e marcar `name_changed_once = true`; recarregar página, trocar navegador ou manipular requisição não pode liberar uma segunda alteração.
- Depois de emitir, o nome fica definitivamente bloqueado mesmo se a oportunidade de alteração ainda não tiver sido usada.

**Proposta para o aviso de preço:** usar o preço cadastrado do plano associado à matrícula de referência. A v4.0 não guarda valor efetivamente pago; portanto não apresentar o preço atual como preço histórico da compra. Se houver vários planos elegíveis, usar o da matrícula escolhida pela regra da seção 6.2. Não implementar cobrança, recompra ou nova emissão automática. A política comercial de correção, inclusive situações de erro da escola/sistema, precisa de validação antes de produção; não prometer que qualquer erro só pode ser resolvido mediante pagamento.

### 5.4 CPF opcional

Checkbox **Mostrar CPF no certificado**, desmarcado por padrão. Quando marcado, mostrar campo para informar CPF; se já houver CPF salvo no rascunho do próprio certificado, preencher. Não presumir que `leads` já armazena CPF, nem criar campo global obrigatório no cadastro de leads. Se a opção for desmarcada, não renderizar o CPF nem persistir o valor desnecessariamente.

Validar formato, dígitos verificadores e rejeitar sequências repetidas; guardar normalizado e formatar apenas na exibição. A validação matemática não comprova identidade ou titularidade. Criptografar CPF persistido, ocultar de serialização e logs. CPF não será exibido na página pública de verificação. O aluno pode editar CPF enquanto não emitir; após emissão, fica imutável no documento.

### 5.5 Datas

- Data de início: preencher com a data da matrícula de referência.
- Data de conclusão: preencher com a data corrente ao abrir a conferência (fuso da operação); a data real de emissão é registrada separadamente pelo servidor.
- Ambos os campos são editáveis e podem ser salvos antes da emissão. Não sobrescrever escolhas salvas ao reabrir a view. Se não houve escolha explícita de data de conclusão, atualizar o default no momento da emissão ou solicitar confirmação caso o dia tenha mudado.
- Proposta técnica: validar datas reais, início menor ou igual à conclusão e conclusão não posterior à data corrente. Não limitar automaticamente datas a um intervalo calculado por carga horária, nem introduzir controle de aulas. Datas anteriores à matrícula só podem representar estudo realmente iniciado anteriormente, e não uma informação inventada.

**Limite de validade pedagógica:** o sistema não comprova conclusão, frequência, carga horária cursada ou desempenho. O aluno deve confirmar que as datas e a conclusão declaradas correspondem à realidade. O QR comprova registro de emissão, não comprova estudo. A escola precisa validar se a emissão imediata e autodeclarada é compatível com os requisitos divulgados e com a natureza de cada certificado. Se a formação exigir comprovação de conclusão que o MVP não oferece, não habilitar essa emissão como certificado de conclusão; usar uma declaração adequada ao que realmente foi entregue, ou manter emissão desativada até atender os requisitos. Não modificar carga horária nem declarações do modelo para simular uma formação não realizada.

## 6. Banco de dados e imutabilidade

Adicionar apenas **uma tabela de negócio** à v4.0: `issued_certificates`. Com a v4.0, serão três novas tabelas de negócio no total: `enrollments`, `content_plan` e `issued_certificates`. Manter nomes em inglês. Não criar tabelas separadas para layouts, CPF, rascunhos, QR Codes ou verificações.

### 6.1 Alterações em `certificates`

| Campo | Regra |
|---|---|
| `issue_enabled` | Boolean, default false |
| `template_front_path` | Caminho privado, nullable em certificados sem emissão |
| `template_back_path` | Caminho privado, nullable |
| `layout_map` | JSON nullable com posições e opções permitidas |

Preservar `model_image_path`, `model_images` e campos demonstrativos existentes conforme schema real. Acrescentar migrations novas; não editar migrations antigas executadas. Não habilitar certificados legados automaticamente.

### 6.2 `issued_certificates`

A mesma tabela guarda o rascunho de conferência e o documento definitivo. Isso permite persistir a alteração única do nome sem criar outra entidade.

| Campo | Regra |
|---|---|
| `id` | PK |
| `school_id`, `course_id`, `certificate_id`, `lead_id` | FKs, mesmo escopo; identidade do documento |
| `enrollment_id`, `plan_id` | FKs da matrícula/plano de referência; fixar na emissão |
| `status` | `draft`, `issued`, `revoked` (revogação administrativa mínima proposta) |
| `student_name` | Nome para conferência e posterior snapshot definitivo |
| `name_changed_once` | Boolean default false; irreversível pelo aluno |
| `show_cpf` | Boolean default false |
| `cpf` | Nullable; criptografado; somente se selecionado |
| `start_date`, `completion_date` | Datas locais; obrigatórias na emissão |
| `school_name_snapshot`, `certificate_title_snapshot`, `course_title_snapshot`, `hours_snapshot` | Dados da emissão, para que mudanças futuras no cadastro não alterem o documento/verificação |
| `verification_token` | Token aleatório de alta entropia, único, nullable no rascunho; somente criado para emissão válida |
| `front_image_path`, `back_image_path` | Caminhos privados de imagens definitivas; verso nullable |
| `issued_at` | Timestamp real de emissão, UTC; nullable no rascunho |
| `revoked_at`, `revocation_reason` | Nullable; motivo interno, sem exibição pública detalhada |
| `created_at`, `updated_at` | Timestamps |

`unique(certificate_id, lead_id)` impede múltiplos rascunhos/documentos para o mesmo certificado e aluno. Índices por escola, aluno, curso e status; índice único do token de verificação. FKs e validação de integridade entre escola/curso/plano/matrícula. Não permitir exclusão em cascata que destrua inadvertidamente o registro de autenticidade; revisar exclusão de leads, planos, cursos e certificados com documentos emitidos. Tratamento de retenção e solicitações de privacidade precisa de procedimento controlado.

**Matrícula de referência (proposta):** selecionar a matrícula ativa mais antiga que efetivamente concede o certificado, com desempate por ID. Usar sua data como default inicial e seu plano no aviso de preço. Se a referência for revogada antes da emissão mas outro direito permanecer, revalidar e atualizar referência, preservando dados já declarados pelo aluno. Se não houver direito, bloquear emissão. Guardar referência e snapshots definitivos na emissão; não recalcular documentos já emitidos.

Não criar código de verificação separado se o próprio token público puder funcionar como identificador. Não usar ID sequencial como segredo de verificação. Não guardar imagem em base64 no banco.

### 6.3 Máquina de estados mínima

```mermaid
stateDiagram-v2
    [*] --> draft: Abrir conferência com direito
    draft --> draft: Confirmar nome uma vez / CPF / datas
    draft --> issued: Confirmar e emitir com sucesso
    issued --> revoked: Revogação administrativa justificada
```

Rascunho não é certificado válido. O estado `issued` é definitivo: aluno não altera dados, não substitui imagens, não volta a `draft` e não gera novamente. `revoked` não reabre emissão automática. Segunda via significa baixar o mesmo documento, não gerar outro. Uma compra repetida do mesmo plano não desfaz a unicidade. Correção ou nova emissão excepcional fica para procedimento administrativo futuro, sem alterar silenciosamente o documento original.

## 7. Geração e armazenamento

### 7.1 Serviço único

Proposta de serviço `CertificateIssuer`, com funções de validação, conferência, alteração de nome, renderização de prévia, emissão e recuperação do documento. Reaproveitar a stack Laravel e a biblioteca/driver de imagem já compatível com o projeto; se a biblioteca atual não renderizar textos, avaliar GD/Imagick ou Intervention Image. Selecionar biblioteca local de QR Code compatível. Não usar gerador externo que receba nome, CPF ou imagem do certificado.

- Preferir PNG de boa resolução para manter texto e QR nítidos. Aceitar imagens base PNG/JPEG, com validação de MIME real, dimensão e tamanho. Referência de qualidade para A4 horizontal: aproximadamente 3508 × 2480 pixels a 300 ppi; a resolução não é requisito rígido de formato se o template real for outro. Evitar ampliação artificial de baixa resolução.
- Aplicar orientação correta, preservar proporção, escrever nome, CPF quando marcado, datas e QR nos locais mapeados. O QR da frente deve apontar para URL HTTPS canônica da verificação pública.
- Usar mesma composição na frente/verso da prévia e emissão. Testar nomes longos, caracteres acentuados, datas, contraste e leitura do QR no celular e em impressão.
- Arquivos finais são imutáveis. Guardar imagens prontas em storage, não recriar a partir de modelo vigente cada vez que o aluno baixa.

### 7.2 Emissão definitiva e concorrência

1. Receber POST autenticado com CSRF e confirmação explícita; validar todos os dados novamente.
2. Obter lock exclusivo para o par certificado/aluno, revalidar direitos, estado e layout. Não confiar em dados enviados pelo browser sobre o plano, nome já alterado, status, caminhos ou token.
3. Reservar token seguro, preparar snapshots e renderizar as imagens em caminhos privados temporários/únicos. Não publicar link válido antecipadamente.
4. Somente após confirmar gravação de todos os arquivos necessários, persistir caminhos, snapshots, token, datas e `issued_at`, mudando status para `issued` em operação consistente.
5. Retornar visualização do certificado emitido. Em caso de requisição repetida ou concorrente, retornar o documento já emitido sem gerar outro.

A gravação em R2 e a transação SQL não são atomicamente coordenadas. Usar tratamento de falhas, limpeza de arquivos órfãos e lock/controle de concorrência. Se qualquer arquivo falhar, não marcar emitido nem tornar token válido; preservar dados de conferência e permitir tentativa segura. Evitar bloqueios SQL longos sem avaliar custos; uma solução com lock por emissão e commit final deve impedir alteração concorrente do rascunho e revogação indevida durante a geração. Não criar pipeline assíncrono complexo se geração síncrona cumprir tempo e memória da infraestrutura; medir antes de decidir.

### 7.3 Privacidade de armazenamento

Modelos base e documentos emitidos ficam em armazenamento efetivamente privado por escola. Reaproveitar a solução de mídia privada da v4.0. A existência de `public_url` no R2 torna insuficiente apenas mudar prefixo ou esconder a URL no HTML. Verificar bucket/política efetiva, inclusive acesso direto anônimo e cache/CDN. Entregar imagens definitivas por endpoint autenticado com autorização de propriedade ou URL temporária privada após essa autorização; evitar cache público. A página pública de verificação não deve disponibilizar arquivos completos com CPF nem imagens de template.

## 8. Verificação pública e revogação

Criar uma rota pública única por certificado emitido, sem login. Exemplo: `/{school}/verificar-certificado/{token}`. O QR impresso na frente contém exatamente essa URL; definir domínio estável para que links antigos continuem funcionando. Token aleatório criptograficamente seguro (proposta: 32 bytes aleatórios codificados em base64url/hex), não enumerável e único. A rota consulta o token e o escopo correto, não exige que o curso continue sendo vendido.

Página simples, com identidade da escola e dados armazenados na emissão:

| Informação | Exibição |
|---|---|
| Status | Certificado registrado pela escola / Revogado |
| Escola emissora | Snapshot |
| Nome do titular | Nome definitivo |
| Certificado e curso | Snapshots |
| Carga horária declarada no documento | Snapshot, sem inferir horas efetivamente estudadas |
| Datas de início e conclusão | Conforme declaração registrada na emissão |
| Data de emissão | Timestamp real, apresentado em data local |
| Identificador público | Token/código do registro |

Não mostrar CPF, WhatsApp, e-mail, senha, dados de pagamento ou motivo interno de revogação. Não criar busca pública por CPF/nome nem lista pública de certificados. Usar `noindex`, rate limiting e proteção contra cache compartilhado indevido; `noindex` não torna o link privado. Informar ao aluno antes da emissão que qualquer pessoa com o link poderá ver nome e dados de certificação. A verificação confirma a correspondência com o registro da escola, não é assinatura digital, reconhecimento oficial nem prova independente de identidade/conclusão. Token inexistente, rascunho ou escola incompatível: não encontrado, sem vazamento de dados.

**Proposta de regra de ciclo de vida, não decisão comercial final:** revogar matrícula impede novas emissões sem outro direito ativo, mas não apaga nem invalida automaticamente um certificado já emitido. A escola pode revogar um documento específico por ação administrativa simples, com motivo e registro de auditoria. O QR permanece consultável, indicando Revogado; o aluno não pode gerar outro nem baixar como válido pela área de membros. Uma cópia já baixada não pode ser retirada do dispositivo. Não tornar verificação dependente do status comercial do plano/curso. Se a escola for encerrada/desativada, a página não deve apresentar um documento como válido sem política institucional definida; preservar histórico e oferecer estado não verificável se necessário. Política de reembolso, revogação e retenção precisa ser aprovada antes da operação.

## 9. Rotas indicativas e interface administrativa

Aproveitar guard e rotas de membros da v4.0. Nomes adaptáveis; evitar colisão com rotas públicas genéricas `/{school}/{course}/{tab?}/{content?}` e reservar prefixos apropriados.

```text
GET   /{school}/meus-cursos/{course}/certificados/{certificate}/conferir
POST  /{school}/meus-cursos/{course}/certificados/{certificate}/alterar-nome
POST  /{school}/meus-cursos/{course}/certificados/{certificate}/conferencia
POST  /{school}/meus-cursos/{course}/certificados/{certificate}/emitir
GET   /{school}/meus-certificados/{issuedCertificate}
GET   /{school}/meus-certificados/{issuedCertificate}/download/{side}
GET   /{school}/verificar-certificado/{token}
```

A rota de conferência pode criar/atualizar rascunho por POST separado ou no primeiro salvamento; evitar alterações de estado em GET. Prévia pode ser gerada sob demanda pelo endpoint de conferência ou ação específica, sempre autenticada. Downloads aceitam apenas `front` ou `back`, verificando propriedade e estado. Para visualização/download de emissão já válida, não exigir nova compra nem matrícula ativa, conforme política proposta na seção 8; exigir autenticação e escola correta. Não autorizar acesso via token público de verificação.

No painel administrativo, além da configuração no certificado existente, disponibilizar no detalhe do Lead uma relação/listagem simples de certificados emitidos (título, data, status, link de verificação) e ação Revogar com confirmação, se aprovada a política de revogação. Não criar menu global ou dashboard de certificados, nem editor de dados definitivos. Administrador de escola acessa somente seus registros.

## 10. Sequência técnica proposta

| Entrega | Escopo |
|---|---|
| 1. Fundação | Concluir dependências da v4.0; migrations aditivas, relações, serviço de autorização e estados |
| 2. Configuração | Upload privado, layout_map, marcação e prévia administrativa |
| 3. Conferência | Cards da aba existente, view, alteração única de nome, CPF/datas e persistência do rascunho |
| 4. Emissão | Renderizador, QR Code, gravação consistente, bloqueio definitivo, visualização/download |
| 5. Verificação | Rota pública, snapshots, status, proteção de dados e ação administrativa mínima |
| 6. Homologação | Testes abaixo e regressão de matrícula, captação, planos e mídia |

A ordem é técnica, não uma estimativa de prazo. Não adicionar integrações de pagamento específicas nem alterar o contrato da API de matrícula para emitir certificados automaticamente. A duplicação de curso deve copiar/remapear configuração e templates de certificados com segurança, mantendo a cópia em rascunho; nunca copiar registros emitidos, alunos, tokens públicos ou matrículas. Alterações posteriores em templates não afetam documentos antigos.

## 11. Critérios de aceite

| ID | Cenário | Resultado esperado |
|---|---|---|
| C01 | Certificado legado sem configuração | Continua sendo demonstrativo; emissão desativada por padrão |
| C02 | Cadastro de modelo frente/verso | Imagens demonstrativas permanecem independentes; templates privados |
| C03 | Mapeamento em telas diferentes | Posições persistem em coordenadas relativas e renderização mantém alinhamento |
| C04 | Layout inválido ou campo obrigatório ausente | Impede habilitar emissão; mensagem clara |
| C05 | Prévia admin | Usa dados fictícios, QR de teste e nenhum registro válido |
| C06 | Visitante ou token de captação tenta emitir | Acesso negado, inclusive por URL direta |
| C07 | Matrícula ativa via API/manual | Certificado associado fica imediatamente disponível para conferência |
| C08 | Plano não adquirido | Card permanece bloqueado; Ver planos direciona às ofertas corretas |
| C09 | Dois planos concedem mesmo certificado | Um único direito de emissão/documento |
| C10 | Plano inativado comercialmente após compra | Direito adquirido preservado, se matrícula continua ativa |
| C11 | Certificado adquirido sem template válido | Indisponibilidade clara; sem cobrança/recompra indevida |
| C12 | Clicar Gerar certificado no card | Abre conferência; não emite automaticamente |
| C13 | Alterar nome sem ciência | Operação rejeitada pelo servidor |
| C14 | Cancelar alteração ou manter nome igual | Não consome alteração única |
| C15 | Confirmar mudança de nome | Persiste no rascunho e bloqueia nova mudança inclusive após recarregar ou trocar navegador |
| C16 | Nome alterado em um certificado | Não modifica lead nem outros certificados |
| C17 | CPF desmarcado | Não renderiza nem retém CPF desnecessário |
| C18 | CPF marcado e inválido | Impede confirmar/emitir; CPF válido aparece no documento, não na verificação pública |
| C19 | Datas padrão e editáveis | Matrícula de referência e dia atual; escolhas válidas persistem antes da emissão |
| C20 | Datas inválidas/invertidas/futuras | Rejeitadas conforme validação proposta |
| C21 | Prévia do aluno | Reflete dados com marca de prévia; QR não verificável |
| C22 | Emissão com sucesso | Imagens finais, snapshots, timestamp e token persistidos; documento imutável |
| C23 | Duplo clique ou POST simultâneo | Um documento único; repetição retorna existente |
| C24 | Falha ao gravar frente/verso | Nenhuma emissão válida parcial; permite retentar |
| C25 | Tentativa de editar dados após emissão | Negada no backend, independentemente da interface |
| C26 | Download meses depois ou após troca do template | Mesmos arquivos definitivos, sem nova renderização |
| C27 | Nome longo/acentuado e CPF opcional | Texto completo e legível, sem cortes ou sobreposição |
| C28 | QR em tela e impressão | Abre URL correta e apresenta registro correspondente |
| C29 | Token inválido ou de outra escola | Sem exposição de dados; não encontrado |
| C30 | Verificação pública | Exibe somente campos previstos, sem CPF/contatos ou download de documento privado |
| C31 | Outro aluno tenta baixar documento | Acesso negado por propriedade e escola |
| C32 | Acesso direto anônimo ao R2 | Template e imagens emitidas não acessíveis |
| C33 | Revogação da única matrícula antes de emitir | Bloqueia emissão; outra matrícula válida preserva direito |
| C34 | Revogação administrativa do documento | QR informa Revogado; não permite nova emissão, conforme política proposta |
| C35 | Duplicação de curso | Configuração remapeada; nenhum certificado emitido copiado |
| C36 | Regressão do visitante | Imagens demonstrativas, captação, planos, checkouts e navegação pública continuam funcionando |

## 12. Decisões e pendências de validação

**Definido pelo responsável:** emissão imediatamente disponível para aluno pago, sem controle de aulas/provas; uso dos vínculos atuais de certificados e planos; manutenção da aba Certificados com oportunidades de aquisição; frente/verso de imagem; editor de marcação; conferência com alteração de nome uma vez e ciência de custo; CPF opcional; datas de início/conclusão preenchidas e editáveis; emissão única e bloqueio após gerar; download posterior; link público e QR na frente.

**Recomendações técnicas adotadas neste anexo:** tabela única para rascunho e emissão; coordenadas relativas e fonte fixa; PNG; referência pela matrícula elegível mais antiga; preço atual do plano como referência, não valor histórico; CPF restrito ao documento; datas validadas; token público opaco; snapshots; revogação explícita sem reemissão automática. Validar esses detalhes com o responsável antes da publicação.

**Pendências/bloqueadores:** a v4.0 precisa estar funcional; confirmar disponibilidade de driver de renderização de texto/QR e limites de memória; testar privacidade efetiva do R2; validar domínio permanente de verificação; revisar política comercial de correção de nome, reembolso e revogação de certificados; validar requisitos reais da formação e adequação da emissão baseada em declaração do aluno. Não foi realizada auditoria do ambiente de produção ou nova revisão integral do repositório para esta v4.1. Nenhum código foi alterado.

**Regra final de escopo:** uma nova tabela, um bloco administrativo no certificado existente, uma view de conferência, uma view de documento emitido e uma página pública de verificação. Reaproveitar componentes, storage e serviços de acesso; não reduzir segurança, integridade ou clareza documental para economizar código.

**Fim do anexo v4.1.**
