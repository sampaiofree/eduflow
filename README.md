# EduFlow

Plataforma Laravel de páginas públicas de conversão educacional multi-escola, com materiais públicos ou liberados por cadastro, captação de leads e ofertas com checkout externo.

A [documentação](docs/README.md) reúne especificação atual, painel, design system, arquitetura e operação. O [relatório de pendências](docs/pendencias.md) distingue recursos ausentes, divergências e homologação ainda não comprovada. Revisão documental: 30/11/2026, considerando o diretório de trabalho atual.

## Ambiente local

Use PHP 8.5 com GD/WebP, Composer, Node 22.13+ e MySQL ou MariaDB compatível. O projeto utiliza Laravel 13 e Filament 5; o requisito direto de PHP no Composer é `^8.3`. Consulte o [guia completo de ambiente local](docs/operacao/ambiente-local.md).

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

## Deploy

O [guia de deploy no Laravel Cloud](docs/operacao/deploy.md) cobre o primeiro ambiente, a configuração por escola, as atualizações e a recuperação. O procedimento documentado não comprova que produção esteja implantada.

## Operação

- Superadministradores gerenciam escolas, contas e vínculos. Administradores de escola operam somente as escolas autorizadas.
- Se houver mais de uma escola, selecione o contexto no topo do painel antes de operar os cursos.
- No editor do curso, gerencie apostilas, aulas, certificados e planos. Importações exibem prévia antes de gravar; todos os novos itens importados começam em rascunho.
- Nas listas de conteúdos, selecione itens para publicar em lote. Para arrastar conteúdos, filtre primeiro o módulo; as setas movem cada item dentro do seu grupo.
- A prévia autenticada permite conferir as variantes visuais e mantém as compras desabilitadas.
- Configure a captação para reservar materiais após cadastro de nome e WhatsApp. O modo híbrido mantém as ofertas visíveis antes do cadastro; conteúdo pago continua com entrega externa.
- Consulte e exporte leads da escola no painel. A abertura do WhatsApp fica disponível para quem autorizou contato comercial.
- Configure aviso/consentimento e Pixel Meta na escola, com override opcional no curso. Há eventos internos, indicadores e UTMs. O envio de `Lead` pela API de Conversões depende do token correspondente e de um worker de fila.
- Cadastre o link HTTPS e as condições de entrega de cada plano. O botão público passa pela rota de saída, preservando parâmetros do checkout e acrescentando UTMs permitidas quando autorizado, sem integração de pagamentos.
- Revise preços e entrega na plataforma externa antes de publicar. Cópias exigem revisão comercial explícita.

Cada escola usa um bucket privado próprio no Cloudflare R2. Em **Escolas → Armazenamento**, cadastre um token S3 de leitura e escrita limitado ao bucket, teste a conexão e salve. Configure o CORS na conta Cloudflare conforme a orientação do painel. Uploads e novas publicações de cursos exigem uma configuração validada.

O EduFlow autoriza e entrega PDFs e apostilas visuais por imagens pelas rotas do leitor. A última página fica em `localStorage`, por escola, curso, documento e versão. Para recuperar mídias legadas após o corte ou a troca de bucket, copie os objetos mantendo as chaves cadastradas ou faça o reenvio pelo painel.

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

A suíte usa SQLite em memória e arquivos isolados. Homologar também leitura, zoom, retomada, cadastro, vídeos e barras fixas em Android, iPhone e navegador interno do WhatsApp. As limitações atuais dos controles do leitor estão no relatório de pendências. Execute Pint quando houver alterações PHP.

## Limites atuais

Consentimento configurável, eventos internos, indicadores, UTMs, captação e layouts manuais já têm implementação. Distribuição automática A/B e atribuição de compras externas não estão implementadas. Não há área de aluno, matrículas, checkout interno, confirmação de pagamento ou emissão de certificados. Configuração externa e situação de produção precisam ser verificadas no ambiente correspondente.
