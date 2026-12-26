<?php
/**
 * Laralabs Typper
 */

namespace Typper;

use Typper\Skeleton\ContentInterface;
use Typper\Skeleton\ThemeManagerInterface;

/**
 * Typper Theme Manager
 * 
 * @package Typper
 */
class ThemeManager implements ThemeManagerInterface
{
    /**
     * The current active theme
     *
     * @var string
     */
    public $activeTheme;

    /**
     * The path for themes folder
     *
     * @var string
     */
    public $themesPath;

    /**
     * The articles loader
     *
     * @var Loader
     */
    protected $loader;

    /**
     * ThemeManager constructor
     */
    public function __construct()
    {
        $this->activeTheme = config('theme') ?? 'default';
        $this->themesPath = trim(config('app.themesPath'), '/');
        $this->loader = new Loader();
    }

    /**
     * Loads a template by a given path
     *
     * @param string $path
     */
    public function fromPath(string $path)
    {
        $cleanPath = trim($path, '/');
        
        $isLoggedIn = typper_is_logged_in();

        if (config('maintenance') && !$isLoggedIn) {
            $this->showMaintenance();
        }

        // Add support for tags
        if (strpos($cleanPath, 'tag/') === 0) {
            $tagParts = explode('/', $cleanPath);
            $tag = $tagParts[1] ?? '';
            if ($tag !== '') {
                $this->showTagTemplate(urldecode($tag));
            }
            return;
        }
        
        $lookupPath = in_array($cleanPath, ['', 'home']) ? 'home' : $cleanPath;
        
        $content = $this->getContentFromPath($lookupPath);

        // Prévia do painel: mostra as alterações ainda não publicadas
        if ($isLoggedIn && isset($_GET['preview'])) {
            $draft = ContentStore::autosavedRaw($lookupPath);
            if ($draft !== null) {
                $content = Content::fromRaw($lookupPath, $draft);
            }
        }
        
        // Bloqueia a visualização de conteúdos não publicados se não estiver logado
        if (!$content->notFound && !$content->published && !$isLoggedIn) {
            $content->notFound = true;
        }

        if (!$content->notFound) {
            $this->showContentTemplate($content);
            return;
        }

        if (in_array($cleanPath, ['', 'home'])) {
            $this->showHomeIfPossible($cleanPath);
        }

        // If the content was not found, try to get it as a category or returns a not found
        $category = Category::fromSlug($cleanPath);
        if (!$category->notFound) {
            $this->showCategoryTemplate($category);
        } else {
            $this->redirectIfMoved($cleanPath);
            $this->showNotFoundTemplate();
        }
    }

    /**
     * Tells which addresses are written in the files of the active theme (menus, styles of a category...).
     * They aren't updated when a content or category moves, so the panel warns about them.
     *
     * @param string[] $paths
     * @return string[]
     */
    public static function mentions(array $paths): array
    {
        $dir = ContentStore::root() . '/themes/' . basename(config('theme') ?? 'default');
        if (!is_dir($dir)) {
            return [];
        }
        $code = '';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && in_array($file->getExtension(), ['php', 'twig', 'html'], true)) {
                $code .= file_get_contents($file->getPathname()) . "\n";
            }
        }
        return array_values(array_filter($paths, fn($path) => $path !== 'home' && preg_match('#["\'/]' . preg_quote($path, '#') . '["\'/?\#]#', $code)));
    }

    /**
     * Sends the visitor to the new address of a content or category that was moved
     *
     * @param string $path
     */
    protected function redirectIfMoved(string $path)
    {
        $target = Redirects::find(urldecode($path));
        if ($target === null) {
            return;
        }
        header('Cache-Control: max-age=3600');
        header('Location: ' . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/' . $target, true, 301);
        exit;
    }

    /**
     * Shows the maintenance page: maintenance.php of the theme, if there is one, or a simple notice
     */
    protected function showMaintenance()
    {
        http_response_code(503);
        header('Retry-After: 3600');
        $template = "{$this->themesPath}/{$this->activeTheme}/maintenance.php";
        if (file_exists($template)) {
            include_once($template);
            exit;
        }
        $title = htmlspecialchars(config('siteTitle') ?: 'Typper');
        echo "<!DOCTYPE html><html lang=\"pt-BR\"><head><meta charset=\"UTF-8\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\"><title>{$title}</title></head>"
            . "<body style=\"margin:0;min-height:100vh;display:grid;place-items:center;text-align:center;font-family:system-ui,sans-serif;background:#f4f5fa;color:#17153a\"><main style=\"padding:24px\"><h1>{$title}</h1><p>O site está em manutenção e volta em breve.</p></main></body></html>";
        exit;
    }

    /**
     * Show home template if it exists. If it doesn't, handle "home" as a normal content
     *
     * @param string $path
     */
    protected function showHomeIfPossible(string $path)
    {
        $homeFilePath = "{$this->themesPath}/{$this->activeTheme}/home.php";
        if (in_array($path, ['', '/', 'home']) && file_exists($homeFilePath)) {
            include_once($homeFilePath);
            exit;
        }
    }

    /**
     * Gets a content from a given path
     *
     * @param string $path
     * @return ContentInterface
     */
    protected function getContentFromPath(string $path): ContentInterface
    {
        return $this->loader->load($path);
    }

    /**
     * Includes a part of the template
     *
     * @param string $part
     * @param array $data
     */
    protected function includeTemplatePart(string $part, array $data = [])
    {
        extract($data);
        include_once("{$this->themesPath}/{$this->activeTheme}/{$part}.php");
    }

    /**
     * Shows the category template
     * @param Category $category
     */
    protected function showCategoryTemplate(Category $category)
    {
        $this->includeTemplatePart('header', ['category' => $category]);
        $this->includeTemplatePart('category', ['category' => $category]);
        $this->includeTemplatePart('footer', ['category' => $category]);
        exit;
    }

    /**
     * Shows the tag template
     * @param string $tag
     */
    protected function showTagTemplate(string $tag)
    {
        // Se não houver arquivo tag.php no tema, tenta usar o category.php como fallback (ou dá not found)
        if (!file_exists("{$this->themesPath}/{$this->activeTheme}/tag.php")) {
            $this->showNotFoundTemplate();
        }
        $this->includeTemplatePart('header', ['tag' => $tag]);
        $this->includeTemplatePart('tag', ['tag' => $tag]);
        $this->includeTemplatePart('footer', ['tag' => $tag]);
        exit;
    }

    /**
     * Shows the content template
     */
    protected function showContentTemplate(Content $content)
    {
        $this->includeTemplatePart('header', ['content' => $content]);
        $this->includeTemplatePart('content', ['content' => $content]);
        $this->includeTemplatePart('footer', ['content' => $content]);
        exit;
    }

    /**
     * Shows the not found template
     */
    protected function showNotFoundTemplate()
    {
        http_response_code(404);
        $this->includeTemplatePart('header');
        $this->includeTemplatePart('not_found');
        $this->includeTemplatePart('footer');
        exit;
    }
}