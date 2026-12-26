
# Typper

![Typper Icon](icon.png)

Typper é um CMS minimalista baseado em arquivos Markdown, com painel web e linha de comando. Não usa banco de dados: os conteúdos são arquivos `.md` e as configurações, arquivos `.yml`.

## ✨ O que ele faz

- **Conteúdos em arquivos `.md`**, com categorias e subcategorias, tags, rascunhos e agendamento.
- **Painel web** com editor visual e em Markdown, prévia no tema do site, histórico de versões e lixeira.
- **Busca com `Ctrl+K`** (`⌘K` no Mac) por conteúdos, categorias, tags e comandos.
- **Biblioteca de mídia** que mostra onde cada imagem é usada.
- **Links que não quebram**: ao mudar um endereço, os links e as imagens dos textos são atualizados e o endereço antigo redireciona (301).
- **SEO**: descrição, Open Graph, cartão do Twitter/X e Google Analytics (GA4).
- **Backup, restauração e atualização** pelo próprio painel.

## 📋 Requisitos

- PHP 8.2 ou superior, com as extensões `mbstring` e `curl`
- Apache com `mod_rewrite` e `.htaccess` habilitado
- Extensão `zip`, para backup e atualização
- Extensão `gd` (opcional), para o [redimensionamento de imagens](#redimensionamento)

## 💻 Instalação

1. Baixe o `typper-release.zip` da [última release](https://github.com/laraantunes/typper/releases/latest) e extraia na pasta `htdocs`, `www`, `public_html` ou correspondente do seu servidor. Também funciona em uma subpasta.
2. Garanta que o PHP possa gravar nas pastas `contents`, `files`, `config`, `cache`, `media-cache` e `panel/data`.
3. Acesse `http://seusite.com/panel` e crie o seu usuário e senha.

Para instalar a partir do código-fonte, clone o repositório e execute `composer install`.

### 🐳 Com Docker

Com o Docker e o Docker Compose instalados, execute na raiz do projeto:

```bash
docker compose up -d --build
```

O site fica em `http://localhost:8088`. Conteúdos, configurações, temas, imagens e dados do painel ficam em volumes na sua máquina e não se perdem ao recriar o container.

## 🚀 Painel

O painel fica em `/panel`, funciona no computador e no celular e tem tema claro e escuro, independente do tema do site: ele segue o sistema até você escolher um. Ele é um **PWA**: pode ser instalado na tela inicial do celular ou no computador (Chrome/Edge).

| Tela | O que tem |
| --- | --- |
| **Conteúdos** | Lista por categoria, situação e tag; publicar, mover, duplicar e excluir vários de uma vez; lixeira |
| **Editor** | Modo visual, Markdown e prévia no tema; publicação, SEO, mídia e histórico |
| **Mídia** | Todas as imagens, com nome, descrição e onde aparecem; também dá para editar e excluir pelo editor |
| **Site e SEO** | Título, autoria, tema, metadados e Google Analytics, com prévia da busca e do link compartilhado |
| **Sistema** | Atualização, cache, modo manutenção, backup, verificações, redirecionamentos, sessões e senha |

Em **Sistema › Verificações**, um link para um endereço que não é do Typper pode aparecer como quebrado. Outros projetos em uma pasta do mesmo site são reconhecidos sozinhos; para os demais casos, clique em **Ignorar**.

### Como o editor salva

- **Rascunhos** são salvos sozinhos enquanto você escreve.
- Em um conteúdo **já publicado**, as alterações ficam guardadas só no painel até você clicar em **Atualizar**. Dá para descartá-las e voltar ao que está no ar.
- Conteúdos **agendados** entram no ar sozinhos na data escolhida, sem precisar de cron.

### Atalhos

| Atalho | Ação |
| --- | --- |
| `Ctrl+K` / `⌘K` | Buscar e executar comandos |
| `Ctrl+S` / `⌘S` | Salvar |

Na busca, comece com `>` para ver só comandos, `/` para categorias e `#` para tags. Os comandos levam a qualquer tela e fazem tarefas como limpar o cache, baixar o backup e verificar atualizações.

### Esqueci a senha

Apague o arquivo `panel/data/auth.enc` no servidor e acesse `/panel`: o Typper pede para criar o acesso de novo. Os conteúdos não são afetados.

## 🔄 Atualização

Em **Sistema › Verificar atualização**, pelo comando **Verificar atualizações** do `Ctrl+K` ou pelo terminal com `php typper.php update`. Conteúdos, imagens, configurações e temas próprios não são alterados.

**Da versão 1.x para a 2.0:** não é preciso converter nada, os arquivos e os temas continuam os mesmos. Como o painel 1.x não faz backup, copie antes as pastas `contents`, `files`, `config` e `themes`. Os arquivos antigos do painel são removidos quando ele é aberto pela primeira vez.

## 📝 Formato dos conteúdos

Cada conteúdo é um arquivo em `contents/`, e o caminho dele é o endereço no site: `contents/blog/ola-mundo.md` abre em `/blog/ola-mundo`. O conteúdo `home` é a página inicial, a menos que o tema tenha um `home.php`.

O arquivo começa com os metadados em YAML, separados do texto por `===`:

```markdown
title: "Olá, mundo"
type: post
tags: [php, markdown]
published: true
publishAt: 2027-01-15T09:00:00-03:00
meta:
    description: Meu primeiro post no Typper.
===

Texto em **Markdown**.
```

| Campo | Para que serve |
| --- | --- |
| `title` | Título |
| `type` | `post` ou `page` |
| `tags` | Lista de tags |
| `published` | `false` deixa como rascunho, visível só para quem entrou no painel |
| `publishAt` | Opcional. Com `published: true`, só aparece a partir desta data |
| `creationDate`, `publicationDate` | Opcionais. Datas usadas pelos temas |
| `meta` | Opcional. `description` e outros campos que o seu tema queira usar |

As categorias ficam em `config/categories.yml` e as configurações do site em `config/site.yml`. Editou um arquivo direto no servidor? Limpe o cache pelo painel ou com `php typper.php --clear`.

## 🎥 Vídeos e conteúdos incorporados

No editor, o botão **Incorporar Conteúdo** aceita um link do YouTube, um link qualquer ou o código HTML fornecido pelo serviço.

Em Markdown, use um bloco entre `$$`, com o nome da plataforma e o **ID do vídeo**:

```markdown
$$youtube
aBcD1234ZxY
$$
```

As plataformas são `youtube`, `vimeo`, `youku`, `bilibili` e `qq`. Para um arquivo de vídeo, use `mp4` com o endereço dele:

```markdown
$$mp4
https://seusite.com/caminho/para/video.mp4
$$
```

Para qualquer outro serviço, use `embed` com o HTML:

```markdown
$$embed
<iframe src="https://exemplo.com/widget"></iframe>
$$
```

<a id="redimensionamento"></a>

## 🖼️ Redimensionamento de imagens

Adicione `?resize=LARGURA` ao endereço de uma imagem da pasta `files` para servir uma versão menor. `&quality=70` é opcional e define a qualidade:

```markdown
![Minha imagem](/files/blog/ola-mundo/foto.jpg?resize=800&quality=70)
```

Precisa da extensão `gd` do PHP. Sem ela, a imagem original é exibida.

## 🎨 Temas

Um tema é uma pasta em `themes/`, escolhida em **Site e SEO**:

| Arquivo | Quando é usado |
| --- | --- |
| `header.php`, `footer.php` | Em volta de todas as páginas, menos de `home.php` e `maintenance.php` |
| `content.php` | Um conteúdo (`$content`) |
| `category.php` | Uma categoria (`$category`, com `$category->getContents()`) |
| `tag.php` | Uma tag (`$tag`, com `get_contents_by_tag($tag)`) |
| `not_found.php` | Página não encontrada |
| `home.php` | Opcional. Página inicial, se não houver um conteúdo `home` |
| `maintenance.php` | Opcional. Aviso do modo manutenção |
| `screenshot.png` | Opcional. Imagem do tema no painel |

Funções úteis: `config('siteTitle')`, `auto_seo($content, $category)`, `ga_analytics()` e `get_uncategorized_contents()`. O tema `default` serve de ponto de partida; copie a pasta com outro nome, porque ele é substituído nas atualizações.

## ⌨️ Linha de comando

Execute na raiz do projeto:

| Comando | O que faz |
| --- | --- |
| `php typper.php make:post [endereço] --category="blog"` | Cria um post, como rascunho |
| `php typper.php make:page [endereço] --category="blog"` | Cria uma página, como rascunho |
| `php typper.php list:posts --category="blog"` | Lista os posts da categoria, ou os sem categoria |
| `php typper.php list:pages --category="blog"` | Lista as páginas da categoria, ou as sem categoria |
| `php typper.php make:category [endereço] --title="Nome" --desc="Descrição"` | Cria uma categoria. Use `blog/temas` para uma subcategoria |
| `php typper.php edit:category [endereço] --title="Nome" --slug="novo-endereco"` | Edita uma categoria. Ao mudar o endereço, o antigo redireciona |
| `php typper.php list:categories` | Lista as categorias |
| `php typper.php site --title="Meu site" --author="Autoria" --theme="default"` | Altera as configurações do site |
| `php typper.php update` | Atualiza o Typper |
| `php typper.php version` | Mostra a versão instalada |
| `php typper.php --clear` | Limpa o cache |
| `php typper.php delete [arquivo]` | Limpa o cache de um conteúdo |

## 🛠️ Tecnologias

- [PHP 8.2+](https://php.net/)
- [Composer](https://getcomposer.org/)
- [ParsedownExtra](https://github.com/erusev/parsedown-extra)
- [Toast UI (TUI) Editor 3.x](https://ui.toast.com/tui-editor)
- [Cocur Slugify](https://github.com/cocur/slugify)

## 💌 Contribuições

Contribuições são bem-vindas! Sinta-se à vontade para enviar um Pull Request.

## 📝 Licença

Este projeto está sob licença GPL-3.0.

## 👩‍💻 Sobre a Autora

Conheça mais sobre mim e sobre meus projetos em: [laralabs.dev](https://laralabs.dev)!
