# EduFlow

Plataforma educacional multi-escola com páginas de conversão, captação de leads, área de membros, matrículas e emissão de certificados. A compra ocorre em checkout externo; a matrícula libera os conteúdos e certificados vinculados ao plano dentro do EduFlow.

A [documentação](docs/README.md) descreve a implementação local revisada em **12/12/2026**. Consulte [pendências e divergências](docs/pendencias.md) para recursos ausentes e validações ainda necessárias.

## Ambiente local

Use PHP 8.5 com GD/WebP e FreeType, Composer, Node 22.13+ e MySQL/MariaDB. Laravel 13 e Filament 5 estão instalados; o requisito direto de PHP no Composer é ^8.3. Veja o [guia local](docs/operacao/ambiente-local.md).

Em uma instalação nova, sem .env existente:

```sh
composer install --no-interaction
npm ci
cp .env.example .env
php artisan key:generate --no-interaction
```

Configure a conexão DB_* e APP_URL no .env; crie um banco vazio e então execute:

```sh
php artisan migrate --no-interaction
php artisan db:seed --no-interaction
npm run build
php artisan eduflow:admin seu-email@exemplo.com --name="Seu nome"
```

O comando de administrador solicita senha de pelo menos 12 caracteres, com letras e números. O seed padrão cria o piloto CR Cursos em rascunho, com planos inativos, sem administrador nem links de compra fictícios.

Acesse /admin. Com Herd atendendo PHP, use npm run dev; composer run dev também está disponível.

## Operação atual

- Escolas têm identidade, administradores, armazenamento R2 e integrações próprios. Selecione a escola no topo do painel.
- Cursos oferecem apresentação/vitrine, cadastro gratuito, apostilas por imagens, vídeos YouTube/Vimeo, planos e certificados.
- O cadastro gratuito usa nome e WhatsApp e libera somente materiais reservados. O login do aluno usa e-mail ou WhatsApp e senha, em /{escola}/login.
- Conteúdos pagos são vinculados a planos; matrículas ativas acumulam direitos. O painel permite matrícula manual, revogação e reenvio de acesso.
- Em Escolas → Integrações, configure SMTP, Chait e token da API de matrícula. Webhooks de matrícula têm teste de JSON, mapeamento de campos e cadastro de ofertas externas.
- POST /api/v1/enrollments recebe matrículas autenticadas por token; POST /api/v1/webhooks/enrollment/{key} processa uma ou várias ofertas mapeadas. Esses endpoints não processam o pagamento.
- Planos podem apresentar upsell antes da saída para checkout. O preço e a entrega devem corresponder à plataforma externa.
- Certificados podem usar modelo padrão da escola ou personalizado. O aluno confere nome, CPF opcional e datas, emite PNG e baixa o documento. O QR leva à verificação pública.
- O painel lista certificados emitidos e permite desativar/reativar o mesmo documento. A emissão não exige prova ou progresso pedagógico.

Configure R2 e teste a conexão antes de enviar mídias ou publicar. Há URL pública opcional para imagens: arquivos acessíveis por ela podem continuar disponíveis por link direto. A área de membros autoriza suas rotas de mídia; modelos de emissão e documentos definitivos são criptografados no storage.

Mantenha worker de fila e agendador ativos para avisos de matrícula, recuperação de senha, Meta quando configurada, reconciliação Chait e limpeza de órfãos. Preserve banco, APP_KEY e objetos R2 nos backups.

## Verificação e publicação

```sh
php artisan test --compact
npm run test:js
npm run build
```

Execute vendor/bin/pint --dirty --format agent quando modificar PHP. A revisão documental não executou essas suítes nem alterou código, lógica, dependências ou banco.

Veja [deploy e recuperação](docs/operacao/deploy.md). Produção, entrega SMTP/Chait/Meta, checkout real, QR em impressão e aparelhos reais precisam de homologação no ambiente correspondente.
