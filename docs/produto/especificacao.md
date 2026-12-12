# Especificação atual do produto

**Revisão:** 12/12/2026. **Base:** código local, migrations, configurações, rotas registradas e testes escritos. [Painel](painel-administrativo.md) · [Arquitetura](../tecnico/arquitetura.md) · [Pendências](../pendencias.md).

## 1. Produto e limites

O EduFlow reúne aquisição de leads, venda por checkout externo e entrega educacional em área de membros. Uma aplicação e um banco atendem várias escolas, com identidade, administradores, cursos, integrações e armazenamento próprios. Curso e produto usam a mesma entidade.

| Implementado | Ausente ou fora do escopo atual |
|---|---|
| Apresentação/vitrine, captação e materiais gratuitos | Construtor arbitrário de páginas e scripts por escola |
| Login, recuperação, Meus Cursos e matrículas | Provas, aprovação e progresso pedagógico no servidor |
| Conteúdo pago por plano e união dos direitos adquiridos | Hospedagem própria de vídeo e DRM |
| Matrícula manual, API e webhook configurável | Gateway, carrinho, pedidos e gestão financeira |
| Upsell antes do checkout externo | Migração financeira de uma compra para outra |
| Emissão PNG, QR, verificação e gestão de status | Certificado PDF, assinatura digital e reemissão excepcional |
| SMTP e eventos Chait para acesso/recuperação | Confirmação garantida de recebimento pelo aluno |
| Eventos internos, Meta Lead e UTMs | Purchase, receita atribuída e experimento A/B automático |

Cadastro gratuito, sessão de aluno e matrícula são conceitos distintos. A emissão de um certificado registra dados declarados; não comprova estudo, identidade civil ou aprovação pedagógica.

## 2. Visitante, apresentação e captação

O visitante abre um curso publicado de uma escola ativa. Quando habilitada, a apresentação antecede o ambiente de estudos. A vitrine usa componentes compartilhados, resumo de conteúdos, benefícios, vídeo opcional, depoimentos autorizados e acesso às seções elegíveis. O modelo ainda conserva campos B/C, mas o método presentationConfiguration retorna vitrine.shared: não há dois renderizadores B/C independentes.

O curso configura apresentação, formulário aparente ou por botão, obrigatoriedade do cadastro e exibição de planos na vitrine. O estudo público usa as abas Apostilas, Aulas, Certificados e Planos conforme os dados disponíveis. A rota direta Planos permanece pública; ocultar sua aba por captação não equivale a bloquear a rota.

O cadastro gratuito exige nome e WhatsApp válido; contato comercial é opcional e desmarcado inicialmente. O telefone normalizado identifica o lead dentro da escola. O token de captação dura 365 dias e não cria sessão de aluno. Cursos com apresentação usam token delimitado ao curso; os demais usam o escopo escolar.

| Nível | Visitante | Após cadastro gratuito | Aluno autenticado |
|---|---|---|---|
| public | Material disponível | Disponível | Disponível |
| registered | Cadastro quando exigido pelo curso | Disponível | Disponível no contexto de estudos |
| paid | Prévia comercial/Planos | Continua bloqueado | Disponível se algum plano de matrícula ativa incluir o conteúdo |

Sem captação/apresentação que exija registro, material registered pode permanecer aberto. A configuração offers_visibility distingue ofertas imediatas das mostradas após cadastro no fluxo público; apresentação e acesso direto a Planos têm regras próprias.

Evidências: [acesso](../../app/Services/CourseAccess.php), [renderização](../../app/Http/Controllers/PublicCourseController.php), [cadastro](../../app/Http/Controllers/PublicRegistrationController.php) e [apresentação](../../tests/Feature/CourseShowcaseTest.php).

## 3. Conta de aluno e matrículas

Lead é também a identidade do aluno, sem tabela students. A primeira matrícula acrescenta e-mail e senha temporária com validade de 24 horas; o primeiro login exige criar senha pessoal. Login aceita e-mail ou WhatsApp e é separado da autenticação administrativa.

Recuperação usa código de seis dígitos válido por dez minutos, com até cinco tentativas de validação. SMTP e Chait são canais independentes, conforme a configuração escolar. A senha pessoal aceita mínimo de seis caracteres; a senha administrativa segue a regra de 12 caracteres. Trocas de senha invalidam sessões de aluno que conservem a versão anterior.

