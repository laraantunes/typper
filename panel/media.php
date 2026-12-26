<?php
// media.php - Biblioteca de mídia
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';
require_login();
panel_head('Mídia');
?>
<body class="shell">
<?php panel_menu('media'); ?>
<main class="main">
    <div class="head">
        <div class="head-title"><h1>Mídia</h1><p class="muted">Todas as imagens do site, com os conteúdos em que aparecem.</p></div>
        <label class="btn primary" tabindex="0" id="upload-label"><?= icon('up') ?>Enviar imagens<input type="file" id="upload" accept="image/*" multiple hidden></label>
    </div>
    <div class="list-bar"><div class="tabs" id="tabs"></div><input type="search" id="filter" class="input search-field" placeholder="Nome do arquivo" aria-label="Filtrar por nome"></div>
    <div class="split"><div class="media-grid" id="grid"></div><section class="card media-detail" id="detail" aria-label="Detalhes da imagem" hidden></section></div>
</main>
<?php panel_end('media', ['items' => \Typper\MediaLibrary::all()]);
