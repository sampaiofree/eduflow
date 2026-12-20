# Painel administrativo

**Revisão:** 12/12/2026. **Base:** recursos Filament locais e rotas registradas. [Índice](../README.md) · [Produto](especificacao.md).

## 1. Acesso e contexto

O painel único fica em /admin, em português e com valores em reais. Administradores ativos acessam somente as escolas autorizadas; superadministradores gerenciam contas e escolas. O seletor superior define o contexto das consultas e ações. O perfil altera nome, e-mail e senha, sem conceder papéis.

| Área | Operações atuais |
|---|---|
| Dashboard | Situação dos cursos e indicadores de interesse/conversão observada |
| Escolas | Marca, contatos, textos legais, FAQ, rastreamento e padrões visuais |
| Armazenamento | Credenciais R2, teste, validação e URL pública opcional |
| Integrações | SMTP, Chait, testes e token da API de matrícula |
| Webhooks de matrícula | Vários webhooks por escola, captura/teste de JSON, mapeamento e diagnóstico |
| Ofertas externas | Código externo, plataforma informativa, curso e plano que será liberado |
| Modelo de certificado da escola | Arte frente/verso, mapa de campos e prévia |
| Cursos / Produtos | Apresentação, apostilas, aulas, certificados, planos e publicação |
| Leads | Consulta/CSV, distinção de alunos, detalhe e gestão de matrículas |
| Certificados emitidos | Listagem, filtros, verificação e desativação/reativação |
| Administradores | Contas, status e vínculos, restritos ao superadministrador |

Webhooks e ofertas são acessados no fluxo de integrações da escola. Seus endereços contêm credenciais; trate-os como segredos.

## 2. Configurar escola e integrações

Cadastre nome, slug, cores, WhatsApp, dados legais, termos e privacidade. Configure o R2 antes de enviar logo e mídias: Account ID, bucket e credenciais S3 restritas; teste e salve. Mudança de bucket não copia arquivos.

A URL pública opcional entrega imagens diretamente do R2. Um link conhecido pode ser acessado fora do cadastro; a privacidade efetiva depende da configuração do bucket. Modelos de emissão e documentos definitivos são criptografados.

Configure padrões Comercial/Minimalista, Planos Completos/Compactos e Certificados Grade/Lado a lado. O curso pode substituir a escola; ao mudar padrões, o painel permite escolher o alcance sobre cursos existentes. Textos legais possuem páginas públicas; FAQ pode ser cadastrada/importada.

Em Integrações, salve SMTP e remetente, habilite o canal e envie um e-mail de teste. Configure Chait e use o teste/referência de payload. Os canais são independentes. Gere, rotacione ou revogue o token da API conforme a operação. A rotação invalida o token anterior.

Crie um webhook de matrícula, capture um evento de teste ou informe JSON e mapeie nome, e-mail, WhatsApp, oferta(s) e referência de transação quando disponível. Modo de teste não matricula. Cadastre as ofertas vinculando cada código a um plano do curso. O código é único por escola; o campo plataforma é informativo, sem adaptador financeiro próprio.

Confira diagnóstico e compras pendentes/parciais. Após corrigir um vínculo de oferta, reprocese a compra pendente. Envie ao endpoint somente eventos que devam conceder acesso; o mapeamento não valida status financeiro de um provedor específico.

## 3. Cursos e materiais

Cursos começam em rascunho. Configure título, slug, descrição, capa opcional, nome usado nos certificados, apresentação/vitrine, cadastro, textos de aprendizado, vídeo, benefícios, depoimentos autorizados e barra comercial.

A captação e a apresentação são configurações próprias. Há formulário aparente ou por botão, cadastro obrigatório/opcional e opção de Planos na vitrine. A prévia permite simular visitante/cadastrado e variantes visuais; compra e rastreamento de produção ficam desabilitados.

Apostilas usam páginas em imagens, com adição, substituição, remoção e ordenação. Não há upload PDF no editor atual. Limites: 50 imagens por lote, 120 páginas por apostila e 5 MiB por imagem; preparações expiram em 120 minutos. Aulas usam YouTube/Vimeo.

Importe texto com um título por linha, # Nome para módulo, Descrição: para descrever o item e Título | URL para videoaulas. Confira a análise e confirme. Os itens começam em rascunho; URLs válidas podem produzir aulas públicas, e títulos sem mídia podem permanecer como prévias pagas.

Módulos de apostilas e aulas são independentes. Remover módulo preserva itens. Arraste conteúdos com módulo filtrado ou use setas dentro do grupo. As ações em lote permitem publicar e vincular conteúdos pagos a planos. Esses vínculos determinam a entrega ao aluno: preço ou nome do plano não cria hierarquia de acesso.

## 4. Planos e certificados

Cadastre preço em reais, benefícios, certificados, checkout HTTPS, texto de botão, entrega e status. O banco guarda centavos. Escolha recomendado e plano da barra independentemente. Pode desabilitar a barra comercial no curso.

