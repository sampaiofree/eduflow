# Painel administrativo

**Revisão:** 30/11/2026. **Base:** painel Filament implementado. Voltar ao [índice](../README.md).

## 1. Acesso e navegação

O painel único fica em `/admin`, em português, com valores em reais. Use uma conta administrativa ativa. O perfil permite alterar nome, e-mail e senha; não concede papéis ou escolas. As regras de acesso também são verificadas no servidor, inclusive em arquivos, importações, ações e widgets.

| Área | Operação |
|---|---|
| Dashboard | Situação dos cursos e indicadores de conversão da escola selecionada. |
| Escolas | Marca, contatos, avisos, rastreamento e padrões de apresentação. |
| Armazenamento | Credenciais e teste do bucket R2 da escola em contexto; também acessível pela edição da escola. |
| Cursos / Produtos | Conteúdos, certificados, planos, apresentação, captação e publicação. |
| Leads | Consulta, filtros, WhatsApp autorizado e exportação CSV. |
| Administradores | Contas, tipo, status e vínculos; gestão restrita ao superadministrador. |

Selecione a escola no topo se houver várias disponíveis. Com uma escola disponível, o contexto é resolvido automaticamente. Superadministradores podem operar todas, mas cursos, leads e indicadores continuam delimitados pela escola selecionada. Um administrador de escola pode editar a escola autorizada; criação de escolas e gestão de contas ficam com o superadministrador.

Evidências: [painel](../../app/Providers/Filament/AdminPanelProvider.php), [contexto](../../app/Services/SchoolContext.php) e [policies](../../app/Policies).

## 2. Configurar uma escola

Cadastre nome, slug, cores, suporte, dados legais, termos e privacidade. Depois configure o armazenamento para enviar logo e mídias. O slug aceita letras minúsculas, números e hífen; nomes reservados em [configuração](../../config/eduflow.php) não podem ser usados.

Em **Armazenamento**, informe Account ID, bucket, Access Key ID e Secret Access Key de um token S3 restrito ao bucket privado. Use **Testar conexão** e então salve. Credenciais ficam criptografadas; alterações só se aplicam após validação e confirmação. Uma edição antiga não pode substituir silenciosamente uma configuração mais recente. O painel orienta o CORS; ele deve ser aplicado no Cloudflare.

O app usa o bucket vigente da escola. Trocar o bucket não copia objetos antigos. Antes da troca, prepare a cópia mantendo as chaves ou planeje reenviar as mídias e valide os arquivos. Sem configuração validada, é possível editar rascunhos e ofertas, mas uploads e novas publicações ficam bloqueados.

### Apresentação e textos

| Configuração | Escolhas e comportamento |
|---|---|
| Inicial | `comercial` (padrão) ou `minimalista`. |
| Planos | `completos` (padrão) ou `compactos`. |
| Certificados | `grade` (padrão) ou `lado-a-lado`. |
| Herança | Curso sem escolha própria usa o padrão da escola. |
| Aplicar a todos | Ao mudar padrões, substitui as escolhas individuais dos layouts alterados. |
| Somente novos | Preserva a aparência dos cursos existentes, fixando neles o padrão anterior quando herdado. |

A confirmação do alcance aparece ao salvar uma mudança de layout. Cancelar mantém as alterações sem gravar. Aviso de rodapé e aviso da aba Planos são opcionais; esvaziar o aviso de compra da escola oculta o texto herdado. O curso pode substituir título e descrição de Planos e Certificados; descrição vazia pode ocultar o texto, enquanto valor não definido usa o padrão/herança.

Configure Pixel e token Meta somente se a escola usar rastreamento. **Exibir aviso** permite um aviso informativo; **Aguardar aceite para rastrear** oferece aceitar/recusar e bloqueia rastreamento até o aceite. Sem exigir aceite, rastreamento pode iniciar antes da confirmação do aviso. Esses controles são independentes da autorização opcional de contato comercial no cadastro.

## 3. Criar e editar cursos

