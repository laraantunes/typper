<?php
// site.php - Site e SEO
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';
require_login();

use Symfony\Component\Yaml\Yaml;

$file = __DIR__ . '/../config/site.yml';
$site = is_file($file) ? (Yaml::parseFile($file) ?: []) : [];
$themes = [];
foreach (glob(__DIR__ . '/../themes/*', GLOB_ONLYDIR) ?: [] as $dir) {
    $image = glob($dir . '/screenshot.{png,jpg,jpeg,webp}', GLOB_BRACE)[0] ?? '';
    $themes[basename($dir)] = $image ? base_path() . '/themes/' . basename($dir) . '/' . basename($image) . '?v=' . filemtime($image) : '';
}
$value = fn($key, $default = '') => h($site[$key] ?? $default);
$check = fn($key) => empty($site[$key]) ? '' : ' checked';
panel_head('Site e SEO');
?>
<body class="shell">
<?php panel_menu('site'); ?>
<main class="main">
    <form id="site-form">
        <div class="head sticky-head">
            <div class="head-title"><h1>Site e SEO</h1></div>
            <span class="muted" id="site-status" role="status"></span>
            <button type="button" class="btn" id="site-discard" disabled>Descartar</button>
            <button type="submit" class="btn primary">Salvar alterações</button>
        </div>
        <div class="split">
            <div class="stack grow">
                <section class="card stack">
                    <h2>Identidade</h2>
                    <div><label for="siteTitle">Título do site</label><input class="input" id="siteTitle" name="siteTitle" required value="<?= $value('siteTitle', $site['title'] ?? '') ?>"></div>
                    <div><label for="author">Autoria padrão</label><input class="input" id="author" name="author" value="<?= $value('author') ?>"></div>
                    <div><label for="description">Descrição</label><textarea class="input" id="description" name="description" rows="3"><?= $value('description') ?></textarea><p class="help">Usada nas páginas que não têm uma descrição própria.</p></div>
                </section>
                <section class="card stack">
                    <h2>Tema</h2>
                    <div class="theme-grid">
                        <?php foreach ($themes as $theme => $image): ?>
                            <label class="theme"><input type="radio" name="theme" value="<?= h($theme) ?>"<?= ($site['theme'] ?? 'default') === $theme ? ' checked' : '' ?>>
                                <?php if ($image): ?><img src="<?= h($image) ?>" alt="" loading="lazy"><?php else: ?><span class="theme-blank" aria-hidden="true"><?= h(mb_strtoupper(mb_substr($theme, 0, 1))) ?></span><?php endif; ?>
                                <span class="theme-name"><?= h($theme) ?></span></label>
                        <?php endforeach; ?>
                    </div>
                    <p class="help">Um arquivo <code>screenshot.png</code> na pasta do tema aparece aqui como prévia.</p>
                </section>
                <section class="card stack">
                    <h2>SEO</h2>
                    <label class="check"><input type="checkbox" name="seo_append_title" value="1"<?= $check('seo_append_title') ?>><span><strong>Título do site no título da página</strong><small>Separado por <input class="input tiny" name="seo_title_separator" aria-label="Separador" value="<?= $value('seo_title_separator', '|') ?>"></small></span></label>
                    <label class="check"><input type="checkbox" name="seo_auto_description" value="1"<?= $check('seo_auto_description') ?>><span><strong>Descrição a partir do texto</strong><small>Usa as primeiras <input class="input tiny" type="number" min="1" max="500" name="seo_max_description" aria-label="Limite de palavras da descrição" value="<?= $value('seo_max_description', 30) ?>"> palavras quando o conteúdo não tem descrição</small></span></label>
                    <label class="check"><input type="checkbox" name="seo_auto_og" value="1"<?= $check('seo_auto_og') ?>><span><strong>Cartão ao compartilhar</strong><small>Open Graph: WhatsApp, Facebook, LinkedIn e outros</small></span></label>
                    <label class="check"><input type="checkbox" name="seo_auto_twitter" value="1"<?= $check('seo_auto_twitter') ?>><span><strong>Cartão no Twitter/X</strong></span></label>
                    <label class="check"><input type="checkbox" name="seo_auto_keywords" value="1"<?= $check('seo_auto_keywords') ?>><span><strong>Palavras-chave a partir das tags</strong><small>Até <input class="input tiny" type="number" min="1" max="500" name="seo_max_keywords" aria-label="Limite de palavras-chave" value="<?= $value('seo_max_keywords', 20) ?>">. O Google ignora esse campo</small></span></label>
                </section>
                <section class="card"><label for="ga_code">Código do Google Analytics (GA4)</label><input class="input" id="ga_code" name="ga_code" placeholder="G-XXXXXXXXXX" value="<?= $value('ga_code') ?>"><p class="help">Em branco, nenhum rastreador é carregado.</p></section>
            </div>
            <aside class="stack side-col" aria-label="Prévia">
                <section class="card"><h2 class="label">Na busca</h2><div class="serp"><div class="muted" id="serp-url"></div><div class="serp-title" id="serp-title"></div><div id="serp-text"></div></div></section>
                <section class="card"><h2 class="label">Ao compartilhar o link</h2><div class="share" id="share"><div class="share-image" id="share-image" hidden></div><div class="share-text"><div class="muted" id="share-host"></div><strong id="share-title"></strong></div></div><p class="muted" id="share-off" hidden>Sem o cartão, as redes mostram só o endereço.</p></section>
            </aside>
        </div>
    </form>
</main>
<?php panel_end('site');
