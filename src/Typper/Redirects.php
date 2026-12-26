<?php
/**
 * Laralabs Typper
 */

namespace Typper;

use Symfony\Component\Yaml\Yaml;

/**
 * Old addresses of moved contents and categories (config/redirects.yml: old: new)
 *
 * @package \Typper
 */
class Redirects
{
    /**
     * @return array Old path => new path
     */
    public static function all(): array
    {
        $file = self::file();
        return is_file($file) ? (Yaml::parseFile($file) ?: []) : [];
    }

    /**
     * Finds the new path of an address
     */
    public static function find(string $path): ?string
    {
        return self::all()[trim($path, '/')] ?? null;
    }

    /**
     * Registers moved paths. Older redirects follow them, so a visitor is redirected only once
     *
     * @param array $moves Old path => new path
     */
    public static function add(array $moves): void
    {
        if (empty($moves)) {
            return;
        }
        $redirects = array_map(fn($target) => $moves[$target] ?? $target, self::all());
        $redirects = $moves + $redirects;
        foreach ($moves as $to) {
            unset($redirects[$to]); // There is a content in this address again
        }
        self::save($redirects);
    }

    public static function remove(string $from): void
    {
        $redirects = self::all();
        if (isset($redirects[$from])) {
            unset($redirects[$from]);
            self::save($redirects);
        }
    }

    protected static function save(array $redirects): void
    {
        file_put_contents(self::file(), Yaml::dump($redirects), LOCK_EX);
    }

    protected static function file(): string
    {
        return dirname(__DIR__, 2) . '/config/redirects.yml';
    }
}