Meus Cursos lista cursos publicados com matrícula ativa e também os certificados finalizados do aluno. O ambiente autenticado reaproveita leitores e abas, entra direto nos estudos e não exibe captação ou rastreamento comercial de visitante. As listas e próximas aulas ocultam conteúdos pagos de outros planos; acesso direto a um item não adquirido leva a Planos. Certificados e ofertas de outros planos podem continuar como oportunidade comercial.

A matrícula relaciona escola, lead, curso e plano. Os direitos de todas as matrículas ativas são unidos, sem hierarquia implícita por preço. A inativação comercial de um plano não revoga sua matrícula. A revogação remove os direitos daquela matrícula; outra matrícula elegível pode preservar o acesso. Curso não publicado/escola inativa limita o estudo.

Matrículas entram pelo painel, API autenticada ou webhook de ofertas mapeadas. Referências externas permitem repetição idempotente; a mesma referência com dados conflitantes é rejeitada. O webhook registra processamento completo, parcial ou pendente e permite reprocessar pendências no painel. A compra e sua aprovação acontecem fora do EduFlow; o endpoint recebe o evento que o operador configurou para conceder acesso.

Evidências: [matrículas](../../app/Services/EnrollmentWriter.php), [login](../../app/Http/Controllers/StudentAccessController.php), [área de membros](../../tests/Feature/MemberCourseTest.php) e [webhook com várias ofertas](../../tests/Feature/EnrollmentWebhookMultipleOffersTest.php).

## 4. Conteúdos, importação e leitura

Conteúdos têm título, descrição, tipo pdf ou video, acesso, status, ordem e módulo opcional. O tipo persistido pdf identifica apostilas; o formato operacional atual é images, com páginas WebP. Não há upload de PDF nem leitor PDF.js no fluxo atual.

O editor adiciona, substitui, remove e reordena páginas, incluindo ordenação natural por nome. Limites: 120 páginas por material, 50 imagens por lote, 5 MiB por imagem, 8 milhões de pixels e dimensão máxima de 4096 px na validação de páginas. Preparações duram 120 minutos e pertencem ao usuário, edição, escola e versão do storage.

A importação de texto aceita títulos, módulos iniciados por #, linhas Descrição: e, para vídeos, Título | URL. Há prévia e confirmação antes de gravar; novos itens começam em rascunho. Vídeo com URL aceita pode ser importado como público; sem URL, como pago. A publicação de uma prévia paga sem mídia não significa que ela possa ser reproduzida pelo aluno: a entrega exige mídia real.

Conteúdos pagos podem ser associados a um ou mais planos, inclusive por ações em lote. Vídeos usam URLs HTTPS de YouTube ou Vimeo; a aplicação não hospeda os arquivos de vídeo.

O leitor visual oferece anterior/próxima, posição, gesto de troca, zoom por gesto, tela cheia e retomada em localStorage por escola/curso/material/versão. Não oferece download da apostila ou abertura alternativa. A retomada local não é progresso de conclusão sincronizado.

Evidências: [editor](../../app/Filament/Resources/Courses/Pages/EditMaterial.php), [importação](../../app/Services/ContentImport.php), [leitor](../../resources/views/public/material-reader.blade.php) e [limites](../../config/eduflow.php).

## 5. Planos, upsell e certificados

Plano é a oferta vendável: preço em centavos, benefícios, conteúdos/certificados associados, checkout HTTPS, entrega, status e ordem. Recomendado e plano da barra são escolhas independentes; a barra comercial pode ser desativada no curso e não aparece nos estudos autenticados.

O upsell compara o plano escolhido com outro ativo, mais caro e do mesmo curso. O visitante pode aceitar ou continuar com o original antes da saída para o checkout. Mudança na oferta exige nova escolha; não há cobrança incremental nem alteração automática de matrícula existente.

Certificados têm título, horas, descrição, requisitos, status, ordem e até seis imagens demonstrativas. Requisitos já são exibidos nos cards. A galeria comercial continua independente da arte utilizada para emitir.

A emissão pode usar modelo padrão da escola ou modelo personalizado do certificado, com frente PNG/JPEG, verso opcional e mapa de campos. O editor posiciona nome, CPF, datas, QR e campos de curso/certificação/horas/data de emissão/conteúdo programático. O modelo padrão gera o programa a partir das videoaulas do plano; o personalizado pode usar texto próprio. Há nome de curso específico para certificados.

