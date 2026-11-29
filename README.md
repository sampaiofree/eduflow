# EduFlow

Plataforma Laravel de páginas públicas de conversão educacional multi-escola. Especificações e referências visuais estão em `docs/`.

## Ambiente local

Requisitos: PHP 8.3+, Composer, Node 22.13+ e MySQL ou MariaDB compatível. O projeto atual utiliza PHP 8.5, Laravel 13 e Filament 5.

```sh
composer install
npm ci
cp .env.example .env
php artisan key:generate
```

Crie um banco vazio e configure `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` e `DB_PASSWORD` no `.env`. Use `DB_SOCKET` se a conexão local exigir socket. Defina `APP_URL` para o endereço do Herd ou do servidor local.

```sh
php artisan migrate
php artisan db:seed
npm run build
php artisan eduflow:admin seu-email@exemplo.com --name="Seu nome"
```

O último comando solicita uma senha de pelo menos 12 caracteres, com letras e números. Não há senha de administrador nos seeds. O piloto CR Cursos é criado em rascunho, com planos inativos e sem links ou mídias fictícias publicados.

Acesse `/admin`. Para desenvolvimento, use `composer run dev` ou execute `npm run dev` com o Herd atendendo a aplicação.

## Operação

- Superadministradores gerenciam escolas, contas e vínculos. Administradores de escola operam somente as escolas autorizadas.
- Se houver mais de uma escola, selecione o contexto no topo do painel antes de operar os cursos.
- No editor do curso, gerencie apostilas, aulas, certificados e planos. Importações exibem prévia antes de gravar; todos os novos itens importados começam em rascunho.
- Nas listas de conteúdos, selecione itens para publicar em lote. Para arrastar conteúdos, filtre primeiro o módulo; as setas movem cada item dentro do seu grupo.
- A prévia autenticada permite conferir as variantes visuais e mantém as compras desabilitadas.
- Em Escolas, informe o ID do Pixel da Meta para ativar `PageView`, `ViewContent` e `InitiateCheckout` nos cursos públicos da escola. O campo vazio desativa o Pixel.
- Cadastre o link HTTPS e as condições de entrega de cada plano. O botão público abre o link exatamente como cadastrado, sem integração de pagamentos.
- Revise preços e entrega na plataforma externa antes de publicar. Cópias exigem revisão comercial explícita.

Cada escola usa um bucket privado próprio no Cloudflare R2. Em **Escolas → Armazenamento**, cadastre um token S3 de leitura e escrita limitado ao bucket, teste a conexão e salve. Configure o CORS na conta Cloudflare conforme a orientação do painel. Uploads e novas publicações de cursos exigem uma configuração validada.

As rotas de mídia verificam a autorização a cada emissão de URL temporária. PDFs e imagens são carregados diretamente do R2. O leitor mantém a última página em `localStorage`, por documento e versão. Para recuperar mídias legadas após o corte ou a troca de bucket, copie manualmente os objetos mantendo as chaves cadastradas ou faça o reenvio pelo painel.

Uploads: até 20 PDFs por lote, 20 MB por PDF e 5 MB por imagem. Os limites ficam em `config/eduflow.php`; o PHP e o servidor HTTP também devem aceitar esses tamanhos. O upload temporário do Livewire aceita até 20 MB por arquivo.

Execute o agendador para limpar arquivos órfãos dos buckets vigentes após 24 horas:

```sh
php artisan schedule:work
php artisan eduflow:prune-files --dry-run
```

Antes de implantar, configure HTTPS e o agendador. Preserve a chave de criptografia da aplicação junto à estratégia de backup e restauração do banco. Cada escola gerencia o backup e a restauração dos objetos do próprio bucket.

## Verificação

```sh
php artisan test --compact
npm run build
npm run test:js
vendor/bin/pint --dirty --format agent
```

A suíte usa SQLite em memória e arquivos isolados. Homologar também o leitor, tela cheia, vídeos e barras fixas em Android, iPhone e navegador interno do WhatsApp.

## Adiados por decisão de escopo

Consentimento para rastreamento, coleta interna de eventos, métricas comerciais, UTMs, distribuição automática A/B e implantação em produção. O dashboard atual mostra a operação dos cursos. Não há alunos, matrículas, checkout interno, confirmação de pagamento ou emissão de certificados.
