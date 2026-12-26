<?php
// bootstrap.php - Session, login and helpers of all panel pages

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../about.php';

// Files of the 1.x panel. The updater only adds and replaces files, and these must not keep working
$updated = false;
foreach (['save.php', 'upload.php', 'delete_image.php', 'password_action.php', 'update_action.php', 'layout_header.php', 'style.css'] as $old_file) {
    if (is_file(__DIR__ . '/' . $old_file)) {
        $updated = @unlink(__DIR__ . '/' . $old_file) || $updated;
    }
}
if ($updated && function_exists('opcache_reset')) {
    // Just updated from 1.x: PHP may still have the old classes in memory. Clears them and opens the page again
    @opcache_reset();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        header('Cache-Control: no-store');
        header('Location: ' . $_SERVER['REQUEST_URI']);
        exit;
    }
}

chdir(__DIR__ . '/..'); // The settings use paths from the site folder

function h($text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES);
}

/** JSON that is safe inside a <script> */
function js($data): string
{
    return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
}

/** Folder of the site in the domain ("" or "/folder") */
function base_path(): string
{
    return rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'], 2)), '/');
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function require_login(): void
{
    if (empty($_SESSION['typper_logged_in'])) {
        header('Location: login.php');
        exit;
    }
    // Shown in Sistema › Acesso
    if (time() - ($_SESSION['device']['last'] ?? 0) > 300) {
        $_SESSION['device'] = ['agent' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 300), 'last' => time()];
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('Cache-Control: no-store');
}
