<?php
namespace Typper\Parsers;

use Typper\FrontMatter;
use Typper\Skeleton\ContentParserInterface;

class Parser
{
    protected $contentParser;

    public function __construct(ContentParserInterface $contentParser)
    {
        $this->contentParser = $contentParser;
    }

    public function parse(string $filePath): Document
    {
        if (!file_exists($filePath)) {
            return new Document();
        }

        return $this->parseRaw(file_get_contents($filePath));
    }

    public function parseRaw(string $rawContent): Document
    {
        ['meta' => $metadata, 'body' => $body] = FrontMatter::parse($rawContent);
        $markdownStr = trim($body);

        $htmlContent = $this->contentParser->parse($markdownStr);

        return new Document($metadata, $htmlContent);
    }
}
