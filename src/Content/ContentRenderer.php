<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Content;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\MarkdownConverter;
use Manuxi\SuluForumBundle\Model\PostFormat;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/**
 * Turns the text of a post into safe HTML.
 *
 * - Markdown (members): raw HTML is not interpreted but shown as text, unsafe link schemes are dropped, the result
 *   is sanitized again.
 * - HTML (imported content): sanitized with a slightly wider list of elements (images, tables).
 *
 * The result is stored, and {@see self::sanitize()} cleans it once more on display, so a manipulated database row
 * can not inject script either.
 */
class ContentRenderer
{
    private const COMMON_ELEMENTS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'del', 's', 'code', 'pre', 'blockquote', 'ul', 'ol', 'li', 'hr',
        'h3', 'h4', 'h5', 'h6',
    ];

    private const IMPORT_ELEMENTS = ['table', 'thead', 'tbody', 'tr', 'th', 'td', 'u', 'sub', 'sup'];

    private readonly MarkdownConverter $converter;
    private readonly HtmlSanitizerInterface $markdownSanitizer;
    private readonly HtmlSanitizerInterface $htmlSanitizer;

    public function __construct()
    {
        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new AutolinkExtension());
        $environment->addExtension(new StrikethroughExtension());
        $this->converter = new MarkdownConverter($environment);

        $this->markdownSanitizer = new HtmlSanitizer($this->baseConfig(self::COMMON_ELEMENTS));

        $importConfig = $this->baseConfig([...self::COMMON_ELEMENTS, ...self::IMPORT_ELEMENTS])
            ->allowElement('img', ['src', 'alt', 'title', 'width', 'height'])
            ->allowMediaSchemes(['https', 'http'])
            ->allowRelativeMedias(true);
        $this->htmlSanitizer = new HtmlSanitizer($importConfig);
    }

    /**
     * Renders the source text of a new or edited post.
     */
    public function render(string $source, PostFormat $format): string
    {
        if (PostFormat::Markdown === $format) {
            return $this->sanitize($this->converter->convert($source)->getContent(), $format);
        }

        return $this->sanitize($source, $format);
    }

    /**
     * Sanitizes stored HTML before it is shown.
     */
    public function sanitize(string $html, PostFormat $format): string
    {
        return PostFormat::Markdown === $format
            ? $this->markdownSanitizer->sanitize($html)
            : $this->htmlSanitizer->sanitize($html);
    }

    /**
     * @param list<string> $elements
     */
    private function baseConfig(array $elements): HtmlSanitizerConfig
    {
        $config = (new HtmlSanitizerConfig())
            ->allowLinkSchemes(['https', 'http', 'mailto'])
            ->allowRelativeLinks(true)
            ->forceAttribute('a', 'rel', 'ugc nofollow noopener')
            ->withMaxInputLength(500000);

        foreach ($elements as $element) {
            $config = $config->allowElement($element);
        }

        return $config
            ->allowElement('a', ['href', 'title'])
            ->allowAttribute('class', ['code', 'pre']);
    }
}
