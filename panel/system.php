<?php
// system.php - Sistema: versão, cache, manutenção, backup, redirecionamentos e acesso
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/layout.php';
require_login();

/** Name of a browser from its user agent */
function device_name(string $agent): string
{
    $browser = 'Navegador';
    foreach (['Edg' => 'Edge', 'OPR' => 'Opera', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari'] as $key => $name) {
        if (str_contains($agent, $key)) {
            $browser = $name;
            break;
        }
    }
    foreach (['Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows', 'Mac OS' => 'Mac', 'Linux' => 'Linux'] as $key => $name) {
        if (str_contains($agent, $key)) {
            return "{$browser} no {$name}";
        }
    }
    return $browser;
}

$sessions = [];
foreach (glob(session_save_path() . '/sess_*') ?: [] as $file) {
    $current = basename($file) === 'sess_' . session_id();
    $raw = $current ? '' : (string) @file_get_contents($file);
    if (!$current && !str_contains($raw, 'typper_logged_in|b:1')) {
        continue;
    }
    // "device|a:2:{...}": the other session is only read, never opened
    $at = strpos($raw, 'device|a:');
    $device = $current ? $_SESSION['device'] : ($at === false ? null : @unserialize(substr($raw, $at + 7), ['allowed_classes' => false]));
    $sessions[] = ['id' => hash('sha256', basename($file)), 'current' => $current, 'name' => device_name(is_array($device) ? (string) $device['agent'] : ''), 'last' => is_array($device) ? (int) $device['last'] : filemtime($file)];
}
usort($sessions, fn($a, $b) => [$b['current'], $b['last']] <=> [$a['current'], $a['last']]);

$maintenance = (bool) config('maintenance');
$has_zip = class_exists('ZipArchive');
panel_head('Sistema');
?>
<body class="shell">
<?php panel_menu('system'); ?>
<main class="main">
    <div class="head"><div class="head-title"><h1>Sistema</h1></div></div>
    <div class="cards">
        <section class="card">
            <h2>Versão e manutenção</h2>
            <div class="row"><div><strong>Typper <?= h($version) ?></strong><p class="muted" id="version-text" hidden></p><a class="pill" href="https://github.com/laraantunes/typper/releases" target="_blank" rel="noopener"><?= icon('news', 14) ?>Ver as novidades</a></div><button type="button" class="btn" id="check-update">Verificar atualização</button></div>
            <div class="row"><div><strong>Cache das páginas</strong><p class="muted" id="cache-text">Limpo sozinho ao salvar um conteúdo</p></div><button type="button" class="btn" id="clear-cache">Limpar cache</button></div>
            <div class="row"><div><strong>Modo manutenção</strong><p class="muted" id="maintenance-text"></p></div><button type="button" class="btn" id="maintenance" data-on="<?= $maintenance ? '1' : '0' ?>"></button></div>
        </section>
        <section class="card">
            <h2>Backup</h2>
            <?php if (!$has_zip): ?><p class="notice">O servidor não tem a extensão zip do PHP, necessária para backup e atualização.</p><?php endif; ?>
            <div class="row"><div><strong>Baixar tudo</strong><p class="muted">Conteúdos, imagens, temas e configurações em um .zip</p></div><a class="btn primary" id="backup" href="api.php?action=backup"><?= icon('down') ?>Baixar backup</a></div>
            <div class="row"><div><strong>Restaurar</strong><p class="muted">Conteúdos, imagens e configurações. Você revisa antes de aplicar</p></div><button type="button" class="btn" id="restore">Escolher arquivo</button><input type="file" id="restore-file" accept=".zip" hidden></div>
            <p class="help">Antes de restaurar ou atualizar, uma cópia do site é guardada em <code>panel/data/backups</code>. Ficam as 3 mais recentes.</p>
        </section>
        <section class="card"><h2>Verificações</h2><div id="checks"><p class="muted">Verificando…</p></div></section>
        <section class="card"><h2>Redirecionamentos</h2><p class="muted">Criados sozinhos quando um conteúdo ou uma categoria muda de endereço.</p><div id="redirects"></div></section>
        <section class="card">
            <h2>Acesso</h2>
            <div id="sessions"></div>
            <form id="password-form" class="stack">
                <div><label for="current">Senha atual</label><input class="input" type="password" id="current" autocomplete="current-password" required></div>
                <div><label for="new">Nova senha</label><input class="input" type="password" id="new" autocomplete="new-password" minlength="8" required><p class="help" id="password-help">Mínimo de 8 caracteres. Os outros dispositivos saem ao trocar.</p></div>
                <div class="buttons"><button type="submit" class="btn">Alterar senha</button><button type="button" class="btn" id="show-password">Mostrar senha</button></div>
            </form>
        </section>
        <section class="card about">
            <h2 class="sr-only">Sobre</h2>
            <div class="about-id"><span class="about-logo"><?= icon('logo', 30) ?></span><div><strong class="about-name">Typper</strong><p class="muted">Um CMS minimalista baseado em Markdown.</p></div></div>
            <div class="buttons"><a class="btn" href="https://github.com/laraantunes/typper" target="_blank" rel="noopener"><?= icon('github') ?>GitHub</a><a class="btn" href="https://laralabs.dev" target="_blank" rel="noopener"><img src="laralabs-icon.png" alt="" width="18" height="18">Laralabs</a></div>
        </section>
    </div>
</main>
<?php panel_end('system', ['redirects' => \Typper\Redirects::all(), 'sessions' => $sessions]);
