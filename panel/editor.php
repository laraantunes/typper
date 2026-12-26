<?php
// editor.php - Escreve um conteúdo
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';
require_login();

use Typper\ContentStore;

$path = is_string($_GET['path'] ?? null) ? trim($_GET['path'], '/') : (is_string($_GET['slug'] ?? null) ? trim($_GET['slug'], '/') : ''); // "slug": links from 1.x
$content = $path !== '' && ContentStore::valid($path) ? ContentStore::read($path) : null;
if ($path !== '' && !$content) {
    header('Location: index.php');
    exit;
}

$text = fn($key) => is_string($_GET[$key] ?? null) ? $_GET[$key] : '';
$data = $content ?? ['path' => '', 'slug' => '', 'category' => $text('category'), 'title' => $text('title'), 'type' => 'post', 'tags' => [], 'status' => 'draft', 'publishAt' => '', 'description' => '', 'body' => '', 'version' => ''];
unset($data['blocks'], $data['meta']);
$data['saved_status'] = $data['status'];
$autosaved = $content ? ContentStore::autosaved($path) : null;
if ($autosaved) {
    $data = $autosaved + $data;
}

panel_head($content ? $data['title'] : 'Novo conteúdo', '
    <link rel="stylesheet" href="https://uicdn.toast.com/editor/latest/toastui-editor.min.css">
    <link rel="stylesheet" href="https://uicdn.toast.com/editor/latest/theme/toastui-editor-dark.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/themes/prism-tomorrow.min.css">
    <link rel="stylesheet" href="https://uicdn.toast.com/editor-plugin-code-syntax-highlight/latest/toastui-editor-plugin-code-syntax-highlight.min.css">
    <link rel="stylesheet" href="https://uicdn.toast.com/tui-color-picker/latest/tui-color-picker.min.css">
    <link rel="stylesheet" href="https://uicdn.toast.com/editor-plugin-color-syntax/latest/toastui-editor-plugin-color-syntax.min.css">');
?>
<body class="editor-page">
<header class="ed-head">
    <a class="ib" href="index.php" aria-label="Voltar aos conteúdos" title="Voltar aos conteúdos"><?= icon('back') ?></a>
    <span class="ed-path mono" id="path"></span>
    <span class="muted ed-status" id="status" role="status"></span>
    <button type="button" class="btn" data-palette aria-label="Buscar ou executar comando"><?= icon('search') ?><kbd data-mod-k>Ctrl K</kbd></button>
    <button type="button" class="ib ed-theme" data-toggle-theme title="Mudar tema do painel" aria-label="Mudar tema do painel (claro ou escuro)"><?= icon('theme') ?></button>
    <div class="tabs" id="modes" role="group" aria-label="Modo do editor" style="flex:none"></div>
    <button type="button" class="btn" id="toggle-side" aria-expanded="true" aria-controls="details">Detalhes</button>
    <button type="button" class="btn" id="save">Salvar rascunho</button>
    <button type="button" class="btn primary" id="publish">Publicar</button>
</header>
<div class="ed-body">
    <main class="ed-main">
        <div class="notice" id="pending" hidden>Você tem alterações que ainda não estão no site. <button type="button" class="tag" id="discard">Descartar e voltar ao que está no ar</button></div>
        <input type="text" class="ed-title" id="title" aria-label="Título" placeholder="Título" value="<?= h($data['title']) ?>" autocomplete="off">
        <div id="editor"></div>
        <iframe id="preview" title="Prévia no tema do site" hidden></iframe>
    </main>
    <aside class="ed-side" id="details" aria-label="Detalhes">
        <button type="button" class="ib ed-close" id="close-side" aria-label="Fechar detalhes">×</button>
        <div class="tabs" id="side-tabs"></div>
        <div class="stack" data-panel="publish">
            <fieldset>
                <legend>Situação</legend>
                <label class="check"><input type="radio" name="status" value="draft"><span><strong>Rascunho</strong><small>Só você vê, pelo painel</small></span></label>
                <label class="check"><input type="radio" name="status" value="published"><span><strong>Publicado</strong><small>Visível para todo mundo</small></span></label>
                <label class="check"><input type="radio" name="status" value="scheduled"><span><strong>Agendado</strong><small>Entra no ar sozinho na data escolhida</small></span></label>
            </fieldset>
            <div id="schedule" hidden><label for="publish-at">Publicar em</label><input class="input" type="datetime-local" id="publish-at"></div>
            <div><label for="category">Categoria</label><select class="input" id="category"></select></div>
            <div><label for="slug">Endereço</label><div class="inline"><input class="input mono" id="slug" value="<?= h($data['slug']) ?>" autocomplete="off" spellcheck="false"><button type="button" class="btn" id="slug-refresh" title="Criar a partir do título">Do título</button></div><p class="help" id="slug-help"></p></div>
            <div><label for="tag">Tags</label><div class="chips" id="tags"></div><form class="inline" id="tag-form"><input class="input" id="tag" placeholder="Nova tag" autocomplete="off" list="all-tags"><button class="btn">Adicionar</button></form><datalist id="all-tags"></datalist></div>
            <div><label for="type">Tipo</label><select class="input" id="type"><?php foreach (array_unique(['post', 'page', $data['type']]) as $type): ?><option value="<?= h($type) ?>"<?= $data['type'] === $type ? ' selected' : '' ?>><?= h(['post' => 'Post', 'page' => 'Página'][$type] ?? $type) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="stack" data-panel="seo" hidden>
            <div><label for="description">Descrição para buscadores</label><textarea class="input" id="description" rows="4"><?= h($data['description']) ?></textarea><p class="help" id="description-help"></p></div>
            <div><h2 class="label">Como aparece na busca</h2><div class="serp card" style="padding:14px"><div class="muted" id="serp-url"></div><div class="serp-title" id="serp-title"></div><div id="serp-text"></div></div></div>
        </div>
        <div class="stack" data-panel="media" hidden>
            <div class="buttons"><label class="btn"><?= icon('up') ?>Enviar imagem<input type="file" id="upload" accept="image/*" multiple hidden></label><button type="button" class="btn" id="library"><?= icon('image') ?>Biblioteca</button></div>
            <p class="muted">Clique em uma imagem para inserir no texto.</p>
            <div class="ed-media" id="media"></div>
        </div>
        <div data-panel="history" id="history" hidden></div>
    </aside>
</div>
<script src="https://uicdn.toast.com/editor/latest/toastui-editor-all.min.js"></script>
<script src="https://uicdn.toast.com/editor/latest/i18n/pt-br.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/prism.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-markup-templating.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-php.min.js"></script>
<script src="https://uicdn.toast.com/editor-plugin-code-syntax-highlight/latest/toastui-editor-plugin-code-syntax-highlight-all.min.js"></script>
<script src="https://uicdn.toast.com/tui-color-picker/latest/tui-color-picker.min.js"></script>
<script src="https://uicdn.toast.com/editor-plugin-color-syntax/latest/toastui-editor-plugin-color-syntax.min.js"></script>
<script src="assets/editor-embed.js?v=<?= h($version) ?>"></script>
<?php
$tags = array_values(array_unique(array_merge([], ...array_column(ContentStore::all(), 'tags'))));
panel_end('editor', [
    'content' => $data,
    'pending' => (bool) $autosaved,
    'saved' => isset($_GET['saved']),
    'tags' => $tags,
    'themed' => $content ? \Typper\ThemeManager::mentions([$path]) !== [] : false,
    'site' => ['title' => (string) config('siteTitle'), 'separator' => (string) (config('seo_title_separator') ?: '|'), 'append' => (bool) config('seo_append_title'), 'auto' => (bool) config('seo_auto_description'), 'words' => (int) (config('seo_max_description') ?: 30)],
]);
