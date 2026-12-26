<?php
// index.php - Conteúdos
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';
require_login();

use Typper\ContentStore;

$items = ContentStore::all();
$paths = array_merge(array_column($items, 'path'), array_map('strval', array_keys(ContentStore::categories())));
panel_head('Conteúdos');
?>
<body class="shell">
<?php panel_menu('index'); ?>
<main class="main" id="contents">
    <div class="head">
        <div class="head-title"><h1 id="heading">Conteúdos</h1><p class="muted" id="subheading"></p></div>
        <button type="button" class="btn" id="edit-category" hidden><?= icon('pen') ?>Editar categoria</button>
        <button type="button" class="btn" id="new-category"><?= icon('plus') ?>Nova categoria</button>
    </div>
    <section class="card card-flush" aria-label="Lista de conteúdos">
        <div class="list-bar">
            <div class="tabs" id="tabs"></div>
            <label class="search-field"><?= icon('search') ?><input type="search" id="filter" class="input" placeholder="Título, endereço ou tag" aria-label="Filtrar por título, endereço ou tag"></label>
        </div>
        <div class="bulk" id="bulk" hidden></div>
        <table class="table" id="table">
            <thead><tr><th scope="col" class="col-check"><input type="checkbox" id="check-all" aria-label="Selecionar todos"></th><th scope="col">Conteúdo</th><th scope="col">Situação</th><th scope="col">Atualizado</th><th scope="col">Ações</th></tr></thead>
            <tbody id="rows"></tbody>
        </table>
        <div class="empty" id="empty" hidden></div>
    </section>
</main>
<?php panel_end('contents', ['items' => $items, 'trash' => ContentStore::trashed(), 'themed' => \Typper\ThemeManager::mentions($paths)]);
