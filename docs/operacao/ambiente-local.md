# Ambiente local e comandos de operação

**Revisão:** 12/12/2026. **Base:** configuração e comandos disponíveis no projeto. [Índice](../README.md) · [Arquitetura](../tecnico/arquitetura.md).

## 1. Requisitos e instalação

Use PHP 8.5 com extensões exigidas pelo Composer, incluindo GD com WebP para imagens e FreeType para certificados, Composer, Node 22.13+ compatível com o lockfile e MySQL/MariaDB compatível. Testes PHP usam SQLite em memória e precisam do respectivo driver PDO. O requisito direto de PHP no Composer é `^8.3`; a versão de operação adotada pelo projeto é 8.5.

Na raiz do repositório, para uma instalação nova:

```sh
composer install --no-interaction
npm ci
cp .env.example .env
php artisan key:generate --no-interaction
```

Não sobrescreva um `.env` existente nem regenere a chave ao reutilizar um banco com credenciais criptografadas. Crie um banco vazio e ajuste conexão, usuário, senha e permissões. No `.env`, revise `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` e, se necessário, `DB_SOCKET`. Configure `APP_URL` para o endereço efetivo do Herd ou servidor local.

O exemplo usa locale pt-BR, MySQL e banco para sessão, cache e fila. `FILESYSTEM_DISK=local` atende necessidades locais/temporárias; mídias de escolas usam R2 configurado no painel. Redis não é obrigatório.

```sh
php artisan migrate --no-interaction
php artisan db:seed --no-interaction
npm run build
```

O seed padrão chama somente o piloto CR Cursos, em rascunho, com planos inativos e sem links fictícios. Não cria administrador nem publica curso demonstrativo. Não é necessário executar seed em produção para usar o painel.

Crie o primeiro superadministrador em um terminal interativo:

```sh
php artisan eduflow:admin seu-email@exemplo.com --name="Seu nome"
```

Esse comando solicita a senha em prompt oculto; por isso o exemplo não usa `--no-interaction`. Exige 12 caracteres, letras e números e rejeita e-mail já cadastrado. Não aceita senha por argumento. Depois acesse o caminho `/admin` no host local configurado.

## 2. Desenvolvimento e primeira publicação

Com Herd atendendo PHP, execute `npm run dev` para assets. Como alternativa, use `composer run dev`, que chama o ambiente de desenvolvimento do projeto. Para gerar os assets estáticos, use `npm run build`. Se uma tela mostrar erro de manifesto Vite ou não refletir assets, confira se o servidor de desenvolvimento está ativo ou gere o build.

1. Entre no painel, crie/selecione a escola e configure seu bucket R2 privado em **Armazenamento**.
2. Teste a conexão e salve as credenciais. Configure CORS no bucket conforme a orientação do painel.
3. Cadastre marca e conteúdo. Se ativar captação, informe privacidade e publique ao menos um material após cadastro.
4. Complete os planos com checkout HTTPS e entrega reais; confira os valores na plataforma externa.
5. Use a prévia antes/depois do cadastro e publique. A publicação exige armazenamento validado, mesmo em um curso sem mídias próprias.

Os testes usam storage isolado/falso; isso não configura o R2 do ambiente local para uso manual. Dados e objetos de homologação devem ficar separados dos de produção.

## 3. Fila, agendamento e manutenção

Os comandos abaixo são procedimentos para o operador; não foram executados contra storage ou dados reais nesta revisão.

