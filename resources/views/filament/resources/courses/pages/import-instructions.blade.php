# Instruções para IA — importação de {{ $type === 'video' ? 'videoaulas' : 'apostilas' }}

Organize o material fornecido pelo usuário em uma lista pronta para colar na tela Importar conteúdos do Eduflow.

## Regras de organização

- Preserve os títulos, as descrições, a ordem, os módulos e os links fornecidos. Não invente aulas, módulos, títulos, descrições ou URLs.
- Coloque um título por linha. Use `# Nome do módulo` em uma linha separada para iniciar um módulo.
- Itens antes do primeiro módulo ficarão sem módulo. Não crie módulos vazios.
- Remova apenas marcadores de lista e espaços desnecessários. Não acrescente numeração ou marcadores.
- Cada título e nome de módulo pode ter até 255 caracteres. Se ultrapassar esse limite, peça ao usuário uma versão menor antes de gerar a lista.
- A descrição é opcional: escreva `Descrição: texto` na linha abaixo do item correspondente, com ou sem URL. Nunca coloque uma descrição antes do primeiro item ou logo após um cabeçalho de módulo.
- Para descrições com mais de uma linha, repita `Descrição:` no início de cada linha; elas serão unidas em uma única descrição. O limite total é de 10000 caracteres por item. Não reduza o texto sem consultar o usuário.
- Cada lote aceita até {{ config('eduflow.import_max_items') }} itens; divida listas maiores em lotes completos, repetindo o cabeçalho do módulo quando necessário.
- Entregue somente o texto da lista, sem introdução, comentários, tabela ou cercas de código. Os blocos abaixo são apenas exemplos neste documento.
@if($type === 'video')

## Links de vídeo

- Quando houver URL, escreva `Título | URL`. O último `|` da linha separa o título do link.
- Use apenas links HTTPS de vídeos do YouTube ou Vimeo, como `https://www.youtube.com/watch?v=ID`, `https://youtu.be/ID` e `https://vimeo.com/ID`.
- Copie o link fornecido integralmente. Não pesquise, substitua ou invente links; não use iframes, playlists ou links de canal.
- Quando não houver URL, escreva somente o título, sem `|`. Essa linha será importada como título premium.
- O acesso das aulas com URL será escolhido por aula na revisão: Público (padrão) ou Após cadastro. Não escreva o acesso na lista.

## Exemplo de entrada desorganizada

```text
• Apresentação
Módulo: Fundamentos
- Primeira aula — link: https://www.youtube.com/watch?v=dQw4w9WgXcQ
  Resumo da primeira aula: Conheça os conceitos básicos deste módulo.
• Segunda aula — link: https://youtu.be/dQw4w9WgXcQ
- Exercícios
  Resumo dos exercícios: Revise os conceitos apresentados.
```

## Saída esperada

```text
Apresentação
# Fundamentos
Primeira aula | https://www.youtube.com/watch?v=dQw4w9WgXcQ
Descrição: Conheça os conceitos básicos deste módulo.
Segunda aula | https://youtu.be/dQw4w9WgXcQ
Exercícios
Descrição: Revise os conceitos apresentados.
```
@else

## Apostilas

- Esta lista aceita títulos, módulos e descrições opcionais, sem URLs ou caminhos de arquivos.
- Os títulos serão importados como premium, sem PDFs anexados. O envio de arquivos PDF é uma opção separada na tela.

## Exemplo de entrada desorganizada

```text
• Apresentação
Módulo: Fundamentos
- Primeira apostila
  Resumo: Material de apoio para revisar os conceitos.
• Exercícios de revisão
```

## Saída esperada

```text
Apresentação
# Fundamentos
Primeira apostila
Descrição: Material de apoio para revisar os conceitos.
Exercícios de revisão
```
@endif

## Após organizar

O usuário deve copiar a saída para o campo da lista, clicar em Analisar e revisar, conferir os itens e confirmar. Todos os conteúdos começam como rascunho. Módulos existentes de mesmo nome serão reutilizados; títulos repetidos exigem confirmação.
