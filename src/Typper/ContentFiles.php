<?php
/**
 * Laralabs Typper
 */

namespace Typper;

/**
 * Operations on the content and media folders shared by the panel pages
 *
 * @package \Typper
 */
class ContentFiles
{
    /**
     * Moves the media of a content to the folder of its new path and updates the links to them.
     * Only files are moved: subfolders belong to the contents of a category with the same slug.
     *
     * @param string $from Old path (category/slug)
     * @param string $to New path
     */
    public static function moveMedia(string $from, string $to): void
    {
        self::replaceLinks(self::moveFiles($from, $to));
    }

    /**
     * Moves the folders of a category (contents and media) and updates the links to the media
     *
     * @param string $from Old category slug
     * @param string $to New category slug
     * @return bool False if there are already contents in the new folder or it can't be moved
     */
    public static function moveCategory(string $from, string $to): bool
    {
        $oldDir = self::root() . '/contents/' . $from;
        $newDir = self::root() . '/contents/' . $to;
        if (is_dir($newDir) && (count(scandir($newDir)) > 2 || !@rmdir($newDir))) {
            return false;
        }
        if (is_dir($oldDir) && !@rename($oldDir, $newDir)) {
            return false;
        }

        $links = [];
        foreach (glob(self::root() . "/files/{$from}/*", GLOB_ONLYDIR) ?: [] as $dir) {
            $links += self::moveFiles($from . '/' . basename($dir), $to . '/' . basename($dir));
        }
        @rmdir(self::root() . '/files/' . $from);
        self::replaceLinks($links);
        return true;
    }

    /**
     * Clears the cache of the site
     */
    public static function clearCache(): void
    {
        try {
            (new Loader())->clear();
        } catch (\Throwable $e) {
            // The cache must not prevent the content from being saved
        }
    }

    /**
     * @return array Old link => new link of each moved file
     */
    protected static function moveFiles(string $from, string $to): array
    {
        $oldDir = self::root() . '/files/' . $from;
        $newDir = self::root() . '/files/' . $to;
        $files = array_filter(glob($oldDir . '/*') ?: [], 'is_file');
        if (empty($files) || (!is_dir($newDir) && !@mkdir($newDir, 0755, true))) {
            return [];
        }

        $links = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (!file_exists("{$newDir}/{$name}") && @rename($file, "{$newDir}/{$name}")) {
                $links["/files/{$from}/{$name}"] = "/files/{$to}/{$name}";
            }
        }
        @rmdir($oldDir); // Only works if it's empty
        return $links;
    }

    /**
     * Replaces media links in all contents, keeping the file dates (they are the default creation date)
     */
    protected static function replaceLinks(array $links): void
    {
        if (empty($links)) {
            return;
        }
        $dir = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root() . '/contents', \RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($dir as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'md') {
                continue;
            }
            $path = $file->getPathname();
            $modified = $file->getMTime();
            $content = file_get_contents($path);
            $updated = strtr($content, $links);
            if ($updated !== $content && file_put_contents($path, $updated) !== false) {
                @touch($path, $modified);
            }
        }
    }

    protected static function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