| Finalidade | Comando | Efeito |
|---|---|---|
| Worker local | `php artisan queue:work --no-interaction` | Processa avisos de matrícula, recuperação de senha e Lead à Meta, conforme configuração. |
| Agendador local | `php artisan schedule:work --no-interaction` | Mantém a execução das tarefas programadas. |
| Listar tarefas | `php artisan schedule:list --no-interaction` | Consulta agenda. |
| Conferir migrations | `php artisan migrate:status --no-interaction` | Consulta estado do banco. |
| Inspecionar órfãos | `php artisan eduflow:prune-files --dry-run --no-interaction` | Lista candidatos com mais de 24 horas, sem remover. Requer R2. |
| Remover órfãos | `php artisan eduflow:prune-files --no-interaction` | Remove objetos sem referência no bucket vigente. |
| Otimizar mídias existentes | `php artisan eduflow:optimize-covers --certificates --course=123 --no-interaction` | Grava WebP/miniaturas de capa e certificados do curso indicado; troque o ID. Sem filtros pode processar vários cursos. |
| Reconciliar Chait | `php artisan eduflow:reconcile-enrollment-notices --no-interaction` | Recupera avisos pendentes e identifica envios sem confirmação. |
| Conferir páginas leves | `php artisan eduflow:optimize-material-pages --all --dry-run --no-interaction` | Lista páginas elegíveis sem gravar objetos. |
| Consultar falhas de fila | `php artisan queue:failed --no-interaction` | Ajuda a investigar entregas externas com falha. |

A limpeza é diária; a reconciliação de notificações Chait roda a cada minuto. Ambas evitam sobreposição. Não é backup nem rotina de retenção de leads/eventos. Preserve `APP_KEY`, banco e objetos correspondentes. Troca de bucket não copia arquivos; mídias legadas precisam de cópia das chaves ou reenvio.

Em produção, configure worker e scheduler na plataforma conforme [deploy](deploy.md), em vez de depender de terminais locais.

## 4. Verificação

Para uma alteração de funcionalidade, selecione os testes apropriados e rode o menor conjunto que cobre a mudança. Os comandos gerais disponíveis são:

```sh
php artisan test --compact
npm run test:js
npm run build
```

Se modificar PHP, finalize com `vendor/bin/pint --dirty --format agent`, conforme as instruções do projeto. Não é necessário formatar PHP para uma alteração apenas documental.

O [phpunit.xml](../../phpunit.xml) usa `DB_DATABASE=:memory:`, cache/sessão em array e fila síncrona. Os testes de arquivos usam fakes isolados. Os [testes JavaScript](../../tests/JavaScript) usam o runner nativo do Node. Uma suíte automatizada não comprova CORS real, checkout, entrega Meta ou funcionamento em Android/iPhone/WhatsApp.

Para leitura do estado sem gravar dados, foram conferidos nesta revisão `composer show --direct`, `php artisan route:list --except-vendor --no-interaction` e os arquivos dos comandos de administração/manutenção. Não foram executados migrations, seed, limpeza, otimização, fila ou deploy. As suítes de aplicação e o build não foram executados para as alterações de documentação; não se declara aprovação deles nesta revisão.

## 5. Área de membros e certificados

Configure SMTP/remetente e Chait em Escolas → Integrações e teste cada canal. Mantenha worker e scheduler ativos. Não use o SMTP global do .env como substituto automático da configuração escolar. A variável EDUFLOW_CHAIT_IDEMPOTENCY_CONFIRMED é false por padrão; só deve ser ativada após confirmação do suporte no destino.

Cadastre materiais pagos por imagens ou vídeos e vincule-os aos planos. Crie matrícula manual com nome, e-mail e WhatsApp ou configure API/webhook. O aluno usa /{escola}/login e troca a senha temporária válida por 24 horas. O cadastro público gratuito não testa esse fluxo.

Para certificados, configure o modelo da escola ou personalizado, habilite emissão e confira o plano. O ambiente precisa de GD com FreeType para texto e WebP para imagens. A biblioteca QR está no lockfile por dependência transitiva. Teste emissão/download/verificação com dados de homologação e preserve APP_KEY para ler os arquivos criptografados.

O fluxo atual de apostilas aceita páginas em imagens, sem upload PDF ou PDF.js. O limite legado de PDF na configuração não prova suporte na interface. Consulte os [limites atuais](../produto/especificacao.md#4-conteúdos-importação-e-leitura).