Na escola correta, crie o curso com nome e slug sugerido; ele começa em rascunho. A descrição e a apresentação podem ser preenchidas no formulário inicial. Na edição há configurações de captação, rastreamento, capa opcional e barra comercial, além das relações Apostilas, Videoaulas, Certificados e Planos.

- A capa recomenda 960 × 540 px, aceita JPG, PNG ou WebP estático de até 5 MiB e aparece na variante comercial, inteira. Sem capa, o cabeçalho é textual. A logo, se desejada dentro da arte, deve fazer parte do arquivo.
- O Pixel do curso substitui o da escola. Se houver Pixel próprio, o envio de `Lead` usa também o token próprio do curso; não basta contar com o token escolar nesse caso. Deixar o campo de token em branco na edição preserva a credencial existente.
- A barra comercial aceita chamada de até 80 caracteres e botão de até 32. Campos vazios voltam aos padrões “Invista no seu futuro” e “Ver planos”; preço e destino continuam determinados pelo plano e pela aba Planos.
- A captação permite ofertas após cadastro ou imediatamente. Personalize título, descrição, botões, rótulos e confirmação. A chamada ao lado do botão da barra de cadastro é opcional; vazia, mostra apenas o botão. Publicação com captação requer privacidade e material reservado publicado.

### Apostilas e videoaulas

Cadastre título, módulo opcional, acesso e status. Use **Nova apostila**/edição de apostila para um PDF ou conjunto de páginas em imagens. Materiais pagos são prévias sem upload pago. Para publicar conteúdo público ou após cadastro, conclua o envio do arquivo/páginas ou informe um vídeo válido.

No editor visual, imagens podem ser adicionadas, substituídas, excluídas e reordenadas. Revise a ordem natural dos nomes antes de salvar. Páginas preparadas têm validade de 120 minutos e vínculo com usuário, edição e versão do armazenamento; se expirarem ou o bucket mudar, reenvie. A edição incompleta não deve substituir a versão anterior publicada. Trocas PDF/Visual pedem confirmação e preservam a identidade do material.

Para títulos em lote, use **Importar lista**, com um título por linha e cabeçalhos `#`:

```text
Apresentação
# Fundamentos
Perfil profissional
Comunicação empresarial
# Rotinas
Organização de documentos
```

Analise, confira módulos e duplicidades, confirme repetições intencionais e então importe. Os novos títulos ficam pagos e em rascunho, sem links. Não há importação Excel, scraping ou IA.

O upload em lote de PDFs permite revisar títulos, módulo e nível de acesso público/após cadastro, corrigir falhas e repetir apenas o necessário. Itens gravados começam em rascunho. Limites: 20 arquivos, 20 MiB por PDF; listas de texto, 500 itens. Esses limites também dependem do PHP e do Livewire.

Módulos de apostilas e vídeos são independentes. Crie, renomeie e reordene dentro da seção; remover um módulo move os itens para a lista sem módulo. Para arrastar conteúdos, filtre primeiro o módulo. As setas respeitam o grupo atual; mover entre módulos é uma operação própria. Publicação em lote passa pelas mesmas validações do cadastro individual.

### Certificados

Cadastre nome, horas, descrição, requisitos, imagens, rótulos, ordem e status. Há até seis imagens por certificado. Não use documentos com dados pessoais reais. Para publicar, é preciso ao menos uma imagem, requisitos preenchidos e plano ativo vinculado. Sem plano ativo, o certificado deixa de aparecer publicamente.

