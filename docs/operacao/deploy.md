# Deploy do EduFlow no Laravel Cloud

**Revisão:** 30/11/2026. **Base:** procedimento operacional existente, revisado contra código e configuração local. [Índice](../README.md) · [Ambiente local](ambiente-local.md) · [Pendências](../pendencias.md).

Este guia descreve um procedimento; não comprova aplicação, domínio, banco, bucket, backups ou workers ativos em produção. A revisão documental consultou a documentação pública oficial do Cloud, mas não executou deploy nem acessou contas externas. Confira a ajuda da versão instalada da CLI antes de operar.

Use este guia para publicar o EduFlow pela primeira vez, configurar a primeira escola e atualizar um ambiente em operação. O Laravel Cloud monta a aplicação a partir de um commit do Git. O MySQL guarda cadastros e sessões, e as mídias ficam em um bucket público central do Cloudflare R2.

## Antes de publicar

- Confirme a branch que o Cloud deve acompanhar, sem presumir que toda alteração local já está no remoto. Revise `git status --short` e confirme que o commit enviado contém o código, as migrations e os arquivos `composer.lock` e `package-lock.json` da versão desejada.
- Use PHP 8.5 localmente e no Cloud. O build usa Node.js 22.13 ou posterior compatível com o Vite. Rode as verificações abaixo no checkout da versão. [Runtimes do Laravel Cloud](https://laravel.com/cloud/docs/runtimes.md)

```sh
composer install --no-interaction
npm ci
php -d memory_limit=256M vendor/bin/pest --compact
npm run test:js
npm run build
```

## Primeiro deploy

### Criar a aplicação e anexar o banco

1. No Laravel Cloud, abra **New application**, conecte o provedor Git e autorize o repositório do EduFlow. Escolha a região, crie a aplicação e confirme a branch de produção. Mantenha a raiz padrão do repositório. Em **General Settings**, use PHP 8.5 e Node.js 24 para o build. [Primeiro deploy no Laravel Cloud](https://laravel.com/cloud/docs/quickstart#laravel) · [Configuração de PHP e Node.js](https://laravel.com/cloud/docs/runtimes.md)
2. No ambiente de produção, anexe uma base **Laravel MySQL** da mesma região. Use uma base nova para uma instalação do zero. O Cloud injeta os parâmetros de conexão. Remova valores antigos de `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` ou `DB_URL` se eles estiverem sobrepondo a conexão injetada. Habilite os backups no cluster. [Laravel MySQL](https://laravel.com/cloud/docs/resources/databases/laravel-mysql)
3. Configure **uma réplica web ativa**, com escala a zero desligada durante a operação editorial. O Livewire usa disco local para uploads temporários, mas o filesystem do Cloud é efêmero e não compartilhado; uma réplica reduz trocas, sem garantir a persistência desses arquivos entre requisições. Uploads ainda nessa etapa podem exigir reenvio, inclusive após reinício ou redeploy. Antes de escalar o App para mais réplicas, migre esse fluxo temporário para armazenamento compartilhado e valide a importação. Use banco e buckets separados para homologação e produção. [Disco de um ambiente Laravel Cloud](https://laravel.com/cloud/docs/environments.md#filesystem)

### Configurar variáveis e comandos

Configure os seguintes valores no ambiente. Use a URL HTTPS escolhida em `APP_URL` quando o domínio estiver disponível. Revise o valor ao trocar o hostname.

```dotenv
APP_NAME=EduFlow
APP_ENV=production
APP_DEBUG=false
APP_LOCALE=pt_BR
APP_FALLBACK_LOCALE=pt_BR
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
LOG_LEVEL=info
```

Confirme que `APP_KEY` está definida. Se o ambiente estiver vazio e ainda precisar de uma chave, gere uma com `php artisan key:generate --show --no-interaction` em um terminal privado e salve o valor no ambiente. Guarde a mesma chave nos próximos deploys. Caso esteja trazendo uma base existente, configure a chave usada por essa base antes de publicar. O EduFlow usa essa chave para ler credenciais R2 e tokens da Meta que estão criptografados no banco. [Variáveis e secrets do Laravel Cloud](https://laravel.com/cloud/docs/secrets)

Em **Build commands**, instale a partir dos lockfiles e gere os assets. Mantenha os scripts do Composer ativos. O projeto usa o hook `post-autoload-dump` para preparar os assets do Filament.

```sh
node --version && \
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader && \
npm ci --include=dev --no-audit && \
npm run build && \
test -s public/build/manifest.json
```

Em **Deploy commands**, configure as migrations. Essa etapa roda no ambiente de destino antes da troca de tráfego. [Build e deploy de Laravel](https://laravel.com/cloud/docs/deploy-guides/laravel)

```sh
php artisan migrate --force --no-interaction
```

### Configurar fila, agendamento e domínio

1. Em **Background processes** do App ou de um Worker cluster, configure um processo **Laravel queue worker**. Ele usa a conexão `database` e a fila `default`. O EduFlow coloca o envio de novos leads à API de Conversões da Meta nessa fila quando a integração e o consentimento se aplicam. [Workers no Laravel Cloud](https://laravel.com/cloud/docs/workers#configuring-background-processes)
2. Ative o **Laravel Scheduler** em um único cluster com uma réplica. A tarefa instalada no EduFlow limpa objetos órfãos do R2 com mais de 24 horas. [Agendador do Laravel Cloud](https://laravel.com/cloud/docs/scheduled-tasks#enabling-the-task-scheduler)
3. Em **Settings → Deployments**, configure o health check HTTP para `/up`. Clique em **Deploy** e acompanhe o build, as migrations e o health check. Use o domínio `laravel.cloud` do ambiente para a validação inicial. Para usar um domínio próprio, anexe-o ao ambiente, publique os registros DNS informados pelo Cloud e aguarde a verificação do certificado HTTPS. Atualize `APP_URL`, aplique as configurações pendentes com um deploy e valide a URL final. [Health checks](https://laravel.com/cloud/docs/health-checks) · [Domínios e HTTPS](https://laravel.com/cloud/docs/domains)

### Criar o primeiro administrador

Após a migration, abra **Commands → Open console** no ambiente publicado. Execute o comando no terminal interativo e digite a senha no prompt oculto. O comando exige pelo menos 12 caracteres, com letras e números. [Console interativo](https://laravel.com/cloud/docs/environments#commands)

```sh
php artisan eduflow:admin admin@exemplo.com --name="Administrador EduFlow"
```

Em `/admin`, faça login e crie a escola e o curso inicialmente em rascunho. O primeiro deploy deixa o banco com o esquema, pronto para receber os cadastros pelo painel.

### Configurar o R2 da escola e publicar o curso

1. Selecione um bucket na mesma conta Cloudflare que administra a zona do domínio. Antes de expor o bucket, confirme que todos os objetos nele se destinam à leitura pública. Para produção, associe o domínio personalizado pelo painel depois da auditoria e mantenha `r2.dev` desativado. [Domínios públicos do R2](https://developers.cloudflare.com/r2/buckets/public-buckets/)
2. Em **Escolas → Armazenamento**, salve e valide o Account ID, o bucket e as credenciais **Object Read & Write** restritas ao bucket da escola. No ambiente do Laravel, defina `EDUFLOW_MEDIA_URL` com o domínio HTTPS de entrega e aponte `EDUFLOW_MEDIA_ZONE_ID` e `EDUFLOW_MEDIA_PURGE_TOKEN` para a zona com permissão de purge. Use o worker persistente do Laravel para remoção física e purge. [Credenciais S3 do R2](https://developers.cloudflare.com/r2/get-started/s3/#2-generate-api-credentials)
3. Configure CORS no R2 com origem `*`, métodos `GET` e `HEAD`, cabeçalho permitido `Range` e cabeçalhos expostos `Accept-Ranges`, `Content-Range`, `Content-Length`, `Content-Encoding` e `ETag`. Respeite o cache de objetos versionados e valide `206 Partial Content` para PDFs com cache frio e quente. [CORS no Cloudflare R2](https://developers.cloudflare.com/r2/buckets/cors/)
4. Cadastre mídias destinadas ao público. O acesso administrativo controla uploads e alterações. O estado da publicação controla a página e o cadastro controla o acesso ao leitor no site.

### Migrar os buckets existentes

Esta migração é opcional. Para executá-la, informe o destino com `EDUFLOW_R2_ENDPOINT`, `EDUFLOW_R2_BUCKET`, `EDUFLOW_R2_ACCESS_KEY_ID` e `EDUFLOW_R2_SECRET_ACCESS_KEY`. Preserve os IDs e a `APP_KEY` de origem e mantenha o bucket de destino privado. Faça backup do banco e dos objetos. O comando usa as configurações verificadas de cada escola para localizar as mídias. Pause gravações de mídia e os agendadores de limpeza durante a janela de corte.

```sh
php artisan eduflow:migrate-media --no-interaction
php artisan eduflow:migrate-media --apply=HASH_DO_INVENTARIO_APROVADO --no-interaction
```

Revise a lista antes de aplicar. O modo de auditoria confere referências, tipo, tamanho e SHA-256. Objetos sem referência no destino e conflitos de conteúdo bloqueiam a migração. A aplicação copia somente os arquivos referenciados, conferidos e aprovados, ou atualiza os metadados quando o destino já é o bucket de origem. A classificação do conteúdo para divulgação cabe ao responsável pelo acervo. Caso o bucket atual contenha arquivos alheios ou sem classificação, use um destino limpo e mantenha o original privado.

Associe o domínio após a auditoria final e teste entrega direta, Range e purge. Se o corte falhar antes da retomada das gravações, desative o novo domínio e restaure a versão anterior com seus buckets. Preserve as origens até concluir a validação. Para exclusões manuais no R2, faça purge do caminho pelo painel depois de remover o arquivo. [Purge por caminho](https://developers.cloudflare.com/cache/how-to/purge-cache/purge_by_prefix/)

Compare antes e depois com a mesma capa e o mesmo PDF, na mesma rede, com 20 amostras por cenário de cache. Registre mediana e p95 do primeiro byte e do tempo total, o primeiro desenho do PDF, o `CF-Cache-Status` e os bytes transferidos.

## Verificação do ambiente publicado

No console do Cloud, confira a versão do PHP, o suporte a WebP, os limites de upload e o estado das migrations e do agendador.

```sh
php --version
php -r 'var_export(function_exists("gd_info") && (gd_info()["WebP Support"] ?? false)); echo PHP_EOL;'
php -r 'echo "upload_max_filesize=".ini_get("upload_max_filesize").PHP_EOL."post_max_size=".ini_get("post_max_size").PHP_EOL;'
php artisan migrate:status --no-interaction
php artisan schedule:list --no-interaction
php artisan eduflow:prune-files --dry-run --no-interaction
```

O check de GD deve retornar `true`. O app aceita PDFs de até 20 MiB e imagens de até 5 MiB. Verifique um upload real próximo do limite pelo painel para cobrir PHP web, proxy e Livewire. O `post_max_size` precisa comportar o arquivo e o restante do formulário. [Extensões PHP no Laravel Cloud](https://laravel.com/cloud/docs/environments#php-extensions)

- Confirme que `/up` responde HTTP 200, que `/admin/login` abre com os estilos e que o curso publicado aparece em uma janela anônima.
- Valide um PDF público e uma apostila visual com várias páginas. Confira a navegação, o zoom, a retomada e a edição com upload. Em um PDF público, uma requisição com `Range: bytes=0-1023` à URL de mídia versionada do leitor deve retornar HTTP 206.
- Em um curso com captação ativa, confirme que o material reservado fica bloqueado para visitante anônimo e abre após o registro. Confira que checkout e preços seguem a configuração do curso.
- Confira ofertas após cadastro e modo híbrido, recusa/aceite de rastreamento, listagem/CSV de leads e preservação das UTMs no checkout real. Consentimento configurável, eventos e indicadores já existem no código; a ativação e validação no ambiente são etapas operacionais.
- Confira o worker e os logs de aplicação. Se usar a integração com a Meta, valide um cadastro de teste com consentimento e consulte `php artisan queue:failed --no-interaction` para investigar falhas de entrega.

## Deploys seguintes

1. Aprove a versão em homologação. Para mudanças de esquema, registre o commit em produção e confirme o ponto de restauração do MySQL antes de publicar.
2. Envie a revisão aprovada à branch configurada. Se **Push to deploy** estiver ligado, o push inicia a publicação. No fluxo manual, use **Deploy** ou a CLI. Escolha um gatilho por publicação. [Gatilhos e histórico de deploy](https://laravel.com/cloud/docs/deployments)
3. Acompanhe o deploy até o sucesso. Repita os testes rápidos de `/up`, `/admin/login`, leitura e acesso no ambiente de produção. Revise também os logs após a troca de tráfego.

Para usar a CLI, confirme os nomes da aplicação e do ambiente e consulte a ajuda da versão instalada. Ela não é dependência deste projeto. Se já houver instalação local, use `./vendor/bin/cloud`; caso contrário, a instalação global abaixo é uma opção na máquina do operador, sem alterar o Composer do projeto. [Laravel Cloud CLI](https://laravel.com/cloud/docs/api/cli.md#deploying)

```sh
composer global require laravel/cloud-cli
cloud auth -n
cloud deploy --help -n
cloud deploy:monitor --help -n
cloud deployment:logs --help -n
```

Após identificar o destino correto, o exemplo abaixo inicia a publicação e acompanha sua conclusão. `eduflow` e `production` são nomes ilustrativos. No monitoramento, use a identificação exigida pela ajuda da versão instalada para acompanhar a mesma tentativa; não presuma os dois argumentos posicionais do comando de deploy.

```sh
cloud deploy eduflow production --no-wait -n
cloud deploy:monitor -n
```

Se o deploy falhar, encontre o passo com erro em **Deployments** ou execute `cloud deployment:logs "$EDUFLOW_DEPLOYMENT_ID" --json -n` com o ID da tentativa. Em erros de build, confira Node, lockfiles e `public/build/manifest.json`. Em erros de migration, confira a conexão anexada e o primeiro erro SQL. Se o leitor retornar 404 ou 503, confira a publicação, o nível de acesso, a revisão da URL e a validação do R2 da escola.

## Recuperação

Associe os backups do MySQL às cópias dos objetos do R2 e mantenha uma cópia protegida da `APP_KEY`. Esses três recursos são necessários para recuperar um ambiente com mídias e credenciais criptografadas.

- **Falha antes da troca de tráfego.** Corrija o passo que falhou e publique a revisão corrigida. Confira o estado das migrations antes da nova tentativa se alguma alteração de esquema já tiver rodado.
- **Problema em uma versão já ativa.** Publique um commit corretivo ou uma reversão compatível com o banco em uso. Preserve o schema enquanto corrige o código. Para uma volta a uma versão anterior às apostilas visuais, desative o agendador antes da troca. A rotina antiga de limpeza desconhece as referências de `content_pages` e pode remover imagens válidas. A migration reversa também elimina essa tabela. A reversão da captação é recusada se houver leads, eventos ou conteúdo reservado, para evitar perda de dados. [Migration de páginas](../../database/migrations/2026_11_30_123642_create_content_pages_table.php) · [Migration de captação](../../database/migrations/2026_11_30_100651_add_course_capture.php) · [Limpeza de arquivos](../../app/Console/Commands/PruneOrphanedFiles.php)
- **Restauração de dados.** Restaure o backup em um novo cluster. Valide cadastros, a chave da aplicação e os objetos R2 correspondentes antes de apontar a aplicação para a base restaurada. Preserve o banco anterior para reconciliar os dados criados depois do ponto restaurado. [Restauração de MySQL](https://laravel.com/cloud/docs/resources/databases/laravel-mysql#restoring-from-backups)