O aluno precisa de matrícula ativa em plano que inclua o certificado, troca inicial de senha concluída, certificado publicado e emissão habilitada/configurada. A matrícula de referência prioriza mais videoaulas elegíveis e desempata pela mais antiga/ID, diferindo da proposta original de usar apenas a mais antiga.

Na conferência, pode alterar o nome uma única vez com ciência explícita, escolher CPF opcional e ajustar datas válidas. O nome fica restrito ao documento; o CPF é criptografado e não aparece na consulta pública. A prévia não tem validade.

Confirmar a emissão grava PNGs definitivos, snapshots e token opaco. Existe um único registro por certificado/aluno. Downloads posteriores usam os mesmos arquivos, sem renderizar com o modelo novo. A verificação pública fica em /verificar-certificado/{schoolId}/{token}, sem CPF, contatos ou download do documento.

O painel desativa/reativa documentos com estados draft, issued e disabled. Um documento desativado retorna 404 na consulta pública e bloqueia imagens/downloads; não há estado revoked com motivo obrigatório como na proposta original. Revogar matrícula não desativa automaticamente um certificado já emitido.

Evidências: [emissor](../../app/Services/CertificateIssuer.php), [modelos](../../app/Services/CertificateTemplateResolver.php), [renderização](../../app/Services/CertificateRenderer.php), [status](../../app/Services/IssuedCertificateStatus.php) e [testes](../../tests/Feature/UniversalCertificateTest.php).

## 6. Administração, publicação e arquivos

Superadministradores gerenciam escolas, contas e vínculos. Administradores escolares operam os registros das escolas autorizadas. O contexto selecionado delimita cursos, leads, matrículas, indicadores e documentos. O último superadministrador ativo é protegido.

A publicação verifica escola ativa, R2 validado, dados elegíveis, mídias aplicáveis, associações e revisão comercial das cópias. A duplicação cria rascunho na mesma escola e remapeia conteúdos, planos e certificados; não copia alunos, matrículas, emissões ou métricas.

O R2 é configurado por escola. A URL pública opcional permite entrega direta de imagens no fluxo público; cadastro controla a apresentação dos links, não torna privada uma URL pública conhecida. A mídia da área de membros passa por autorização nas rotas do EduFlow, mas objetos já expostos num bucket público continuam sujeitos à política daquele bucket. Modelos de emissão e documentos definitivos são gravados criptografados, como arquivos .enc.

Trocar bucket não migra objetos. Backups precisam de banco, APP_KEY e arquivos correspondentes. Arquivos já baixados não podem ser recolhidos.

## 7. Rastreamento e comunicação

Consentimento de rastreamento e autorização de contato comercial são independentes. Há eventos internos de visitas, abertura de conteúdo, interesse, Planos, cadastro, checkout e upsell; UTMs permitidas; Pixel Meta e job Lead quando configurado/permitido. Não há Purchase nem receita atribuída.

O dashboard agrega materiais abertos e interesses; sessões observadas não são pessoas únicas nem compras. Não foi localizado filtro específico de robôs conhecidos.

Avisos de matrícula e recuperação usam fila. SMTP tem configuração por escola e e-mails HTML/texto com marca escolar; Chait recebe eventos estruturados de acesso/recuperação. Compra com várias ofertas agrupa o aviso inicial. Estados de entrega e reenvio aparecem no painel. Aceite pelo provedor não comprova leitura ou recebimento pelo aluno.

O scheduler limpa órfãos diariamente e reconcilia notificações Chait a cada minuto. Retenção de leads, eventos e tokens não tem rotina automática encontrada.

## 8. Piloto e evidências

O seed padrão continua sendo CR Cursos / Auxiliar Administrativo em rascunho. Planos iniciais inativos: Básico R$ 9,90; Profissional R$ 49,90; Completo R$ 97,00. Certificações cadastradas: Auxiliar Administrativo 40h e Informática 200h. Valores e benefícios do seed precisam de revisão antes de vender.

Há testes escritos para os fluxos públicos, área de membros, matrículas, webhooks, entrega, upsell e certificados. Eles não foram executados nesta revisão exclusivamente documental. Produção e contas externas não foram auditadas.

Os anexos [Área de membros v4.0](../EduFlow_Area_de_Membros_MVP_v4.0.md), [Certificados v4.1](../EduFlow_Certificados_MVP_v4.1.md) e [Apresentação v4.0](../apresentacao/EduFlow_v4.0.md) preservam o planejamento; o status atual e as divergências estão neste guia e em [pendências](../pendencias.md).
