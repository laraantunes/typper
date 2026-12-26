<?php
/**
 * Laralabs Typper
 */

namespace Typper;

use Arrayy\Arrayy;
use Typper\Skeleton\ContentInterface;
use Typper\Parsers\Parser;
use Typper\Parsers\Content\ParseDownExtraParser;

/**
 * The Content Class
 * 
 *
 * @package \Typper
 */
class Content implements ContentInterface
{
    /**
     * The content's slug
     *
     * @var string
     */
    public $slug;

    /**
     * The content's file path
     *
     * @var string
     */
    public $filePath;
    /**
     * The content's title
     *
     * @var string
     */
    public $title;

    /**
     * The content's subtitle
     *
     * @var string
     */
    public $subtitle = '';

    /**
     * The content's content
     *
     * @var string
     */
    public $content = '';

    /**
     * The content's author (when different from defined on site.yml)
     *
     * @var string
     */
    public $author;

    /**
     * The category of the content
     *
     * @var Category
     */
    public $category;

    /**
     * The parent content (if this content is inside a category)
     *
     * @var ContentInterface|null
     */
    public $parent = null;

    /**
     * Defines if the content is published or not. Default true
     *
     * @var boolean
     */
    public $published = true;

    /**
     * If true, the content will be published on a future date (publishAt)
     *
     * @var boolean
     */
    public $scheduled = false;

    /**
     * If true, the description was written by the author, not taken from the text
     *
     * @var boolean
     */
    public $hasDescription = false;

    /**
     * The creation date of the content. If informed on file metadata, 
     * gets the data from there. If not, try to get it from the .md file
     *
     * @var string
     */
    public $creationDate;

    /**
     * The publication date of the content
     *
     * @var [type]
     */
    public $publicationDate;

    /**
     * The content type. Default 'post'
     * It can be 'post' or 'page'
     *
     * @var string
     */
    public $type = 'post';

    /**
     * An array of tags for the content
     *
     * @var array
     */
    public $tags = [];

    /**
     * An array of metadata for the content
     *
     * @var Arrayy
     */
    public $meta;

    /**
     * If true, the content was not found
     *
     * @var boolean
     */
    public $notFound = false;

    /**
     * Gets a Content object based on a given path
     *
     * @param string $path
     * @return self
     */
    public static function fromPath(string $path): ContentInterface
    {
        $contentsPath = trim(config('app.contentsPath','/'));
        $filePath = "{$contentsPath}/{$path}.md";

        if (!file_exists($filePath)) {
            $content = new self;
            $content->slug = $path;
            $content->filePath = $filePath;
            $content->notFound = true;
            return $content;
        }

        return static::fromRaw($path, file_get_contents($filePath), $filePath);
    }

    /**
     * Gets a Content object from the text of a file, saved or not (used by the panel preview)
     *
     * @param string $path
     * @param string $raw
     * @param string|null $filePath
     * @return self
     */
    public static function fromRaw(string $path, string $raw, ?string $filePath = null): ContentInterface
    {
        $filePath = $filePath ?? trim(config('app.contentsPath', '/')) . "/{$path}.md";
        $content = self::parser()->parseRaw($raw);
        $contentData = $content->getMetadata();
        $contentData['slug'] = $path;
        $contentData['filePath'] = $filePath;
        $contentData['content'] = $content->getContent();
        return static::fromArray($contentData);
    }

    /**
     * Builds a Content object with a given array
     *
     * @param array $array
     * @return self
     */
    public static function fromArray(array $array): ContentInterface
    {
        $content = new self;
        $content->slug = $array['slug'];
        $content->filePath = $array['filePath'];
        $content->title = $array['title'] ?? '';
        $content->subtitle = $array['subtitle'] ?? '';
        $content->content = $array['content'] ?? '';
        $content->author = $array['author'] ?? config('author');
        $content->published = FrontMatter::isPublished($array);
        $content->scheduled = FrontMatter::status($array) === 'scheduled';
        // YAML turns unquoted dates into numbers, that the themes can't read
        foreach (['creationDate', 'publicationDate'] as $key) {
            if (is_int($array[$key] ?? null)) {
                $array[$key] = gmdate('Y-m-d H:i:s', $array[$key]);
            }
        }
        if (empty($array['publicationDate']) && !empty($array['publishAt'])) {
            $array['publicationDate'] = date('Y-m-d H:i:s', FrontMatter::timestamp($array['publishAt']));
        }
        if (!empty($array['creationDate'])) {
            $content->creationDate = $array['creationDate'];
        } else {
            $content->creationDate = date('Y-m-d', @filemtime($content->filePath) ?: time());
        }
         
        if ($content->published) {
            $content->publicationDate = $content->creationDate;
            if (!empty($array['publicationDate'])) {
                $content->publicationDate = $array['publicationDate'];
            }
        }
        
        if (!empty($array['type'])) {
            $content->type = $array['type'];
        }
        if (!empty($array['tags'])) {
            $content->tags = $array['tags'];
        }
        if (!empty($array['meta'])) {
            $content->meta = new Arrayy($array['meta']);
        } else {
            $content->meta = new Arrayy([]);
        }
        $content->hasDescription = $content->meta->has('description');

        if (!empty($content->content)) {
            if (!$content->meta->has('description')) {
                $contentDesc = strip_tags($content->content);
                $words = preg_split('/\s+/', $contentDesc);
                $maxDescWords = config('seo_max_description') ?: 30;
                if (count($words) > $maxDescWords) {
                    $words = array_slice($words, 0, $maxDescWords);
                    $contentDesc = implode(' ', $words) . '...';
                }
                $contentDesc = trim($contentDesc);
                if (!empty($contentDesc)) {
                    $content->meta->set('description', $contentDesc);
                }
            }

            if (!$content->meta->has('thumbnail')) {
                if (preg_match('/<img[^>]+src=(["\'])(.*?)\1/i', $content->content, $matches)) {
                    $content->meta->set('thumbnail', $matches[2]);
                }
            }
        }
        $content->category = Category::fromSlug(getCategoryFromSlug($content->slug));

        $categorySlug = getCategoryFromSlug($content->slug);
        if (!empty($categorySlug)) {
            $parentContent = self::fromPath($categorySlug);
            if (!$parentContent->notFound) {
                $content->parent = $parentContent;
            }
        }

        return $content;
    }

    /**
     * Gets a Content based on it's file path
     *
     * @param string $path
     * @return ContentInterface
     */
    public static function fromFilePath(string $path): ContentInterface
    {
        // Obter caminho absoluto do diretório de conteúdos
        $contentsPath = realpath(config('app.contentsPath'));
        $absPath = realpath($path) ?: $path;
        
        if ($contentsPath && strpos($absPath, $contentsPath) === 0) {
            $relativePath = substr($absPath, strlen($contentsPath));
            $slug = ltrim(str_replace('.md', '', $relativePath), '/\\');
            $slug = str_replace('\\', '/', $slug);
            return self::fromPath($slug);
        }
        
        // Fallback caso falhe
        $path = str_replace('.md', '', ltrim(str_replace('\\', '/', $path), '/'));
        return self::fromPath($path);
    }

    /**
     * Gets the parser for data
     *
     * @return Parser
     */
    protected static function parser()
    {
        $contentParser = config('parser.contentParser', \Typper\Parsers\Content\ParseDownExtraParser::class);
        return new Parser(
            new $contentParser
        );
    }
}

