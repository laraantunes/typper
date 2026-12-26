<?php
// api.php - Actions of the panel pages. Always answers JSON: {ok: true, ...} or {ok: false, error}

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/encryption.php';

use Symfony\Component\Yaml\Yaml;
use Typper\Backup;
use Typper\ContentStore;
use Typper\MediaLibrary;
use Typper\Redirects;
use Typper\Updater;

function answer(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function input(string $key): string
{
    global $input;
    return is_scalar($input[$key] ?? null) ? (string) $input[$key] : '';
}

/** Runs an action for each selected item. The ones that fail don't stop the others */
function each_item(callable $action): array
{
    global $input;
    $done = $errors = [];
    foreach (array_filter((array) ($input['items'] ?? []), 'is_string') as $item) {
        try {
            $done[$item] = $action($item);
        } catch (\RuntimeException $e) {
            $errors[] = $e->getMessage();
        }
    }
    return ['done' => (object) $done, 'errors' => array_values(array_unique($errors))];
}

function site_settings(): array
{
    $file = ContentStore::root() . '/config/site.yml';
    return is_file($file) ? (Yaml::parseFile($file) ?: []) : [];
}

function save_site_settings(array $settings): void
{
    ContentStore::write(ContentStore::root() . '/config/site.yml', Yaml::dump($settings, 4, 4));
    ContentStore::clearCache();
}

function contents_data(): array
{
    return ['items' => ContentStore::all(), 'trash' => ContentStore::trashed()];
}

if (empty($_SESSION['typper_logged_in'])) {
    answer(['ok' => false, 'error' => 'Sua sessão terminou. Entre de novo no painel em outra aba e tente outra vez.'], 401);
}
require_login();

$action = (string) ($_GET['action'] ?? '');
$is_post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($is_post && !hash_equals(csrf_token(), (string) ($_SERVER['HTTP_X_CSRF'] ?? ''))) {
    answer(['ok' => false, 'error' => 'A página ficou aberta por muito tempo. Recarregue e tente outra vez.'], 403);
}
if ($action !== 'password') {
    session_write_close(); // Slow actions (backup, update) don't hold the other pages
}
$input = $is_post ? (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === 0 ? (json_decode(file_get_contents('php://input'), true) ?: []) : $_POST) : $_GET;
$base = base_path();

$read = [
    'contents' => fn() => contents_data(),
    'search' => function () {
        $normalize = fn($text) => mb_strtolower(strtr(slugify_accents((string) $text), ["\n" => ' ']));
        $term = $normalize(trim(input('q')));
        $docs = $tags = [];
        foreach (ContentStore::all(true) as $item) {
            foreach ($item['tags'] as $tag) {
                $tags[$tag] = ($tags[$tag] ?? 0) + 1;
            }
            $title = $normalize($item['title']);
            $score = $term === '' ? 1 : (str_contains($title, $term) ? 3 : (str_contains($normalize($item['path'] . ' ' . implode(' ', $item['tags'])), $term) ? 2 : 0));
            $excerpt = '';
            if (!$score) {
                $text = trim(preg_replace('/\s+/u', ' ', strip_tags(preg_replace('/!?\[([^\]]*)\]\([^)]*\)|[#*_`>|]/u', '$1', $item['body']))));
                $at = mb_strpos($normalize($text), $term);
                if ($at === false) {
                    continue;
                }
                $score = 1;
                $excerpt = ($at > 30 ? '…' : '') . mb_substr($text, max(0, $at - 30), 110);
            }
            $docs[] = ['path' => $item['path'], 'title' => $item['title'], 'status' => $item['status'], 'excerpt' => $excerpt, 'score' => $score];
        }
        usort($docs, fn($a, $b) => $b['score'] <=> $a['score']); // Same score: the last modified first
        $tags = array_filter($tags, fn($tag) => $term === '' || str_contains($normalize($tag), $term), ARRAY_FILTER_USE_KEY);
        ksort($tags, SORT_NATURAL | SORT_FLAG_CASE);
        $counts = [];
        foreach (ContentStore::categories() as $path => $category) {
            $counts[] = ['path' => $path, 'count' => count(ContentStore::paths($path))];
        }
        return ['docs' => $docs, 'tags' => array_map(fn($tag, $count) => ['name' => (string) $tag, 'count' => $count], array_keys($tags), $tags), 'categories' => $counts];
    },
    'categories' => fn() => ['categories' => array_map(fn($path, $category) => ['path' => (string) $path] + $category, array_keys(ContentStore::categories()), ContentStore::categories())],
    'media' => fn() => ['items' => MediaLibrary::all()],
    'versions' => fn() => ['versions' => ContentStore::versions(input('path'))],
    'version' => fn() => ContentStore::version(input('path'), input('id')),
    'backup' => function () {
        $file = Backup::create();
        header('Content-Type: application/zip');
        header('Content-Length: ' . filesize($file));
        header('Content-Disposition: attachment; filename="typper-backup-' . date('Y-m-d') . '.zip"');
        while (ob_get_level()) {
            ob_end_clean();
        }
        readfile($file);
        exit;
    },
    'checks' => function () use ($base) {
        $root = ContentStore::root();
        $blocked = array_values(array_filter(['contents', 'files', 'cache', 'config', 'panel/data'], fn($dir) => !is_writable(is_dir("{$root}/{$dir}") ? "{$root}/{$dir}" : dirname("{$root}/{$dir}"))));
        return ['blocked' => $blocked, 'links' => ContentStore::brokenLinks($base), 'ignored' => ContentStore::ignoredLinks(), 'alt' => count(array_filter(MediaLibrary::all(), fn($item) => $item['alt'] === '')), 'zip' => class_exists('ZipArchive'), 'gd' => function_exists('imagecreatefromstring')];
    },
    'latest' => function () {
        global $version;
        $release = Updater::latest($error);
        if (!$release) {
            throw new \RuntimeException($error);
        }
        // Safe mode: the text comes from GitHub, so its HTML is escaped
        $notes = (new \ParsedownExtra())->setSafeMode(true)->text((string) ($release['body'] ?? ''));
        return ['tag' => $release['tag_name'], 'notes' => str_replace('<a href=', '<a target="_blank" rel="noopener" href=', $notes), 'newer' => version_compare(ltrim($release['tag_name'], 'v'), ltrim($version, 'v'), '>')];
    },
];

$write = [
    'save' => function () use ($base, &$input) {
        $result = ContentStore::save($input['data'] ?? [], input('original'), input('version'), !empty($input['auto']), $base);
        return $result + ['content' => array_diff_key(ContentStore::read($result['path']), ['body' => 1, 'blocks' => 1, 'meta' => 1])];
    },
    'discard' => fn() => [ContentStore::discardAutosave(input('path'))] ? [] : [],
    'status' => fn() => each_item(fn($path) => ContentStore::setStatus($path, input('status') === 'published' ? 'published' : 'draft')) + contents_data(),
    'move' => fn() => each_item(fn($path) => ContentStore::changeCategory($path, input('category'), $base)) + contents_data(),
    'duplicate' => fn() => ['path' => ContentStore::duplicate(input('path'))] + contents_data(),
    'trash' => fn() => each_item(fn($path) => ContentStore::trash($path)) + contents_data(),
    'restore' => fn() => each_item(fn($id) => ContentStore::restore($id)) + contents_data(),
    'purge' => fn() => each_item(fn($id) => ContentStore::purge($id)) + contents_data(),
    'category' => fn() => ['path' => ContentStore::saveCategory(input('title'), input('slug'), input('parent'), input('description'), input('original'), $base)],
    'category-delete' => fn() => [ContentStore::deleteCategory(input('path'))] ? [] : [],
    'upload' => function () use ($base) {
        $path = MediaLibrary::upload($_FILES['image'] ?? [], input('folder'));
        return ['path' => $path, 'url' => "{$base}/files/{$path}", 'name' => basename($path)];
    },
    'media-rename' => fn() => ['path' => MediaLibrary::rename(input('path'), input('name'))],
    'media-alt' => fn() => [MediaLibrary::setAlt(input('path'), input('alt'))] ? [] : [],
    'media-delete' => fn() => [MediaLibrary::delete(input('path'))] ? [] : [],
    'site' => function () {
        $settings = site_settings();
        foreach (['siteTitle', 'author', 'description', 'ga_code', 'seo_title_separator'] as $key) {
            $settings[$key] = trim(input($key));
        }
        if ($settings['siteTitle'] === '') {
            throw new \RuntimeException('Dê um título ao site.');
        }
        if ($settings['ga_code'] !== '' && !preg_match('/^[A-Z]+-[A-Z0-9-]+$/i', $settings['ga_code'])) {
            throw new \RuntimeException('O código do Google Analytics é algo como G-XXXXXXXXXX.');
        }
        $theme = input('theme');
        if (!preg_match('/^[\w\-]+$/', $theme) || !is_dir(ContentStore::root() . '/themes/' . $theme)) {
            throw new \RuntimeException('Este tema não está instalado.');
        }
        $settings['theme'] = $theme;
        foreach (['seo_append_title', 'seo_auto_description', 'seo_auto_keywords', 'seo_auto_og', 'seo_auto_twitter'] as $key) {
            $settings[$key] = input($key) === '1';
        }
        foreach (['seo_max_description' => 30, 'seo_max_keywords' => 20] as $key => $default) {
            $settings[$key] = max(1, min(500, (int) input($key) ?: $default));
        }
        save_site_settings($settings);
        return [];
    },
    'maintenance' => function () {
        save_site_settings(['maintenance' => input('on') === '1'] + site_settings());
        return [];
    },
    'cache' => fn() => [ContentStore::clearCache()] ? [] : [],
    'link-ignore' => fn() => [ContentStore::ignoreLink(input('target'), input('on') === '1')] ? [] : [],
    'redirect-delete' => fn() => [Redirects::remove(input('from'))] ? [] : [],
    'backup-inspect' => fn() => Backup::inspect($_FILES['backup']['tmp_name'] ?? ''),
    'backup-restore' => fn() => Backup::restore($_FILES['backup']['tmp_name'] ?? ''),
    'update' => function () {
        if (input('backup') === '1') {
            Backup::create();
        }
        $result = Updater::update();
        if (!$result['success']) {
            throw new \RuntimeException($result['message']);
        }
        return ['message' => $result['message']];
    },
    'session-end' => function () {
        $id = input('id');
        foreach (glob(session_save_path() . '/sess_*') ?: [] as $file) {
            if (hash_equals(hash('sha256', basename($file)), $id) && basename($file) !== 'sess_' . session_id()) {
                @unlink($file);
            }
        }
        return [];
    },
    'password' => function () {
        $current = input('current');
        $new = input('new');
        $auth_file = typper_protect_data_dir() . '/auth.enc';
        $auth_data = json_decode((string) TypperEncryption::decrypt((string) @file_get_contents($auth_file)), true);
        if (!is_array($auth_data) || empty($auth_data['username']) || empty($auth_data['password'])) {
            throw new \RuntimeException('Erro ao ler o arquivo de autenticação.');
        }
        if (!password_verify($current, $auth_data['password'])) {
            throw new \RuntimeException('A senha atual está incorreta.');
        }
        if (strlen($new) < 8) {
            throw new \RuntimeException('A nova senha deve ter pelo menos 8 caracteres.');
        }
        if ($new === $current) {
            throw new \RuntimeException('A nova senha deve ser diferente da atual.');
        }
        $auth_data['password'] = password_hash($new, PASSWORD_DEFAULT);
        ContentStore::write($auth_file, TypperEncryption::encrypt(json_encode($auth_data)));

        // Signs out the other devices and keeps this one signed in
        session_regenerate_id(true);
        foreach (glob(session_save_path() . '/sess_*') ?: [] as $file) {
            if (basename($file) !== 'sess_' . session_id()) {
                @unlink($file);
            }
        }
        return [];
    },
];

/** Removes the accents, so "videos" finds "vídeos" */
function slugify_accents(string $text): string
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (['a' => 'áàâãä', 'e' => 'éèêë', 'i' => 'íìîï', 'o' => 'óòôõö', 'u' => 'úùûü', 'c' => 'ç', 'n' => 'ñ'] as $plain => $accented) {
            foreach (mb_str_split($accented) as $letter) {
                $map[$letter] = $plain;
                $map[mb_strtoupper($letter)] = strtoupper($plain);
            }
        }
    }
    return strtr($text, $map);
}

$actions = $is_post ? $write : $read;
if (!isset($actions[$action])) {
    answer(['ok' => false, 'error' => 'Ação desconhecida.'], 404);
}
try {
    answer(['ok' => true] + (array) $actions[$action]());
} catch (\RuntimeException $e) {
    answer(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (\Throwable $e) {
    error_log((string) $e);
    answer(['ok' => false, 'error' => 'Algo deu errado no servidor. Os detalhes estão no log de erros do PHP.'], 500);
}
