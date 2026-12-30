<?php
// layout.php - Head, menu and end of the panel pages

function icon(string $name, int $size = 18): string
{
    static $paths = [
        'logo' => '<path d="M8.2 4.6L6.2 16.4M14.2 4.6L12.2 16.4M4.4 8.3H16.4M3.8 12.8H15.8M15.6 19.4H20.2" stroke-width="2.5"/>',
        'pen' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'file' => '<path d="M14 3H6v18h12V7Z"/><path d="M14 3v4h4M9 12h6M9 16h6"/>',
        'image' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.5"/><path d="m4 18 5-5 4 4 3-3 4 4"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/>',
        'settings' => '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        'eye' => '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'back' => '<path d="M15 5l-7 7 7 7"/>',
        'out' => '<path d="M9 4H4v16h5M15 8l4 4-4 4M19 12H9"/>',
        'down' => '<path d="M12 4v11M7 11l5 5 5-5M4 20h16"/>',
        'up' => '<path d="M12 16V5M7 9l5-5 5 5M4 20h16"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'news' => '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5 18 18M18 6l-2.5 2.5M8.5 15.5 6 18"/>',
        'github' => '<path d="M9 19c-4.3 1.4-4.3-2.5-6-3m12 5v-3.5c0-1 .1-1.4-.5-2 2.8-.3 5.5-1.4 5.5-6a4.6 4.6 0 0 0-1.3-3.2 4.2 4.2 0 0 0-.1-3.2s-1.1-.3-3.5 1.3a12.3 12.3 0 0 0-6.2 0C6.5 2.8 5.4 3.1 5.4 3.1a4.2 4.2 0 0 0-.1 3.2A4.6 4.6 0 0 0 4 9.5c0 4.6 2.7 5.7 5.5 6-.6.6-.6 1.2-.5 2V21"/>',
        'theme' => '<circle cx="12" cy="12" r="9"/><path d="M12 3v18a9 9 0 0 0 0-18Z" fill="currentColor"/>',
    ];
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[$name] . '</svg>';
}

function panel_head(string $title, string $extra = ''): void
{
    global $version;
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($title) ?> - Typper</title>
    <script>document.documentElement.dataset.tema = localStorage.getItem('typper-tema') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'escuro' : 'claro');</script>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400..700&family=JetBrains+Mono:wght@400;500&display=swap">
    <?= $extra ?>
    <link rel="stylesheet" href="assets/panel.css?v=<?= h($version) ?>">
    <link rel="icon" href="icon.svg?v=3" type="image/svg+xml">
    <link rel="manifest" href="manifest.json">
    <link rel="apple-touch-icon" href="icons/apple-touch-icon.png?v=3">
    <meta name="theme-color" content="#0f0c29">
</head>
    <?php
}

/**
 * Side menu (a drawer on phones, with the bottom bar)
 */
function panel_menu(string $active): void
{
    $items = ['index' => ['index.php', 'file', 'Conteúdos'], 'media' => ['media.php', 'image', 'Mídia'], 'site' => ['site.php', 'globe', 'Site e SEO'], 'system' => ['system.php', 'settings', 'Sistema']];
    ?>
<aside class="side" id="side">
    <a class="brand" href="index.php"><?= icon('logo', 24) ?>Typper</a>
    <button type="button" class="btn side-search" data-palette><?= icon('search') ?><span>Buscar</span><kbd data-mod-k>Ctrl K</kbd></button>
    <a class="btn side-new" href="editor.php"><?= icon('plus') ?>Novo conteúdo</a>
    <nav aria-label="Painel">
        <?php foreach ($items as $key => [$url, $icon, $label]): ?>
            <a class="nav" href="<?= $url ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= icon($icon) ?><?= $label ?></a>
        <?php endforeach; ?>
    </nav>
    <div id="side-categories"></div>
    <div class="side-end">
        <a class="nav" href="<?= h(base_path()) ?>/" target="_blank" rel="noopener"><?= icon('eye') ?>Ver o site</a>
        <button type="button" class="nav" data-toggle-theme><?= icon('theme') ?>Mudar tema do painel</button>
        <a class="nav" href="logout.php"><?= icon('out') ?>Sair</a>
    </div>
</aside>
<div class="side-shade" data-close-side></div>
<nav class="bottom" aria-label="Atalhos">
    <a href="index.php"<?= $active === 'index' ? ' aria-current="page"' : '' ?>><?= icon('file', 22) ?>Conteúdos</a>
    <button type="button" data-palette><?= icon('search', 22) ?>Buscar</button>
    <a class="bottom-new" href="editor.php" aria-label="Novo conteúdo"><?= icon('plus', 24) ?></a>
    <a href="media.php"<?= $active === 'media' ? ' aria-current="page"' : '' ?>><?= icon('image', 22) ?>Mídia</a>
    <button type="button" data-open-side aria-controls="side"><?= icon('menu', 22) ?>Mais</button>
</nav>
    <?php
}

/**
 * Data and scripts at the end of a page
 *
 * @param array $data Read in the scripts as window.PAGE
 */
function panel_end(string $script, array $data = []): void
{
    global $version;
    $categories = [];
    foreach (\Typper\ContentStore::categories() as $path => $category) {
        $categories[] = ['path' => (string) $path] + $category;
    }
    ?>
<script>
    window.PANEL = <?= js(['csrf' => csrf_token(), 'base' => base_path(), 'categories' => $categories]) ?>;
    window.PAGE = <?= js((object) $data) ?>;
    if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js');
</script>
<script src="assets/panel.js?v=<?= h($version) ?>"></script>
<script src="assets/<?= $script ?>.js?v=<?= h($version) ?>"></script>
</body>
</html>
    <?php
}
