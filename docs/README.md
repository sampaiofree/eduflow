# Documentação do EduFlow

**Revisão:** 12/12/2026. **Base:** arquivos presentes no diretório de trabalho, incluindo alterações locais ainda não commitadas.

O EduFlow reúne páginas educacionais de conversão, captação, área de membros, matrículas e emissão de certificados para várias escolas. A compra ocorre externamente; API, webhooks ou matrícula manual concedem acesso aos itens vinculados ao plano. Cadastro gratuito não substitui login ou matrícula.

## Por onde começar

| Documento | Conteúdo e público |
|---|---|
| [Especificação do produto](produto/especificacao.md) | Jornada, acesso aos materiais, ofertas, captação, rastreamento e limites funcionais. |
| [Painel administrativo](produto/painel-administrativo.md) | Guia do operador: escolas, cursos, importações, publicação, leads e indicadores. |
| [Design system](produto/design-system.md) | Apresentação atual, variantes, componentes, leitores e homologação visual. |
| [Arquitetura](tecnico/arquitetura.md) | Stack, entidades, serviços, rotas, segurança, arquivos e integrações para desenvolvimento. |
| [Ambiente local](operacao/ambiente-local.md) | Instalação, configuração, comandos e verificações. |
| [Deploy e recuperação](operacao/deploy.md) | Procedimento de publicação no Laravel Cloud, R2 por escola, filas, agendamento e backups. |
| [Pendências e divergências](pendencias.md) | Recursos ausentes ou parciais, decisões a esclarecer e configuração/homologação não comprovadas. |
| [Referências visuais](#referências-visuais) | Imagens conceituais preservadas. |

Para conhecer o produto, leia a especificação e o painel. Para trabalhar no código, siga com arquitetura e ambiente local. Antes de publicar, revise deploy e pendências.

## Como interpretar os documentos

Os guias descrevem a implementação encontrada; recomendações e lacunas ficam identificadas no relatório de pendências. Foram comparados código, migrations, configurações, dependências, rotas registradas e testes existentes. A existência de um teste indica cobertura escrita, sem comprovar que ele foi executado nesta revisão.

Não houve acesso a produção, homologação em aparelhos ou validação de contas externas. As suítes e o build não foram executados nesta revisão documental. Foram conferidos composer show --direct e as rotas registradas; o Git local não pôde ser consultado por exigir aceite da licença do Xcode. As edições desta revisão se limitam à documentação. A comparação de hashes também detectou alterações paralelas em PublicCourseController.php, course.blade.php e MemberCourseTest.php; elas foram preservadas. O comportamento de listagem de membros observado ao final foi incorporado aos guias.

Os guias principais descrevem o estado atual. Os anexos abaixo preservam decisões de planejamento e têm notas de atualização; propostas antigas não comprovam ausência atual de implementação. As [anotações](anot.md) permanecem preservadas e classificadas em [pendências](pendencias.md).

| Anexo | Como utilizar |
|---|---|
| [Apresentação v4.0](apresentacao/EduFlow_v4.0.md) | Histórico funcional/visual; área de membros e emissão superam suas exclusões antigas |
| [Área de membros v4.0](EduFlow_Area_de_Membros_MVP_v4.0.md) | Planejamento e quadro de implementação atual |
| [Certificados v4.1](EduFlow_Certificados_MVP_v4.1.md) | Planejamento e divergências atuais de emissão/status |
| [Licenciamento de cursos — MVP 1.0](EduFlow_Licenciamento_MVP_v1.0.txt) | Planejamento, implementação local e evidências de validação do licenciamento entre escolas |
| [Design administrativo v1.0](EduFlow_Design_System_Administrativo_v1.0.md) | Direção visual e indicação do tema já implementado |

Ao mudar um comportamento, atualize o guia correspondente e revise suas pendências. O código e os testes atuais são a referência para implementação; divergências com decisões de produto devem ser registradas, não apagadas por suposição.

## Referências visuais

Os oito PNGs abaixo são conceitos de composição, não capturas da aplicação atual. Preços, textos, cargas horárias e benefícios ilustrados não substituem os cadastros nem comprovam entrega comercial. Controles desenhados nas imagens não comprovam implementação.

| Referência | Arquivo |
|---|---|
| Lista móvel de apostilas | [Interface móvel](<referencias/Interface móvel de estudos com apostilas gratuitas e premium-2.png>) |
| Inicial comercial | [Curso profissionalizante](<referencias/Tela de Curso Profissionalizante Colorida-1.png>) |
| Leitura de material | [Leitor de PDF](<referencias/Leitor de PDF com Oferta de Curso.png>) |
| Lista de aulas | [Videoaulas](<referencias/Videoaulas do Curso Administrativo.png>) |
| Reprodução | [Player e próximas aulas](<referencias/Player de Curso com Próximas Aulas.png>) |
| Certificação | [Certificados](<referencias/Certificados Profissionais em Destaque.png>) |
| Planos completos | [Invista no futuro](<referencias/Planos EduFlow_ Invista no Futuro-1.png>) |
| Outra composição de planos | [Futuro profissional](<referencias/Planos para seu futuro profissional-2.png>) |
