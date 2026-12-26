<?php
/**
 * Laralabs Typper
 */

namespace Typper;

use Symfony\Component\Yaml\Yaml;

/**
 * Reads and writes the metadata header of the content files
 *
 * @package \Typper
 */
class FrontMatter
{
    /**
     * Splits a raw file into its metadata and its markdown.
     * If the YAML is invalid (e.g. an unquoted title with ": "), each key is read by itself, so
     * one bad line doesn't discard the others.
     *
     * @param string $raw
     * @return array ['meta' => array, 'blocks' => array (key => raw text), 'body' => string]
     */
    public static function parse(string $raw): array
    {
        $noHeader = ['meta' => [], 'blocks' => [], 'body' => $raw];

        $parts = preg_split('/^(?:===|---)\s*$/m', $raw, 2);
        if (count($parts) < 2) {
            return $noHeader;
        }

        $header = trim($parts[0]);
        $blocks = self::blocks($header);
        if ($header !== '' && empty($blocks)) {
            // It's a "---" line in the middle of a text without metadata
            return $noHeader;
        }

        try {
            $meta = Yaml::parse($header) ?? [];
        } catch (\Exception $e) {
            $meta = null;
        }
        if (!is_array($meta)) {
            $meta = [];
            foreach ($blocks as $key => $block) {
                try {
                    $meta[$key] = Yaml::parse($block)[$key] ?? null;
                } catch (\Exception $e) {
                    $meta[$key] = self::rawValue($block);
                }
            }
        }

        // Unquoted titles and tags are plain text: YAML would cut "# ..." and change numbers and dates
        if (isset($blocks['title']) && preg_match('/^[^"\'|>]/', self::rawValue($blocks['title']))) {
            $meta['title'] = self::rawValue($blocks['title']);
        }
        if (isset($blocks['tags']) && preg_match('/^(?:\[([^"\'\[\]]*)\]|([^"\'\[\]]+))$/', self::rawValue($blocks['tags']), $matches)) {
            $meta['tags'] = explode(',', $matches[2] ?? $matches[1]);
        }

        $meta['title'] = is_scalar($meta['title'] ?? '') ? (string) ($meta['title'] ?? '') : '';
        $meta['tags'] = array_values(array_filter(
            array_map(fn($tag) => is_scalar($tag) ? trim((string) $tag) : '', (array) ($meta['tags'] ?? [])),
            fn($tag) => $tag !== ''
        ));

        return ['meta' => $meta, 'blocks' => $blocks, 'body' => $parts[1]];
    }

    /**
     * Builds the raw file of a content
     *
     * @param array $meta title, type, tags and published, plus any other key to write (null removes it)
     * @param array $blocks Raw blocks of an existing file, to keep its other metadata as they are
     * @param string $body
     * @return string
     */
    public static function build(array $meta, array $blocks, string $body): string
    {
        $meta['title'] = trim(preg_replace('/\s+/u', ' ', $meta['title']));
        $meta['tags'] = array_values($meta['tags'] ?? []) ?: null;
        $meta['published'] = (bool) $meta['published'];

        $header = '';
        foreach ($meta as $key => $value) {
            if ($value !== null) {
                $isMap = is_array($value) && !array_is_list($value);
                $header .= $isMap ? Yaml::dump([$key => $value], 4, 2) : $key . ': ' . Yaml::dump($value, 0) . "\n";
            }
        }
        foreach ($blocks as $key => $block) {
            if (!array_key_exists($key, $meta) && !in_array(strtolower($key), ['title', 'type', 'tags', 'published'], true)) {
                $header .= rtrim($block) . "\n";
            }
        }

        return $header . "===\n" . ltrim($body);
    }

    /**
     * Tells if the metadata describes a content that visitors can see now.
     * Without the "published" key, it's published; with "publishAt", only from that date on.
     *
     * @param array $meta
     * @return bool
     */
    public static function isPublished(array $meta): bool
    {
        return self::status($meta) === 'published';
    }

    /**
     * @param array $meta
     * @return string published, scheduled or draft
     */
    public static function status(array $meta): string
    {
        if (isset($meta['published']) && !filter_var($meta['published'], FILTER_VALIDATE_BOOLEAN)) {
            return 'draft';
        }
        return self::timestamp($meta['publishAt'] ?? null) > time() ? 'scheduled' : 'published';
    }

    /**
     * Converts a metadata date (text, or the number YAML makes of an unquoted date) to a timestamp
     *
     * @param mixed $date
     * @return int 0 when there is no valid date
     */
    public static function timestamp($date): int
    {
        return is_int($date) ? $date : (is_string($date) ? (int) strtotime($date) : 0);
    }

    /**
     * Groups the header by top level key, with the indented lines that belong to it
     */
    protected static function blocks(string $header): array
    {
        $blocks = [];
        $current = null;
        foreach (preg_split('/\R/', $header) as $line) {
            if (preg_match('/^([\w\-]+)\s*:(?:\s|$)/u', $line, $matches)) {
                $current = $matches[1];
                $blocks[$current] = $line;
            } elseif ($current !== null) {
                $blocks[$current] .= "\n" . $line;
            } elseif (trim($line) !== '' && $line[0] !== '#') {
                return [];
            }
        }
        return $blocks;
    }

    /**
     * Gets the text after "key:" on the first line of a block
     */
    protected static function rawValue(string $block): string
    {
        return trim(explode(':', strtok($block, "\n"), 2)[1] ?? '');
    }
}
