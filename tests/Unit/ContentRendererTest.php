<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Tests\Unit;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Manuxi\SuluForumBundle\Content\ContentRenderer;
use Manuxi\SuluForumBundle\Model\PostFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ContentRendererTest extends TestCase
{
    /** Elements which must never survive, in any format. */
    private const FORBIDDEN_ELEMENTS = ['script', 'iframe', 'object', 'embed', 'svg', 'math', 'style', 'link', 'meta', 'base', 'form', 'input', 'button', 'textarea', 'video', 'audio', 'frame', 'frameset'];

    /**
     * @return iterable<string, array{string}>
     */
    public static function attacks(): iterable
    {
        yield 'script tag' => ['<script>alert(1)</script>'];
        yield 'script with text around' => ["Hello\n\n<script>alert(document.cookie)</script>\n\nworld"];
        yield 'script in upper case' => ['<SCRIPT SRC=//evil.example/x.js></SCRIPT>'];
        yield 'javascript link' => ['[click](javascript:alert(1))'];
        yield 'javascript link mixed case' => ['[click](JaVaScRiPt:alert(1))'];
        yield 'javascript link with entity' => ['[click](&#106;avascript:alert(1))'];
        yield 'javascript link with tab' => ["[click](java\tscript:alert(1))"];
        yield 'javascript link with leading space' => ['[click](<  javascript:alert(1)>)'];
        yield 'data link' => ['[click](data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==)'];
        yield 'vbscript link' => ['[click](vbscript:msgbox(1))'];
        yield 'raw anchor' => ['<a href="javascript:alert(1)">x</a>'];
        yield 'raw anchor unquoted' => ['<a href=javascript:alert(1)>x</a>'];
        yield 'autolink javascript' => ['<javascript:alert(1)>'];
        yield 'image onerror' => ['<img src=x onerror=alert(1)>'];
        yield 'image javascript' => ['![x](javascript:alert(1))'];
        yield 'markdown image' => ['![x](https://tracker.example/pixel.gif)'];
        yield 'svg onload' => ['<svg onload=alert(1)></svg>'];
        yield 'iframe' => ['<iframe src="https://evil.example"></iframe>'];
        yield 'object' => ['<object data="x.swf"></object>'];
        yield 'style attribute' => ['<p style="background:url(javascript:alert(1))">x</p>'];
        yield 'style tag' => ['<style>body{display:none}</style>'];
        yield 'event handler on paragraph' => ['<p onmouseover="alert(1)">x</p>'];
        yield 'form' => ['<form action="https://evil.example"><input name=password><button>Go</button></form>'];
        yield 'meta refresh' => ['<meta http-equiv="refresh" content="0;url=https://evil.example">'];
        yield 'base tag' => ['<base href="https://evil.example/">'];
        yield 'math' => ['<math><mi xlink:href="javascript:alert(1)">x</mi></math>'];
        yield 'broken nesting' => ['<<script>script>alert(1)<</script>/script>'];
        yield 'html comment trick' => ['<!--><script>alert(1)</script>-->'];
        yield 'noscript trick' => ['<noscript><p title="</noscript><img src=x onerror=alert(1)>"></noscript>'];
        yield 'code block with script' => ["```html\n<script>alert(1)</script>\n```"];
    }

    #[DataProvider('attacks')]
    public function testMarkdownIsSafe(string $source): void
    {
        $this->assertSafe((new ContentRenderer())->render($source, PostFormat::Markdown));
    }

    #[DataProvider('attacks')]
    public function testImportedHtmlIsSafe(string $source): void
    {
        $this->assertSafe((new ContentRenderer())->render($source, PostFormat::Html));
    }

    #[DataProvider('attacks')]
    public function testDisplaySanitizingCleansManipulatedStoredHtml(string $source): void
    {
        $renderer = new ContentRenderer();
        $this->assertSafe($renderer->sanitize($source, PostFormat::Markdown));
        $this->assertSafe($renderer->sanitize($source, PostFormat::Html));
    }

    public function testRawHtmlInMarkdownIsShownAsText(): void
    {
        $html = (new ContentRenderer())->render('Use <b>bold</b> and <script>x</script>', PostFormat::Markdown);

        $this->assertStringContainsString('&lt;b&gt;bold&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function testMarkdownFormatting(): void
    {
        $html = (new ContentRenderer())->render("**bold** *italic* `code`\n\n- one\n- two\n\n> quote\n\n~~gone~~", PostFormat::Markdown);

        $this->assertStringContainsString('<strong>bold</strong>', $html);
        $this->assertStringContainsString('<em>italic</em>', $html);
        $this->assertStringContainsString('<code>code</code>', $html);
        $this->assertStringContainsString('<li>one</li>', $html);
        $this->assertStringContainsString('<blockquote>', $html);
        $this->assertStringContainsString('<del>gone</del>', $html);
    }

    public function testLinksAreMarkedAsUserContent(): void
    {
        $html = (new ContentRenderer())->render('[a](https://example.org/x) and https://example.com/y and [m](mailto:me@example.org)', PostFormat::Markdown);

        $this->assertSame(3, substr_count($html, 'rel="ugc nofollow noopener"'));
        $this->assertStringContainsString('href="https://example.org/x"', $html);
        $this->assertStringContainsString('href="https://example.com/y"', $html);
        $this->assertStringNotContainsString('target=', $html);
    }

    public function testImportedHtmlKeepsHarmlessFormattingAndLocalImages(): void
    {
        $html = (new ContentRenderer())->render(
            '<p>Old <b>text</b><br>with a table:</p><table><tr><td>1</td></tr></table><img src="/gfx/upload/a.png" alt="a" onerror="x">',
            PostFormat::Html
        );

        $this->assertStringContainsString('<b>text</b>', $html);
        $this->assertStringContainsString('<td>1</td>', $html);
        $this->assertStringContainsString('src="/gfx/upload/a.png"', $html);
        $this->assertStringNotContainsString('onerror', $html);
    }

    public function testVeryDeepAndVeryLongInputDoesNotBreak(): void
    {
        $renderer = new ContentRenderer();

        $this->assertNotSame('', $renderer->render(str_repeat('> ', 300) . 'deep', PostFormat::Markdown));
        // Absurdly deep HTML is dropped completely instead of being rendered.
        $this->assertSame('', $renderer->render(str_repeat('<div>', 3000) . 'deep', PostFormat::Html));
        $this->assertNotSame('', $renderer->render(str_repeat('word ', 50000), PostFormat::Markdown));
    }

    private function assertSafe(string $html): void
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $this->addToAssertionCount(1);
        $xpath = new DOMXPath($document);
        foreach ($xpath->query('//body//*') ?: [] as $element) {
            \assert($element instanceof DOMElement);
            $this->assertNotContains(strtolower($element->tagName), self::FORBIDDEN_ELEMENTS, 'Forbidden element in: ' . $html);
            foreach ($element->attributes ?? [] as $attribute) {
                $name = strtolower($attribute->name);
                $this->assertStringStartsNotWith('on', $name, 'Event handler in: ' . $html);
                $this->assertNotSame('style', $name, 'Style attribute in: ' . $html);
                if ('href' === $name || 'src' === $name) {
                    $value = strtolower(preg_replace('/[\x00-\x20]+/', '', $attribute->value) ?? '');
                    // Allowed: web and mail addresses, paths on this site (also relative ones). Never another scheme, never "//host".
                    $this->assertMatchesRegularExpression('#^(https?://|mailto:|/(?!/)|\#|[^:/][^:]*$)#', $value, 'Unsafe ' . $name . ' in: ' . $html);
                }
            }
        }
    }
}
