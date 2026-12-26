<?php
/**
 * Laralabs Typper
 */

namespace Typper;

use Symfony\Component\Yaml\Yaml;

/**
 * Backups of the site: contents, images, settings and themes. The panel password isn't included.
 *
 * @package \Typper
 */
class Backup
{
    const FOLDERS = ['contents', 'files', 'config', 'themes'];
    const KEEP = 3;

    /**
     * Creates a .zip in panel/data/backups, that keeps only the last ones
     *
     * @return string Path of the file
     */
    public static function create(): string
    {
        self::requireZip();
        $dir = ContentStore::data('backups');
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $file = $dir . '/typper-backup-' . date('Y-m-d-His') . '-' . bin2hex(random_bytes(3)) . '.zip';
        $zip = new \ZipArchive();
        if ($zip->open($file, \ZipArchive::CREATE) !== true) {
            throw new \RuntimeException('Não foi possível criar o backup. Verifique as permissões da pasta panel/data.');
        }
        $root = ContentStore::root();
        foreach (self::FOLDERS as $folder) {
            if (!is_dir("{$root}/{$folder}")) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$root}/{$folder}", \RecursiveDirectoryIterator::SKIP_DOTS)) as $item) {
                if ($item->isFile() && $item->isReadable()) {
                    $zip->addFile($item->getPathname(), str_replace('\\', '/', substr($item->getPathname(), strlen($root) + 1)));
                }
            }
        }
        $zip->setArchiveComment('typper-backup');
        if (!$zip->close()) {
            @unlink($file);
            throw new \RuntimeException('Não foi possível gravar o backup. Verifique o espaço em disco.');
        }

        $old = glob($dir . '/typper-backup-*.zip') ?: [];
        foreach (array_slice($old, 0, max(0, count($old) - self::KEEP)) as $extra) {
            @unlink($extra);
        }
        return $file;
    }

    /**
     * Tells what a backup has, before restoring it
     */
    public static function inspect(string $file): array
    {
        $counts = ['contents' => 0, 'files' => 0, 'config' => 0];
        $zip = self::open($file);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (self::restorable($name)) {
                $counts[strtok($name, '/')]++;
            }
        }
        $zip->close();
        if (!array_sum($counts)) {
            throw new \RuntimeException('Este arquivo não é um backup do Typper.');
        }
        return $counts;
    }

    /**
     * Restores contents, images and settings, after making a backup of the current site. Files that
     * aren't in the backup are kept. Themes aren't restored: they have PHP code.
     */
    public static function restore(string $file): array
    {
        $counts = self::inspect($file);
        self::create();
        $zip = self::open($file);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (!self::restorable($name)) {
                continue;
            }
            $text = $zip->getFromIndex($i);
            if ($text === false) {
                throw new \RuntimeException("O backup está danificado: {$name}.");
            }
            if (strtok($name, '/') === 'config') {
                Yaml::parse($text); // An invalid settings file would take the site down
            }
            ContentStore::write(ContentStore::root() . '/' . $name, $text);
            $date = $zip->statIndex($i)['mtime'] ?? 0;
            if ($date) {
                @touch(ContentStore::root() . '/' . $name, $date);
            }
        }
        $zip->close();
        ContentStore::clearCache();
        return $counts;
    }

    protected static function restorable(string $name): bool
    {
        $extensions = implode('|', MediaLibrary::EXTENSIONS);
        return ContentStore::valid($name) && (bool) preg_match("#^(contents/.+\\.md|config/[^/]+\\.yml|files/.+\\.({$extensions}))$#i", $name);
    }

    protected static function open(string $file): \ZipArchive
    {
        self::requireZip();
        $zip = new \ZipArchive();
        if ($zip->open($file, \ZipArchive::RDONLY) !== true) {
            throw new \RuntimeException('Envie um arquivo .zip gerado pelo Typper.');
        }
        return $zip;
    }

    protected static function requireZip(): void
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('O servidor não tem a extensão zip do PHP, necessária para os backups.');
        }
    }
}
