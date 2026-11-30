# Documentação do EduFlow

**Revisão:** 30/11/2026. **Base:** arquivos presentes no diretório de trabalho, incluindo alterações locais ainda não commitadas.

O EduFlow publica páginas educacionais de conversão para várias escolas. Entrega materiais públicos ou liberados por cadastro, apresenta ofertas e encaminha a compra para plataformas externas. O cadastro de leads não é uma matrícula e não libera produtos pagos.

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

Não houve acesso ao ambiente de produção, homologação em aparelhos reais ou validação de contas externas. Recursos dependentes desses ambientes não são declarados como implantados. As antigas especificações v3.0, anexo administrativo v3.1 e design system v1.0 foram atualizados e consolidados nestes guias, sem cópias históricas. As anotações soltas foram incorporadas a [pendências](pendencias.md).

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
