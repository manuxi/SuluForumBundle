<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Tests\Functional;

use DateTimeImmutable;
use InvalidArgumentException;
use Manuxi\SuluForumBundle\Entity\Category;
use Manuxi\SuluForumBundle\Entity\Post;
use Manuxi\SuluForumBundle\Entity\Topic;
use Manuxi\SuluForumBundle\Model\PostFormat;
use Manuxi\SuluForumBundle\Model\TopicType;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Sort orders come from a fixed list, page numbers are clamped: nothing from the address reaches the SQL.
 */
class ListingTest extends ForumKernelTestCase
{
    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = $this->createCategory('general');
    }

    /**
     * @return list<string> titles in the order of the page
     */
    private function titles(): array
    {
        return $this->client->getCrawler()->filter('table.forum-topics tbody tr th a')->each(static fn ($a): string => $a->text());
    }

    private function createTopics(int $count): void
    {
        $author = $this->createMember('author');
        for ($i = 1; $i <= $count; ++$i) {
            $created = new DateTimeImmutable('2026-01-01 12:00:00 +' . $i . ' minutes');
            $topic = new Topic($this->category, \sprintf('Topic %02d', $i), \sprintf('topic-%02d', $i), TopicType::Question, $author, 'Author', $created);
            $this->em->persist($topic);
            $this->em->persist(new Post($topic, $author, 'Author', 'x', PostFormat::Markdown, '<p>x</p>', true, $created));
        }
        $this->em->flush();
    }

    public function testSortOrdersAreFixed(): void
    {
        $this->createTopics(3);
        $connection = $this->em->getConnection();
        $connection->executeStatement("UPDATE forum_topics SET reply_count = 9, view_count = 1, last_post_at = '2026-03-01 00:00:00' WHERE title = 'Topic 01'");
        $connection->executeStatement("UPDATE forum_topics SET reply_count = 1, view_count = 50, last_post_at = '2026-02-01 00:00:00' WHERE title = 'Topic 02'");
        $connection->executeStatement("UPDATE forum_topics SET reply_count = 5, view_count = 10, last_post_at = '2026-01-15 00:00:00' WHERE title = 'Topic 03'");

        $this->get('/category/general?sort=latest');
        $this->assertSame(['Topic 01', 'Topic 02', 'Topic 03'], $this->titles());
        $this->get('/category/general?sort=newest');
        $this->assertSame(['Topic 03', 'Topic 02', 'Topic 01'], $this->titles());
        $this->get('/category/general?sort=replies');
        $this->assertSame(['Topic 01', 'Topic 03', 'Topic 02'], $this->titles());
        $this->get('/category/general?sort=views');
        $this->assertSame(['Topic 02', 'Topic 03', 'Topic 01'], $this->titles());
    }

    public function testPinnedTopicsComeFirstInEverySortOrder(): void
    {
        $this->createTopics(3);
        $this->em->getConnection()->executeStatement("UPDATE forum_topics SET pinned = 1 WHERE title = 'Topic 01'");

        foreach (['latest', 'newest', 'replies', 'views'] as $sort) {
            $this->get('/category/general?sort=' . $sort);
            $this->assertSame('Topic 01', $this->titles()[0], $sort);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function evilSortValues(): iterable
    {
        yield 'sql injection' => ['latest; DROP TABLE forum_topics; --'];
        yield 'order by subselect' => ['(SELECT 1 FROM forum_posts)'];
        yield 'column name' => ['t.id'];
        yield 'raw column' => ['view_count DESC, id'];
        yield 'quote' => ["' OR 1=1 --"];
        yield 'unknown word' => ['random'];
        yield 'case' => ['LATEST'];
        yield 'empty' => [''];
    }

    #[DataProvider('evilSortValues')]
    public function testUnknownSortValuesFallBackToTheDefault(string $sort): void
    {
        $this->createTopics(3);

        $this->get('/category/general?sort=' . rawurlencode($sort));
        $this->assertSame(200, $this->code());
        $this->assertSame(['Topic 03', 'Topic 02', 'Topic 01'], $this->titles(), 'default order is "latest": equal last post times, newest id first');
        $this->assertSame(3, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM forum_topics'));
    }

    public function testSortAndPageGivenAsArrayAreABadRequest(): void
    {
        $this->createTopics(2);

        $this->client->request('GET', 'http://sulu.lo/forum/category/general?sort[]=views&sort[x]=1');
        $this->assertSame(400, $this->code());
        $this->client->request('GET', 'http://sulu.lo/forum/category/general?page[]=2');
        $this->assertSame(400, $this->code());
    }

    public function testPagination(): void
    {
        $this->createTopics(25);

        $this->get('/category/general?sort=newest');
        $this->assertCount(20, $this->titles());
        $this->assertSame('Topic 25', $this->titles()[0]);
        $this->assertSame(1, $this->client->getCrawler()->filter('a[rel=next]')->count());
        $this->assertStringContainsString('sort=newest', (string) $this->client->getCrawler()->filter('a[rel=next]')->attr('href'));

        $this->get('/category/general?sort=newest&page=2');
        $this->assertCount(5, $this->titles());
        $this->assertSame('Topic 05', $this->titles()[0]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function oddPageValues(): iterable
    {
        yield 'zero' => ['0'];
        yield 'negative' => ['-5'];
        yield 'text' => ['abc'];
        yield 'huge' => ['99999999999999999999'];
        yield 'float' => ['1.5e3'];
        yield 'sql' => ['1 OR 1=1'];
        yield 'empty' => [''];
    }

    #[DataProvider('oddPageValues')]
    public function testOddPageNumbersAreHarmless(string $page): void
    {
        $this->createTopics(25);

        $this->get('/category/general?page=' . rawurlencode($page));
        $this->assertSame(200, $this->code());
        $this->assertNotEmpty($this->titles());
    }

    public function testPageBeyondTheEndShowsTheLastPage(): void
    {
        $this->createTopics(25);

        $this->get('/category/general?sort=newest&page=500');
        $this->assertSame(200, $this->code());
        $this->assertCount(5, $this->titles());
    }

    public function testUnknownCategoryAndOddSlugs(): void
    {
        foreach (['/category/nope', '/category/UPPER', '/category/a%27b', '/category/-x'] as $path) {
            $this->get($path);
            $this->assertSame(404, $this->code(), $path);
        }
        $this->get('/topic/99999/x');
        $this->assertSame(404, $this->code());
        $this->get('/topic/abc/x');
        $this->assertSame(404, $this->code());
    }

    public function testPostsOfALongTopicArePaged(): void
    {
        $author = $this->createMember('author');
        $topic = $this->forumService()->createTopic($this->category, $author, 'Long topic', 'First');
        for ($i = 1; $i <= 24; ++$i) {
            $this->forumService()->reply($topic, $author, 'Reply number ' . $i);
        }

        $this->get('/topic/' . $topic->getId() . '/long-topic');
        $this->assertSame(20, $this->client->getCrawler()->filter('article.forum-post')->count());

        $this->get('/topic/' . $topic->getId() . '/long-topic?page=last');
        $this->assertSame(5, $this->client->getCrawler()->filter('article.forum-post')->count());
        $this->assertStringContainsString('Reply number 24', (string) $this->client->getResponse()->getContent());
    }

    public function testCategoriesAreScopedToWebspaceAndLanguage(): void
    {
        $foreign = new Category('other-webspace', 'de', 'Foreign', 'foreign');
        $english = new Category('sulu-io', 'en', 'English only', 'english');
        $this->em->persist($foreign);
        $this->em->persist($english);
        $this->em->flush();

        $this->get('/');
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('General', $content);
        $this->assertStringNotContainsString('Foreign', $content);
        $this->assertStringNotContainsString('English only', $content);

        $this->get('/category/foreign');
        $this->assertSame(404, $this->code());
    }

    public function testSubcategoriesAreListedAndLimitedToTwoLevels(): void
    {
        $child = (new Category('sulu-io', 'de', 'Child', 'child'))->setParent($this->category);
        $this->em->persist($child);
        $this->em->flush();

        $this->get('/');
        $this->assertStringContainsString('/forum/category/child', (string) $this->client->getResponse()->getContent());
        $this->get('/category/child');
        $this->assertSame(200, $this->code());
        $this->assertStringContainsString('General', (string) $this->client->getResponse()->getContent());

        $this->expectException(InvalidArgumentException::class);
        (new Category('sulu-io', 'de', 'Grandchild', 'grandchild'))->setParent($child);
    }
}
