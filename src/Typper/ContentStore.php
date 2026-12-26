<?php
/**
 * Laralabs Typper
 */

namespace Typper;

use Symfony\Component\Yaml\Yaml;

/**
 * Reads and changes the content files, keeping what depends on their paths in sync:
 * media folders, links, redirects, versions and autosaved changes.
 *
 * Errors that the user can solve are thrown as \RuntimeException, with a message in Portuguese.
 *
 * @package \Typper
 */
class ContentStore
{
    const MAX_VERSIONS = 30;
    /** Consecutive autosaves of a draft within this time (in seconds) are a single version */
    const VERSION_INTERVAL = 600;

    /**
     * Lists all contents, the last modified first
     *
     * @param bool $withText Includes the markdown
     * @return array[]
     */
    public static function all(bool $withText = false): array
    {
        $items = [];
        foreach (self::paths() as $path) {
            $item = self::read($path);
            if (!$withText) {
                unset($item['body']);
            }
            unset($item['blocks'], $item['meta']);
            $items[] = $item;
        }
        usort($items, fn($a, $b) => $b['modified'] <=> $a['modified'] ?: strcmp($a['path'], $b['path']));
        return $items;
    }

    /**
     * @return string[] Paths (category/slug) of all contents
     */
    public static function paths(string $category = ''): array
    {
        $root = self::root() . '/contents';
        $dir = $root . ($category !== '' ? '/' . $category : '');
        if (!is_dir($dir)) {
            return [];
        }
        $paths = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'md') {
                $paths[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1, -3));
            }
        }
        sort($paths);
        return $paths;
    }

    /**
     * Reads a content
     *
     * @return array|null
     */
    public static function read(string $path): ?array
    {
        $file = self::file($path);
        if (!is_file($file)) {
            return null;
        }
        $raw = file_get_contents($file);
        return self::describe($path, $raw) + ['modified' => filemtime($file), 'version' => md5($raw)];
    }

    /**
     * Saves a content. $data: title, slug, category, type, tags (array), status (draft, scheduled or
     * published), publishAt, description and body.
     *
     * @param array $data
     * @param string $original Path of the content being edited, or empty for a new one
     * @param string $version Version that was open in the editor, to not overwrite someone else's changes
     * @param bool $auto Autosave: a visible content isn't changed, only its autosaved copy
     * @param string $baseUrl Folder of the site in the domain, to find the links to a moved content
     * @return array ['path', 'version', 'moved' => bool, 'pending' => bool]
     */
    public static function save(array $data, string $original = '', string $version = '', bool $auto = false, string $baseUrl = ''): array
    {
        $data = self::normalize($data);
        $current = $original !== '' ? self::read($original) : null;
        if ($original !== '' && !$current) {
            throw new \RuntimeException('Este conteúdo foi movido ou excluído em outra janela.');
        }
        if ($current && $version !== '' && $version !== $current['version']) {
            throw new \RuntimeException('Este conteúdo foi alterado em outra janela. Recarregue a página para não perder nada.');
        }

        if ($auto && $current && $current['status'] !== 'draft') {
            self::write(self::autosaveFile($original), json_encode($data, JSON_UNESCAPED_UNICODE));
            return ['path' => $original, 'version' => $current['version'], 'moved' => false, 'pending' => true];
        }

        $path = ($data['category'] !== '' ? $data['category'] . '/' : '') . $data['slug'];
        if ($auto) {
            $data['status'] = 'draft';
            if ($current && $path !== $original && MediaLibrary::folderFiles($original)) {
                $path = $original; // The links of the open text would change: waits for the user to save
            }
            if ($path !== $original) {
                $path = self::freePath($path, $original);
            }
        } elseif ($path !== $original && is_file(self::file($path))) {
            throw new \RuntimeException("Já existe um conteúdo em /{$path}. Escolha outro endereço.");
        }

        $raw = self::build($data, $current);
        if ($current) {
            self::keepVersion($original, $auto);
        }
        self::write(self::file($current ? $original : $path), $raw);
        @unlink(self::autosaveFile($original));

        $moved = $current && $path !== $original;
        if ($moved) {
            self::move([$original => $path], $baseUrl, $current['status'] === 'published');
        }
        self::clearCache();
        return ['path' => $path, 'version' => self::read($path)['version'], 'moved' => $moved, 'pending' => false];
    }

    /**
     * Changes the status of a content without opening it
     */
    public static function setStatus(string $path, string $status): void
    {
        $current = self::get($path);
        self::keepVersion($path);
        $meta = ['title' => $current['title'], 'type' => $current['type'], 'tags' => $current['tags'], 'published' => $status === 'published', 'publishAt' => $status === 'published' ? self::pastSchedule($current) : null]
            + self::dates($current);
        self::write(self::file($path), FrontMatter::build($meta, $current['blocks'], $current['body']));
        self::clearCache();
    }

    /**
     * Creates a draft with the text of another content
     */
    public static function duplicate(string $path): string
    {
        $current = self::get($path);
        $new = self::freePath($path . '-copia');
        $blocks = array_diff_key($current['blocks'], ['creationDate' => 1, 'publicationDate' => 1, 'publishAt' => 1]);
        self::write(self::file($new), FrontMatter::build([
            'title' => $current['title'] . ' (cópia)', 'type' => $current['type'], 'tags' => $current['tags'], 'published' => false, 'creationDate' => date('Y-m-d H:i:s'),
        ], $blocks, $current['body']));
        return $new;
    }

    /**
     * Moves a content to another category
     */
    public static function changeCategory(string $path, string $category, string $baseUrl = ''): string
    {
        $current = self::get($path);
        $new = ($category !== '' ? self::cleanPath($category) . '/' : '') . basename($path);
        if ($new !== $path) {
            if (is_file(self::file($new))) {
                throw new \RuntimeException("Já existe um conteúdo em /{$new}.");
            }
            self::move([$path => $new], $baseUrl, $current['status'] === 'published');
            self::clearCache();
        }
        return $new;
    }

    /**
     * Renames or moves a category with its subcategories, contents and media
     */
    public static function moveCategory(string $from, string $to, string $baseUrl = ''): void
    {
        if ($to === $from) {
            return;
        }
        if (strpos($to . '/', $from . '/') === 0) {
            throw new \RuntimeException('Uma categoria não pode ficar dentro dela mesma.');
        }
        $moves = [];
        foreach (self::paths($from) as $path) {
            $moves[$path] = $to . substr($path, strlen($from));
        }
        // A content with the address of the category is its landing page
        if (is_file(self::file($from))) {
            $moves[$from] = $to;
        }
        foreach ($moves as $target) {
            if (is_file(self::file($target))) {
                throw new \RuntimeException("Já existe um conteúdo em /{$target}.");
            }
        }
        self::move($moves, $baseUrl, true);
        if (!isset($moves[$from])) {
            self::relink([$from => $to], $baseUrl);
            Redirects::add([$from => $to]);
        }
        self::removeEmptyFolders($from);
        self::clearCache();
    }

    /**
     * Removes the folders of a category that has no files
     */
    public static function removeEmptyFolders(string $category): void
    {
        $dir = self::root() . '/contents/' . $category;
        foreach (glob($dir . '/*', GLOB_ONLYDIR) ?: [] as $sub) {
            self::removeEmptyFolders($category . '/' . basename($sub));
        }
        @rmdir($dir); // Only works if it's empty
    }

    // ----- Trash

    public static function trash(string $path): string
    {
        $current = self::get($path);
        $id = date('YmdHis') . '-' . bin2hex(random_bytes(4));
        self::write(self::data("trash/{$id}.json"), json_encode([
            'path' => $path, 'title' => $current['title'], 'deleted' => time(), 'raw' => file_get_contents(self::file($path)),
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        unlink(self::file($path));
        @unlink(self::autosaveFile($path));
        self::clearCache();
        return $id;
    }

    public static function trashed(): array
    {
        $items = [];
        foreach (glob(self::data('trash/*.json')) ?: [] as $file) {
            $item = json_decode(file_get_contents($file), true);
            if (is_array($item)) {
                $items[] = ['id' => basename($file, '.json'), 'path' => $item['path'], 'title' => $item['title'], 'deleted' => $item['deleted']];
            }
        }
        usort($items, fn($a, $b) => $b['deleted'] <=> $a['deleted']);
        return $items;
    }

    public static function restore(string $id): string
    {
        $item = json_decode((string) @file_get_contents(self::trashFile($id)), true);
        if (!is_array($item)) {
            throw new \RuntimeException('Este item não está mais na lixeira.');
        }
        $path = self::freePath($item['path']);
        self::write(self::file($path), $item['raw']);
        unlink(self::trashFile($id));
        self::clearCache();
        return $path;
    }

    public static function purge(string $id): void
    {
        @unlink(self::trashFile($id));
    }

    // ----- Versions and autosave

    public static function versions(string $path): array
    {
        $versions = [];
        foreach (glob(self::data('history/' . self::key($path) . '/*.md')) ?: [] as $file) {
            $item = self::describe($path, file_get_contents($file));
            $versions[] = ['id' => basename($file, '.md'), 'date' => (int) basename($file, '.md'), 'title' => $item['title'], 'status' => $item['status'], 'words' => count(preg_split('/\s+/u', $item['body'], -1, PREG_SPLIT_NO_EMPTY))];
        }
        return array_reverse($versions);
    }

    public static function version(string $path, string $id): array
    {
        $file = self::data('history/' . self::key($path) . '/' . preg_replace('/\D/', '', $id) . '.md');
        if (!is_file($file)) {
            throw new \RuntimeException('Esta versão não existe mais.');
        }
        $item = self::describe($path, file_get_contents($file));
        return ['title' => $item['title'], 'body' => $item['body']];
    }

    /**
     * Unpublished changes of a visible content
     */
    public static function autosaved(string $path): ?array
    {
        $file = self::autosaveFile($path);
        $data = is_file($file) ? json_decode(file_get_contents($file), true) : null;
        return is_array($data) ? $data : null;
    }

    public static function discardAutosave(string $path): void
    {
        @unlink(self::autosaveFile($path));
    }

    /**
     * The autosaved changes as the text of a content file
     */
    public static function autosavedRaw(string $path): ?string
    {
        $data = self::valid($path) ? self::autosaved($path) : null;
        return $data ? self::build($data, self::read($path)) : null;
    }

    // ----- Links

    /**
     * Links to contents that don't exist: [['path' => content, 'target' => broken address]]
     */
    public static function brokenLinks(string $baseUrl = ''): array
    {
        $known = array_flip(self::paths()) + array_flip(array_keys(self::categories())) + Redirects::all() + array_flip(self::ignoredLinks()) + ['' => 1, 'home' => 1];
        $broken = [];
        foreach (self::paths() as $path) {
            self::eachLink(file_get_contents(self::file($path)), $baseUrl, function ($target) use (&$broken, $known, $path) {
                if (!isset($known[$target]) && !preg_match('#^(files|tag|panel|themes|media-cache|public)(/|$)|\.\w{2,5}$#', $target) && !self::servedOutside($target)) {
                    $broken[] = ['path' => $path, 'target' => $target];
                }
                return null;
            });
        }
        return $broken;
    }

    /**
     * Is there another project in this address? Apache serves folders and files that exist before Typper
     */
    protected static function servedOutside(string $target): bool
    {
        if (preg_match('#(^|/)\.|^(cache|config|contents|src|vendor)(/|$)#i', $target)) {
            return false;
        }
        $path = self::root() . '/' . $target;
        return is_file($path) || is_file($path . '/index.php') || is_file($path . '/index.html');
    }

    /**
     * Addresses that the user told the check to accept (config/ignored-links.yml)
     */
    public static function ignoredLinks(): array
    {
        $file = self::root() . '/config/ignored-links.yml';
        return is_file($file) ? array_values(array_filter((array) Yaml::parseFile($file), 'is_string')) : [];
    }

    public static function ignoreLink(string $target, bool $ignore): void
    {
        $target = trim($target, '/');
        if ($target === '') {
            return;
        }
        $links = array_values(array_diff(self::ignoredLinks(), [$target]));
        if ($ignore) {
            $links[] = $target;
        }
        self::write(self::root() . '/config/ignored-links.yml', Yaml::dump($links));
    }

    // ----- Categories

    /**
     * Categories of categories.yml, plus the content folders that aren't there
     *
     * @return array Path => ['title', 'description', 'registered']
     */
    public static function categories(): array
    {
        $categories = [];
        foreach (self::registeredCategories() as $path => $category) {
            $categories[(string) $path] = ['title' => (string) ($category['title'] ?? $path), 'description' => (string) ($category['description'] ?? ''), 'registered' => true];
        }
        foreach (self::paths() as $path) {
            for ($dir = dirname($path); $dir !== '.'; $dir = dirname($dir)) {
                $categories[$dir] = $categories[$dir] ?? ['title' => ucfirst(basename($dir)), 'description' => '', 'registered' => false];
            }
        }
        ksort($categories, SORT_STRING);
        return $categories;
    }

    /**
     * Creates or changes a category
     *
     * @param string $original Current path, or empty for a new category
     * @return string The path
     */
    public static function saveCategory(string $title, string $slug, string $parent, string $description, string $original = '', string $baseUrl = ''): string
    {
        $slug = self::slug($slug !== '' ? $slug : $title);
        if (trim($title) === '' || $slug === '') {
            throw new \RuntimeException('Dê um nome à categoria.');
        }
        $path = ($parent !== '' ? self::cleanPath($parent) . '/' : '') . $slug;
        $registered = self::registeredCategories();
        if ($path !== $original && isset(self::categories()[$path])) {
            throw new \RuntimeException("Já existe uma categoria em /{$path}.");
        }
        if ($original !== '' && $path !== $original) {
            self::moveCategory($original, $path, $baseUrl);
            $keys = array_map(fn($key) => strpos($key . '/', $original . '/') === 0 ? $path . substr((string) $key, strlen($original)) : $key, array_keys($registered));
            $registered = array_combine($keys, $registered);
        }

        // Other keys that a theme may use in categories.yml are kept
        $registered[$path] = ['title' => trim($title)] + ($registered[$path] ?? []);
        $registered[$path]['description'] = trim($description);
        if ($registered[$path]['description'] === '') {
            unset($registered[$path]['description']);
        }
        self::write(self::categoriesFile(), Yaml::dump($registered, 4, 4));
        if (!is_dir(self::root() . '/contents/' . $path)) {
            @mkdir(self::root() . '/contents/' . $path, 0755, true);
        }
        self::clearCache();
        return $path;
    }

    public static function deleteCategory(string $path): void
    {
        if (self::paths($path)) {
            throw new \RuntimeException('Mova ou exclua os conteúdos desta categoria antes de excluí-la.');
        }
        $registered = array_filter(self::registeredCategories(), fn($key) => strpos($key . '/', $path . '/') !== 0, ARRAY_FILTER_USE_KEY);
        self::write(self::categoriesFile(), Yaml::dump($registered, 4, 4));
        self::removeEmptyFolders($path);
        self::clearCache();
    }

    // ----- Helpers

    public static function clearCache(): void
    {
        try {
            (new Loader())->clear();
        } catch (\Throwable $e) {
            // The cache must not prevent the content from being saved
        }
    }

    public static function slug(string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '-', slugify($text)), '-');
    }

    /**
     * Folder for internal data, never served by the web server
     */
    public static function data(string $path): string
    {
        return self::root() . '/panel/data/' . $path;
    }

    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * Writes a file at once: a failure halfway doesn't leave half of a content
     */
    public static function write(string $file, string $text): void
    {
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $temp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $mode = is_file($file) ? fileperms($file) & 0777 : 0644;
        if (@file_put_contents($temp, $text) !== strlen($text) || !@chmod($temp, $mode) || !@rename($temp, $file)) {
            @unlink($temp);
            throw new \RuntimeException('Não foi possível gravar o arquivo. Verifique as permissões da pasta ' . basename($dir) . '.');
        }
    }

    /**
     * Replaces texts in all contents, keeping the file dates (they are the default creation date)
     */
    public static function replaceInAll(callable $change): void
    {
        foreach (self::paths() as $path) {
            $file = self::file($path);
            $raw = file_get_contents($file);
            $changed = $change($raw);
            if ($changed !== $raw) {
                $modified = filemtime($file);
                self::write($file, $changed);
                @touch($file, $modified);
            }
        }
        // Changes that were not published yet are kept apart from the files
        foreach (glob(self::data('autosave/*.json')) ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (!is_array($data) || !is_string($data['body'] ?? null)) {
                continue;
            }
            $changed = $change($data['body']);
            if ($changed !== $data['body']) {
                self::write($file, json_encode(['body' => $changed] + $data, JSON_UNESCAPED_UNICODE));
            }
        }
    }

    public static function valid(string $path): bool
    {
        return (bool) preg_match('#^[^/\\\\.\0][^/\\\\\0]*(/[^/\\\\.\0][^/\\\\\0]*)*$#', $path);
    }

    protected static function get(string $path): array
    {
        $content = self::read($path);
        if (!$content) {
            throw new \RuntimeException('Este conteúdo não existe mais.');
        }
        return $content;
    }

    protected static function file(string $path): string
    {
        if (!self::valid($path)) {
            throw new \RuntimeException('Endereço inválido.');
        }
        return self::root() . '/contents/' . $path . '.md';
    }

    protected static function describe(string $path, string $raw): array
    {
        ['meta' => $meta, 'blocks' => $blocks, 'body' => $body] = FrontMatter::parse($raw);
        $slug = basename($path);
        $publishAt = FrontMatter::timestamp($meta['publishAt'] ?? null);
        return [
            'path' => $path,
            'slug' => $slug,
            'category' => $slug === $path ? '' : substr($path, 0, -strlen($slug) - 1),
            'title' => ($meta['title'] ?? '') !== '' ? $meta['title'] : $slug,
            'type' => is_string($meta['type'] ?? null) ? $meta['type'] : 'post',
            'tags' => $meta['tags'] ?? [],
            'status' => FrontMatter::status($meta),
            'publishAt' => $publishAt ? date('c', $publishAt) : '',
            'description' => is_string($meta['meta']['description'] ?? null) ? $meta['meta']['description'] : '',
            'body' => ltrim($body),
            'meta' => $meta,
            'blocks' => $blocks,
        ];
    }

    protected static function normalize(array $data): array
    {
        $text = fn($key) => is_string($data[$key] ?? null) ? trim($data[$key]) : '';
        $title = $text('title');
        if ($title === '') {
            throw new \RuntimeException('Dê um título ao conteúdo.');
        }
        $slug = self::slug($text('slug') !== '' ? $text('slug') : $title);
        if ($slug === '') {
            throw new \RuntimeException('O endereço precisa ter letras ou números.');
        }
        $status = in_array($text('status'), ['published', 'scheduled'], true) ? $text('status') : 'draft';
        $publishAt = strtotime($text('publishAt'));
        if ($status === 'scheduled' && (!$publishAt || $publishAt <= time())) {
            throw new \RuntimeException('Escolha uma data futura para agendar.');
        }
        return [
            'title' => $title,
            'slug' => $slug,
            'category' => $text('category') !== '' ? self::cleanPath($text('category')) : '',
            'type' => preg_replace('/[^\w\-]/', '', $text('type')) ?: 'post',
            'tags' => array_values(array_unique(array_filter(array_map(fn($tag) => is_string($tag) ? trim($tag) : '', (array) ($data['tags'] ?? [])), fn($tag) => $tag !== ''))),
            'status' => $status,
            'publishAt' => $status === 'scheduled' ? date('c', $publishAt) : '',
            'description' => $text('description'),
            'body' => str_replace("\r\n", "\n", is_string($data['body'] ?? null) ? $data['body'] : ''),
        ];
    }

    protected static function build(array $data, ?array $current): string
    {
        $meta = [
            'title' => $data['title'],
            'type' => $data['type'],
            'tags' => $data['tags'],
            'published' => $data['status'] !== 'draft',
            'publishAt' => $data['publishAt'] ?: ($data['status'] === 'published' ? self::pastSchedule($current) : null),
        ] + self::dates($current);

        if ($data['description'] !== ($current['description'] ?? '')) {
            $extra = is_array($current['meta']['meta'] ?? null) ? $current['meta']['meta'] : [];
            unset($extra['description']);
            $extra += $data['description'] !== '' ? ['description' => $data['description']] : [];
            $meta['meta'] = $extra ?: null;
        }
        return FrontMatter::build($meta, $current['blocks'] ?? [], $data['body']);
    }

    /**
     * Without a creation date, the site uses the date of the file, that changes when it's saved
     */
    protected static function dates(?array $current): array
    {
        return isset($current['blocks']['creationDate']) ? [] : ['creationDate' => date('Y-m-d H:i:s', $current['modified'] ?? time())];
    }

    /**
     * A content that was published by its schedule keeps the date: it's the publication date on the site
     */
    protected static function pastSchedule(?array $current): ?string
    {
        return $current && $current['status'] === 'published' && $current['publishAt'] !== '' ? $current['publishAt'] : null;
    }

    protected static function cleanPath(string $path): string
    {
        $path = trim($path, '/');
        // Existing folders are accepted as they are, new ones become slugs
        if (self::valid($path) && is_dir(self::root() . '/contents/' . $path)) {
            return $path;
        }
        return implode('/', array_filter(array_map([self::class, 'slug'], explode('/', $path)), 'strlen'));
    }

    protected static function freePath(string $path, string $except = ''): string
    {
        $free = $path;
        for ($i = 2; $free !== $except && is_file(self::file($free)); $i++) {
            $free = "{$path}-{$i}";
        }
        return $free;
    }

    /**
     * Moves contents and everything that depends on their paths
     *
     * @param array $moves Old path => new path (the new ones must be free)
     */
    protected static function move(array $moves, string $baseUrl, bool $redirect): void
    {
        $media = [];
        foreach ($moves as $from => $to) {
            $from = (string) $from;
            $target = self::file($to);
            if (!is_dir(dirname($target))) {
                @mkdir(dirname($target), 0755, true);
            }
            if (!@rename(self::file($from), $target)) {
                throw new \RuntimeException("Não foi possível mover /{$from}. Verifique as permissões da pasta contents.");
            }
            $media += MediaLibrary::moveFolder($from, $to);
            @rename(self::autosaveFile($from), self::autosaveFile($to));
            $history = self::data('history/' . self::key($to));
            if (!is_dir($history)) {
                @rename(self::data('history/' . self::key($from)), $history);
            }
        }
        if ($media) {
            self::replaceInAll(fn($raw) => strtr($raw, $media));
        }
        self::relink($moves, $baseUrl);
        if ($redirect) {
            Redirects::add($moves);
        }
    }

    /**
     * Updates the links to moved addresses in all contents
     */
    protected static function relink(array $moves, string $baseUrl): void
    {
        self::replaceInAll(fn($raw) => self::eachLink($raw, $baseUrl, fn($target) => $moves[$target] ?? null));
    }

    /**
     * Calls $change with the path of each link to this site. If it returns a path, the link is replaced
     */
    protected static function eachLink(string $raw, string $baseUrl, callable $change): string
    {
        $host = preg_quote($_SERVER['HTTP_HOST'] ?? 'localhost', '#');
        $base = preg_quote(rtrim($baseUrl, '/'), '#');
        // [text](/address), [ref]: /address and href="/address"; not images or relative links
        $pattern = '#((?<!!)\[(?:[^\[\]]|\[[^\]]*\]\([^)]*\))*\]\(\s*<?|^\[[^\]]+\]:\s*|href=["\'])((?:https?://' . $host . ')?' . $base . '/)(?!/)([^\s"\'<>()?\#]*)#m';
        return preg_replace_callback($pattern, function ($match) use ($change) {
            $target = rtrim(urldecode($match[3]), '/');
            $new = $change($target);
            return $new === null ? $match[0] : $match[1] . $match[2] . $new . (substr($match[3], -1) === '/' ? '/' : '');
        }, $raw) ?? $raw;
    }

    protected static function keepVersion(string $path, bool $auto = false): void
    {
        $dir = self::data('history/' . self::key($path));
        $files = glob($dir . '/*.md') ?: [];
        $last = $files ? (int) basename(end($files), '.md') : 0;
        $raw = file_get_contents(self::file($path));
        if (($auto && time() - $last < self::VERSION_INTERVAL) || ($files && file_get_contents(end($files)) === $raw)) {
            return;
        }
        self::write($dir . '/' . max(time(), $last + 1) . '.md', $raw);
        foreach (array_slice($files, 0, max(0, count($files) + 1 - self::MAX_VERSIONS)) as $old) {
            @unlink($old);
        }
    }

    protected static function autosaveFile(string $path): string
    {
        return self::data('autosave/' . self::key($path) . '.json');
    }

    protected static function trashFile(string $id): string
    {
        return self::data('trash/' . preg_replace('/[^0-9a-f\-]/', '', $id) . '.json');
    }

    /** Folder or file name for the internal data of a content */
    protected static function key(string $path): string
    {
        return str_replace('/', '~', $path);
    }

    protected static function registeredCategories(): array
    {
        $file = self::categoriesFile();
        return is_file($file) ? (Yaml::parseFile($file) ?: []) : [];
    }

    protected static function categoriesFile(): string
    {
        return self::root() . '/config/categories.yml';
    }
}
