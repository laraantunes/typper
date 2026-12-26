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
     * @param array $meta title, type, tags and published
     * @param array $blocks Raw blocks of an existing file, to keep its other metadata as they are
     * @param string $body
     * @return string
     */
    public static function build(array $meta, array $blocks, string $body): string
    {
        $title = trim(preg_replace('/\s+/u', ' ', $meta['title']));
        $header = 'title: ' . Yaml::dump($title) . "\n";
        $header .= 'type: ' . Yaml::dump($meta['type']) . "\n";
        if (!empty($meta['tags'])) {
            $header .= 'tags: ' . Yaml::dump(array_values($meta['tags']), 0) . "\n";
        }
        $header .= 'published: ' . ($meta['published'] ? 'true' : 'false') . "\n";

        foreach ($blocks as $key => $block) {
            if (!in_array(strtolower($key), ['title', 'type', 'tags', 'published'], true)) {
                $header .= rtrim($block) . "\n";
            }
        }

        return $header . "===\n" . ltrim($body);
    }

    /**
     * Tells if the metadata describes a published content. Without the key, it's published
     *
     * @param array $meta
     * @return bool
     */
    public static function isPublished(array $meta): bool
    {
        return !isset($meta['published']) || filter_var($meta['published'], FILTER_VALIDATE_BOOLEAN);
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
