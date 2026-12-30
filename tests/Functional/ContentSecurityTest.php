<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Tests\Functional;

use Manuxi\SuluForumBundle\Entity\Post;
use Manuxi\SuluForumBundle\Entity\Topic;
use Manuxi\SuluForumBundle\Model\PostFormat;
use Manuxi\SuluForumBundle\Model\TopicType;

/**
 * Text from members and from imports can not run script in the page: when it is saved and when it is shown.
 */
class ContentSecurityTest extends ForumKernelTestCase
{
    public function testScriptAndJavascriptLinksPostedByAMemberAreHarmless(): void
    {
        $this->createCategory('general');
        $this->loginAs($this->createMember('writer'));

        $this->submit('/category/general/new', [
            'title' => '<script>alert("title")</script> Title',
            'body' => "Hello <script>alert('body')</script>\n\n[click me](javascript:alert(1)) and <img src=x onerror=alert(2)>\n\n[fine](https://example.org/)",
        ]);
        $this->assertSame(303, $this->code());

        $topic = $this->em->getRepository(Topic::class)->findOneBy([]);
        $this->get('/topic/' . $topic?->getId() . '/' . $topic?->getSlug());
        $this->assertSame(200, $this->code());

        $content = (string) $this->client->getResponse()->getContent();
        $crawler = $this->client->getCrawler();
        $this->assertSame(0, $crawler->filter('.forum-post-body script, .forum-post-body img, .forum-post-body [onerror]')->count());
        $this->assertSame(0, $crawler->filter('h1 script')->count());
        $this->assertStringNotContainsString('<script>alert', $content);
        $this->assertStringNotContainsString('href="javascript', strtolower($content));
        $this->assertStringContainsString('href="https://example.org/"', $content);
        $this->assertStringContainsString('&lt;script&gt;', $content);
    }

    public function testFormsNeedNoInlineStylesOrScriptsForAStrictContentSecurityPolicy(): void
    {
        $this->createCategory('general');
        $this->loginAs($this->createMember('writer'));

        $this->get('/category/general/new');
        $this->assertSame(200, $this->code());
        $content = (string) $this->client->getResponse()->getContent();
        $crawler = $this->client->getCrawler();

        $this->assertSame(0, $crawler->filter('[style]')->count(), 'Inline styles are blocked by a strict CSP.');
        $this->assertSame(0, $crawler->filter('script, style')->count());
        $this->assertStringNotContainsString(' onclick=', $content);
        // The trap field of the spam guard must not depend on CSS: its container carries the hidden attribute.
        $this->assertSame(1, $crawler->filter('div[hidden] input[name=website_url]')->count());
    }

    public function testReplyWithScriptIsHarmless(): void
    {
        $category = $this->createCategory('general');
        $writer = $this->createMember('writer');
        $topic = $this->forumService()->createTopic($category, $writer, 'A question', 'Text');
        $this->loginAs($writer);

        $this->submit('/topic/' . $topic->getId() . '/a-question', ['body' => '<script>alert(1)</script> [x](javascript:alert(1))']);
        $this->assertSame(303, $this->code());

        $this->get('/topic/' . $topic->getId() . '/a-question');
        $this->assertSame(0, $this->client->getCrawler()->filter('.forum-post-body script, .forum-post-body a[href^=javascript]')->count());
    }

    public function testManipulatedStoredHtmlIsCleanedAgainOnDisplay(): void
    {
        $category = $this->createCategory('general');
        $writer = $this->createMember('writer');
        $topic = $this->forumService()->createTopic($category, $writer, 'A question', 'Text');

        // Somebody changed the stored HTML directly in the database.
        $this->em->getConnection()->executeStatement(
            'UPDATE forum_posts SET body_html = ?',
            ['<p>ok</p><script>alert(1)</script><a href="javascript:alert(2)" onclick="x()">link</a><img src="x" onerror="alert(3)">']
        );
        $this->em->clear();

        $this->get('/topic/' . $topic->getId() . '/a-question');
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('<p>ok</p>', $content);
        $this->assertStringNotContainsString('<script>alert(1)', $content);
        $this->assertStringNotContainsString('javascript:', $content);
        $this->assertStringNotContainsString('onclick', $content);
        $this->assertStringNotContainsString('onerror', $content);
    }

    public function testImportedHtmlIsSanitizedOnSavingAndOnDisplay(): void
    {
        $category = $this->createCategory('general');
        $topic = new Topic($category, 'Old topic', 'old-topic', TopicType::Discussion, null, 'Old Writer');
        $this->em->persist($topic);
        $renderer = static::getContainer()->get(\Manuxi\SuluForumBundle\Content\ContentRenderer::class);
        $source = '<p>Old <b>post</b></p><script>alert(1)</script><a href="javascript:alert(2)">x</a>';
        $post = new Post($topic, null, 'Old Writer', $source, PostFormat::Html, $renderer->render($source, PostFormat::Html), true);
        $this->em->persist($post);
        $this->em->flush();

        // Saved clean ...
        $this->assertStringNotContainsString('script', $post->getBodyHtml());
        $this->assertStringNotContainsString('javascript', $post->getBodyHtml());

        // ... and displayed clean, with the name as text.
        $this->get('/topic/' . $topic->getId() . '/old-topic');
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('<b>post</b>', $content);
        $this->assertStringContainsString('Old Writer', $content);
        $this->assertStringNotContainsString('alert(', $content);
    }

    public function testMembersCanNotEditImportedHtmlPosts(): void
    {
        $category = $this->createCategory('general');
        $member = $this->createMember('writer');
        $topic = new Topic($category, 'Old topic', 'old-topic', TopicType::Discussion, $member, 'Writer');
        $this->em->persist($topic);
        $post = new Post($topic, $member, 'Writer', '<p>old</p>', PostFormat::Html, '<p>old</p>', true);
        $this->em->persist($post);
        $this->em->flush();

        $this->loginAs($member);
        $this->get('/post/' . $post->getId() . '/edit');
        $this->assertSame(403, $this->code());
    }
}