O upsell opcional aponta para plano ativo, mais caro e do mesmo curso. O visitante compara as ofertas antes de sair para o checkout. Confirme preços e entrega fora do EduFlow; editar o cadastro não atualiza a plataforma de pagamento.

Certificados têm título, horas, descrição, requisitos, até seis imagens demonstrativas e vínculos com planos. Requisitos já aparecem no card público. Publicação exige os dados e vínculos aplicáveis.

Para emitir, habilite a emissão e escolha modelo padrão da escola ou personalizado. Envie arte frente PNG/JPEG e verso opcional; posicione campos no editor e gere prévia com dados fictícios. O padrão escolar exige nome, QR, horas e algum nome de curso/certificação. Conteúdo programático fica no verso: automático a partir de videoaulas do plano no padrão escolar; texto próprio no personalizado.

A arte demonstrativa é independente da arte de emissão. Alterar o modelo não altera documentos já emitidos. Confira nomes longos, CPF opcional, programa, datas e legibilidade do QR antes de operar.

## 5. Leads, alunos e entrega de acesso

Leads oferece filtros, abas Todos/Leads gratuitos/Alunos, CSV e detalhe. Abrir WhatsApp para contato comercial depende da autorização correspondente. Exportação respeita escola/filtros e tem proteção contra fórmulas.

Use a ação de matrícula manual para nome, e-mail, WhatsApp, curso e plano. O mesmo lead pode reunir várias matrículas. No detalhe, consulte status/origem, resultados de envio e certificados. É possível revogar matrícula, reativar matrícula manual e reenviar acesso pelos canais disponíveis.

No reenvio, a senha atual é mantida por padrão. Gerar nova senha temporária é opção explícita e afeta o login do aluno nos demais cursos da mesma escola. Há limites contra reenvios repetidos e pendentes concorrentes.

SMTP e Chait são processados por fila. Estados como pendente, em envio, aceito, falhou ou requer atenção não significam confirmação de leitura. A reconciliação automática de Chait depende do scheduler. Tentativas automáticas após falha transitória dependem também de idempotência confirmada no serviço externo.

Não foi localizado fluxo administrativo de exclusão de leads ou revogação de tokens gratuitos. Revogar matrícula e rotacionar token de API são operações distintas.

## 6. Certificados emitidos

A listagem global do painel continua delimitada pela escola. Filtre por curso/status, consulte aluno e abra verificação pública. A mesma gestão aparece no detalhe do lead.

Desativar muda issued para disabled, bloqueia imagens/downloads e faz a consulta pública retornar não encontrado. Reativar recupera o mesmo documento. O painel não edita nome, CPF, datas ou arquivos definitivos, nem exige motivo de revogação.

## 7. Publicar, duplicar e acompanhar

Configure R2, materiais, ofertas, privacidade aplicável e vínculos. Confira a prévia e então publique os itens e o curso. Cursos gratuitos ou somente com ofertas são permitidos conforme as validações. Cópias exigem revisão comercial.

Duplicar cria rascunho independente na mesma escola, copiando configuração e arquivos aplicáveis. Não duplica leads, matrículas, emissões ou métricas. Não há transferência automática entre escolas ou buckets.

O dashboard apresenta cursos, visitas, sessões observadas, materiais abertos, interesses, Planos, leads e saídas por curso/plano. Materiais e interesses são agregados. Clique de checkout não comprova venda; não há faturamento ou ROAS.

A evidência está em [recursos Filament](../../app/Filament/Resources) e [testes existentes](../../tests/Feature), sem execução nesta revisão. O [tema administrativo](../EduFlow_Design_System_Administrativo_v1.0.md) já tem implementação compartilhada; homologação visual permanece separada.


## Licenciamento de cursos entre escolas

O módulo permanece desativado por padrão. Após habilitar a funcionalidade em ambiente de teste, o superadministrador seleciona a escola piloto e usa Dados da escola → Licenciamento piloto. Na edição de um curso próprio, Licenciamento permite escolher conteúdos, teto de amostras, condições de recuperação, capa e pacotes. A publicação exige e-mail próprio testado. A vitrine usa a marca da produtora. Em Webhooks de matrícula, a finalidade Liberar créditos seleciona pacote e autenticação financeira; o checkout pago depende de homologação.

O comprador confirma o convite por e-mail e acessa Minhas licenças no painel existente. A página oferece criação do curso, escolha de conteúdos, atualizações, próximos vencimentos, extrato e configuração dos serviços da própria escola. A cópia não consome créditos. O curso vinculado nasce como rascunho; o editor oferece um plano manual e matrícula pelo fluxo atual. O cancelamento preserva histórico; suspensão de matrícula não restitui saldo.

Licenciados permite consultar parceiro, consumo, saldo, cursos vinculados, extrato e pendências financeiras, além de suspensão temporária e reativação. As projeções do produtor usam contagens e dados comerciais, sem informações dos estudantes da escola compradora. Consulte o [documento do MVP](../EduFlow_Licenciamento_MVP_v1.0.txt) para regras e validações locais.