Os requisitos são validados, mas ainda não aparecem no card público: [P01](../pendencias.md#p01--requisitos-de-certificação-na-página-pública). Não trate o preenchimento como comprovação de que foram comunicados ao visitante.

### Planos

Cadastre nome, preço em reais, benefícios, certificados, botão, checkout HTTPS, entrega e status. O banco persiste centavos inteiros. Plano ativo exige checkout e informação de entrega; URLs com credenciais ou formato inseguro são rejeitadas. Certificados associados aparecem automaticamente no card, sem repetir seu cadastro em benefícios manuais.

Ordene os planos e escolha, independentemente, o recomendado e o plano da barra. É possível não escolher recomendado. A barra usa o selecionado ativo ou o primeiro ativo na ordem. Vender somente certificação usa o mesmo cadastro de plano.

Confira preço, entrega e certificados na plataforma externa antes de ativar. Nenhuma edição no EduFlow atualiza o checkout externo.

## 4. Conferir, publicar e duplicar

1. Configure o R2 e complete conteúdo/ofertas.
2. Publique os registros desejados e confira as abas derivadas dos itens elegíveis.
3. Abra a **Prévia**. Compare inicial, planos e certificados; em captação, confira antes e após cadastro. Os botões de compra ficam desabilitados e não há rastreamento de produção.
4. Publique o curso. A operação valida escola ativa, storage, mídias, privacidade quando necessária, planos e vínculos. Curso apenas gratuito é permitido; o dashboard sinaliza ausência de oferta comercial.
5. Confira a página pública em uma sessão sem autenticação administrativa, incluindo cadastro e compra externa quando aplicáveis.

O editor reúne ações de publicar, despublicar, arquivar, duplicar e abrir a página pública. Despublicar e arquivar retiram novos acessos públicos. A duplicação cria um rascunho independente na mesma escola, copia arquivos/relações e exige confirmação de revisão comercial antes de publicar. Métricas e leads não são duplicados; o token Meta do curso também não é copiado.

Falhas de cópia de mídia têm limpeza dos arquivos já criados. Alterações de curso, registros e contas geram logs de operação, sem uma tela própria de auditoria. Não há duplicação entre escolas ou migração automática de bucket.

## 5. Leads e indicadores

**Leads** mostra nome, WhatsApp normalizado, curso inicial, interesses, origem/campanha, cadastro, último acesso e autorização de contato. Filtre por curso, período, origem, campanha e autorização. **Abrir WhatsApp** aparece apenas para contato autorizado e abre o serviço externo; não dispara mensagens automaticamente.

**Exportar CSV** usa o resultado filtrado e ordenado da escola atual, incluindo as cinco UTMs, com proteção contra interpretação de fórmulas. A exportação é registrada em log. Não há telas de criação, edição ou exclusão de leads nem procedimento administrativo de revogação de token no recurso atual; veja [P03](../pendencias.md#p03--retenção-e-gestão-do-ciclo-de-vida-dos-dados).

O dashboard mostra a escola atual, cursos publicados, rascunhos, atalhos e tabela operacional. **Conversão por curso** filtra curso, período (últimos sete dias como padrão) e origem UTM. Exibe visitas, sessões observadas, materiais abertos, interesse pago/certificado, visualizações de Planos, leads, interesses e saídas para checkout, com taxas de captação/saída e detalhe por plano.

As contagens de materiais e interesse são agregadas; não existem colunas separadas de PDF versus vídeo ou pago versus certificado. Sessões e eventos são observações parciais, não alunos únicos ou compras. Não há faturamento, CAC, ticket médio, ROAS ou receita atribuída.

## 6. Critérios administrativos

Os critérios A01–A12 do anexo anterior ficam consolidados abaixo. Testes referenciados são evidências escritas, sem declaração de execução nesta revisão.

| Critérios | Cobertura ou validação |
|---|---|
| Isolamento e criação curta (A01–A02) | [Administração](../../tests/Feature/AdministrationTest.php). |
| Importação, uploads, módulos e ordenação (A03–A05) | [Importação](../../tests/Feature/ContentImportTest.php), [arquivos](../../tests/Feature/FileOperationsTest.php), [ações](../../tests/Feature/AdministrativeActionsTest.php). |
| Validação de mídia e associações (A06–A08) | [Integridade](../../tests/Feature/CourseIntegrityTest.php), [certificados](../../tests/Feature/CertificateFlowTest.php). |
| Prévia, publicação e duplicação (A09–A10) | [Página pública](../../tests/Feature/PublicCourseTest.php), [integridade](../../tests/Feature/CourseIntegrityTest.php). |
| Indicadores e operação sem editar código (A11–A12) | [Captação](../../tests/Feature/CourseCaptureTest.php); homologar a publicação completa com dados reais. |
