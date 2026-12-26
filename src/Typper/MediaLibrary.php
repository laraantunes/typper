<?php
/**
 * Laralabs Typper
 */

namespace Typper;

use Symfony\Component\Yaml\Yaml;

/**
 * The images of the site: files/{path of the content}/ and files/_biblioteca/
 *
 * @package \Typper
 */
class MediaLibrary
{
    const EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];
    const SHARED_FOLDER = '_biblioteca';

    /**
     * Lists all images, with the contents where each one appears
     */
    public static function all(): array
    {
        $root = self::root();
        if (!is_dir($root)) {
            return [];
        }
        [$usage, $usageAlt] = self::usage();
        $alts = self::alts();
        $items = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if (!$file->isFile() || !in_array(strtolower($file->getExtension()), self::EXTENSIONS, true)) {
                continue;
            }
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $size = strtolower($file->getExtension()) === 'svg' ? false : @getimagesize($file->getPathname());
            $items[] = [
                'path' => $path,
                'name' => basename($path),
                'folder' => dirname($path),
                'bytes' => $file->getSize(),
                'width' => $size[0] ?? 0,
                'height' => $size[1] ?? 0,
                'modified' => $file->getMTime(),
                'alt' => $alts[$path] ?? $usageAlt[$path] ?? '',
                'usedIn' => $usage[$path] ?? [],
            ];
        }
        usort($items, fn($a, $b) => $b['modified'] <=> $a['modified'] ?: strcmp($a['path'], $b['path']));
        return $items;
    }

    /**
     * Saves an uploaded image with a readable name
     *
     * @param array $upload An item of $_FILES
     * @param string $folder Path of the content, or empty for the shared folder
     * @return string Path inside files/
     */
    public static function upload(array $upload, string $folder = ''): string
    {
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $tooBig = in_array($upload['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
            throw new \RuntimeException($tooBig ? 'A imagem passa do limite de ' . ini_get('upload_max_filesize') . ' do servidor.' : 'Nenhuma imagem recebida.');
        }
        $folder = $folder !== '' && ContentStore::valid($folder) ? $folder : self::SHARED_FOLDER;
        $extension = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));
        $size = @getimagesize($upload['tmp_name']);
        if (!in_array($extension, self::EXTENSIONS, true)) {
            $extension = $size ? ltrim((string) image_type_to_extension($size[2]), '.') : '';
        }
        $isSvg = $extension === 'svg' && stripos((string) file_get_contents($upload['tmp_name'], false, null, 0, 4096), '<svg') !== false;
        if (!in_array($extension, self::EXTENSIONS, true) || (!$size && !$isSvg)) {
            throw new \RuntimeException('Envie uma imagem JPG, PNG, GIF, WebP ou SVG.');
        }

        $dir = self::root() . '/' . $folder;
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $path = self::freePath($folder . '/' . (ContentStore::slug(pathinfo($upload['name'], PATHINFO_FILENAME)) ?: 'imagem'), $extension);
        if (!@move_uploaded_file($upload['tmp_name'], self::root() . '/' . $path)) {
            throw new \RuntimeException('Não foi possível gravar a imagem. Verifique as permissões da pasta files.');
        }
        return $path;
    }

    /**
     * Renames an image and its links
     */
    public static function rename(string $path, string $name): string
    {
        $file = self::file($path);
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $name = ContentStore::slug(preg_replace('/\.' . preg_quote($extension, '/') . '$/i', '', $name));
        if ($name === '') {
            throw new \RuntimeException('Dê um nome ao arquivo.');
        }
        $base = (dirname($path) !== '.' ? dirname($path) . '/' : '') . $name;
        if ("{$base}.{$extension}" === $path) {
            return $path;
        }
        $new = self::freePath($base, $extension);
        if (!@rename($file, self::root() . '/' . $new)) {
            throw new \RuntimeException('Não foi possível renomear a imagem.');
        }
        self::renameAlts([$path => $new]);
        ContentStore::replaceInAll(fn($raw) => self::replaceLinks($raw, [$path => $new]));
        ContentStore::clearCache();
        return $new;
    }

    public static function delete(string $path): void
    {
        if (!@unlink(self::file($path))) {
            throw new \RuntimeException('Não foi possível excluir a imagem.');
        }
        @rmdir(dirname(self::root() . '/' . $path)); // Only works if it's empty
        self::setAlt($path, '');
    }

    /**
     * Alternative text used when the image is inserted in a content
     */
    public static function setAlt(string $path, string $alt): void
    {
        $alts = self::alts();
        $alt = trim(preg_replace('/\s+/u', ' ', $alt));
        if (($alts[$path] ?? '') === $alt) {
            return;
        }
        $alts[$path] = $alt;
        self::saveAlts(array_filter($alts, 'strlen'));
    }

    /**
     * @return string[] Names of the images in the folder of a content
     */
    public static function folderFiles(string $folder): array
    {
        return array_values(array_map('basename', array_filter(glob(self::root() . '/' . $folder . '/*') ?: [], 'is_file')));
    }

    /**
     * Moves the images of a content that changed its path. Subfolders stay: they belong to the
     * contents of a category with the same address.
     *
     * @return array Old link => new link
     */
    public static function moveFolder(string $from, string $to): array
    {
        $oldDir = self::root() . '/' . $from;
        $newDir = self::root() . '/' . $to;
        $files = self::folderFiles($from);
        if (!$files || (!is_dir($newDir) && !@mkdir($newDir, 0755, true))) {
            return [];
        }
        $moved = [];
        foreach ($files as $name) {
            if (!file_exists("{$newDir}/{$name}") && @rename("{$oldDir}/{$name}", "{$newDir}/{$name}")) {
                $moved["{$from}/{$name}"] = "{$to}/{$name}";
            }
        }
        @rmdir($oldDir);
        @rmdir(dirname($oldDir));
        self::renameAlts($moved);
        $links = [];
        foreach ($moved as $old => $new) {
            $links["/files/{$old}"] = "/files/{$new}";
        }
        return $links;
    }

    protected static function replaceLinks(string $raw, array $moved): string
    {
        foreach ($moved as $old => $new) {
            $raw = str_replace("/files/{$old}", "/files/{$new}", $raw);
        }
        return $raw;
    }

    protected static function usage(): array
    {
        $usage = $alts = [];
        foreach (ContentStore::all(true) as $content) {
            if (preg_match_all('#(?:!\[([^\]]*)\]\(\s*<?)?[^\s"\'()<>\[\]]*/files/([^\s"\'()<>?\#]+)#', $content['body'], $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $path = urldecode($match[2]);
                    $usage[$path][$content['path']] = ['path' => $content['path'], 'title' => $content['title']];
                    if (trim($match[1]) !== '' && !in_array($match[1], ['image', basename($path)], true)) {
                        $alts[$path] = $alts[$path] ?? trim($match[1]);
                    }
                }
            }
        }
        return [array_map('array_values', $usage), $alts];
    }

    protected static function freePath(string $base, string $extension): string
    {
        $path = "{$base}.{$extension}";
        for ($i = 2; file_exists(self::root() . '/' . $path); $i++) {
            $path = "{$base}-{$i}.{$extension}";
        }
        return $path;
    }

    protected static function file(string $path): string
    {
        $file = self::root() . '/' . $path;
        if (!ContentStore::valid($path) || !in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EXTENSIONS, true) || !is_file($file)) {
            throw new \RuntimeException('Esta imagem não existe mais.');
        }
        return $file;
    }

    protected static function alts(): array
    {
        $file = ContentStore::root() . '/config/media.yml';
        return is_file($file) ? (Yaml::parseFile($file) ?: []) : [];
    }

    protected static function renameAlts(array $moved): void
    {
        $alts = self::alts();
        $changed = array_intersect_key($alts, $moved);
        if ($changed) {
            foreach ($changed as $path => $alt) {
                unset($alts[$path]);
                $alts[$moved[$path]] = $alt;
            }
            self::saveAlts($alts);
        }
    }

    protected static function saveAlts(array $alts): void
    {
        ContentStore::write(ContentStore::root() . '/config/media.yml', Yaml::dump($alts));
    }

    protected static function root(): string
    {
        return ContentStore::root() . '/files';
    }
}
