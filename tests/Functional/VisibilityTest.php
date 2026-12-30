<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Tests\Functional;

use Manuxi\SuluForumBundle\Entity\Category;
use Manuxi\SuluForumBundle\Entity\Post;
use Manuxi\SuluForumBundle\Entity\Topic;
use Manuxi\SuluForumBundle\Model\PostFormat;
use Manuxi\SuluForumBundle\Model\TopicSort;
use Manuxi\SuluForumBundle\Model\TopicType;
use Manuxi\SuluForumBundle\Model\Visibility;
use Manuxi\SuluForumBundle\Repository\PostRepository;
use Manuxi\SuluForumBundle\Repository\TopicRepository;
use Manuxi\SuluForumBundle\Service\CounterUpdater;
use PHPUnit\Framework\Attributes\DataProvider;
use Sulu\Bundle\SecurityBundle\Entity\User;

/**
 * Pending, hidden and deleted content is not visible anywhere on the public website: not in lists, not on the topic
 * page, not in the counters, not by guessing the address.
 */
class VisibilityTest extends ForumKernelTestCase
{
    private Category $category;
    private User $author;
    private Topic $topic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = $this->createCategory('general');
        $this->author = $this->createMember('author');
        $this->topic = $this->forumService()->createTopic($this->category, $this->author, 'Visible topic', 'Visible first post');
    }

    private function addPost(Topic $topic, string $text, Visibility $visibility): Post
    {
        $post = new Post($topic, $this->author, 'Author', $text, PostFormat::Markdown, '<p>' . $text . '</p>');
        $post->setVisibility($visibility);
        $this->em->persist($post);
        $this->em->flush();

        return $post;
    }

    private function addTopic(string $title, Visibility $visibility): Topic
    {
        $topic = new Topic($this->category, $title, strtolower(str_replace(' ', '-', $title)), TopicType::Question, $this->author, 'Author');
        $topic->setVisibility($visibility);
        $this->em->persist($topic);
        $first = new Post($topic, $this->author, 'Author', 'First of ' . $title, PostFormat::Markdown, '<p>First of ' . $title . '</p>', true);
        $first->setVisibility($visibility);
        $this->em->persist($first);
        $this->em->flush();

        return $topic;
    }

    public function testOnlyVisiblePostsAppearOnTheTopicPage(): void
    {
        $this->addPost($this->topic, 'REPLY-VISIBLE', Visibility::Visible);
        $this->addPost($this->topic, 'REPLY-PENDING', Visibility::Pending);
        $this->addPost($this->topic, 'REPLY-HIDDEN', Visibility::Hidden);
        $this->addPost($this->topic, 'REPLY-DELETED', Visibility::Deleted);

        $this->get('/topic/' . $this->topic->getId() . '/visible-topic');
        $this->assertSame(200, $this->code());
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('REPLY-VISIBLE', $content);
        foreach (['REPLY-PENDING', 'REPLY-HIDDEN', 'REPLY-DELETED'] as $secret) {
            $this->assertStringNotContainsString($secret, $content);
        }
        $this->assertSame(2, $this->client->getCrawler()->filter('article.forum-post')->count());
    }

    /**
     * @return iterable<string, array{Visibility}>
     */
    public static function nonPublicVisibilities(): iterable
    {
        yield 'pending' => [Visibility::Pending];
        yield 'hidden' => [Visibility::Hidden];
        yield 'deleted' => [Visibility::Deleted];
    }

    #[DataProvider('nonPublicVisibilities')]
    public function testTopicWhichIsNotVisibleIsNowhereToBeFound(Visibility $visibility): void
    {
        $topic = $this->addTopic('Secret topic', $visibility);

        $this->get('/topic/' . $topic->getId() . '/secret-topic');
        $this->assertSame(404, $this->code());

        $this->get('/category/general');
        $this->assertStringNotContainsString('Secret topic', (string) $this->client->getResponse()->getContent());

        $this->get('/');
        $this->assertStringNotContainsString('Secret topic', (string) $this->client->getResponse()->getContent());

        // No way in through the write routes either, also not for the author.
        $this->loginAs($this->author);
        $this->client->request('POST', 'http://sulu.lo/forum/topic/' . $topic->getId() . '/reply', ['body' => 'Hello', '_token' => 'x']);
        $this->assertSame(404, $this->code());
        $first = $this->em->getRepository(Post::class)->findOneBy(['topic' => $topic, 'first' => true]);
        $this->get('/post/' . $first?->getId() . '/edit');
        $this->assertSame(404, $this->code());
    }

    #[DataProvider('nonPublicVisibilities')]
    public function testPostWhichIsNotVisibleCanNotBeEditedOrPickedAsSolution(Visibility $visibility): void
    {
        $post = $this->addPost($this->topic, 'NOT-PUBLIC', $visibility);

        $this->loginAs($this->author);
        $this->get('/post/' . $post->getId() . '/edit');
        $this->assertSame(404, $this->code());

        $crawler = $this->get('/topic/' . $this->topic->getId() . '/visible-topic');
        $token = $crawler->filter('form[action$="/reply"] input[name=_token]')->attr('value');
        $this->client->request('POST', 'http://sulu.lo/forum/topic/' . $this->topic->getId() . '/solve', ['post' => (string) $post->getId(), '_token' => $token]);
        $this->assertContains($this->code(), [403, 404]);

        $this->assertNull(static::getContainer()->get(PostRepository::class)->findPublic((int) $post->getId()));
    }

    public function testCountersAndListsIgnoreNonVisibleContent(): void
    {
        $this->addTopic('Pending topic', Visibility::Pending);
        $this->addTopic('Hidden topic', Visibility::Hidden);
        $visibleReply = $this->forumService()->reply($this->topic, $this->author, 'A real reply');
        $this->addPost($this->topic, 'REPLY-PENDING', Visibility::Pending);
        $this->addPost($this->topic, 'REPLY-HIDDEN', Visibility::Hidden);

        // After moderation changed visibilities the counter is calculated from the posts.
        static::getContainer()->get(CounterUpdater::class)->recount($this->topic);
        $this->assertSame(1, $this->topic->getReplyCount());
        $this->assertNotNull($visibleReply->getId());

        $repository = static::getContainer()->get(TopicRepository::class);
        $page = $repository->paginatePublicByCategory($this->category, TopicSort::Latest, 1, 20);
        $this->assertSame(1, $page->total);
        $this->assertCount(1, $page->items);

        $posts = static::getContainer()->get(PostRepository::class)->paginatePublicByTopic($this->topic, 1, 20);
        $this->assertSame(2, $posts->total);

        $this->get('/');
        $cells = $this->client->getCrawler()->filter('table.forum-categories tbody tr td');
        $this->assertSame('1', trim($cells->eq(0)->text()), 'topics in the category list');
        $this->assertSame('2', trim($cells->eq(1)->text()), 'posts in the category list: first post and the visible reply');
    }

    public function testSubjectLookupOnlyReturnsVisibleTopics(): void
    {
        $visible = $this->forumService()->createTopic($this->category, $this->author, 'Discussion of article', 'Text', TopicType::Discussion, 'article', '42');
        $hidden = $this->addTopic('Hidden discussion', Visibility::Hidden);
        $hidden->setSubject('article', '42');
        $this->em->flush();

        $found = static::getContainer()->get(TopicRepository::class)->findPublicBySubject('article', '42');
        $this->assertCount(1, $found);
        $this->assertSame($visible->getId(), $found[0]->getId());
        $this->assertSame([], static::getContainer()->get(TopicRepository::class)->findPublicBySubject('article', '43'));
    }
}
