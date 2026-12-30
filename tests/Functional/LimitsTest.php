<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Tests\Functional;

use Manuxi\SuluForumBundle\Content\ContentRenderer;
use Manuxi\SuluForumBundle\Entity\Post;
use Manuxi\SuluForumBundle\Exception\ForumValidationException;
use Manuxi\SuluForumBundle\Exception\RateLimitExceededException;
use Manuxi\SuluForumBundle\Model\TopicType;
use Manuxi\SuluForumBundle\Repository\PostRepository;
use Manuxi\SuluForumBundle\Service\AlwaysVisiblePolicy;
use Manuxi\SuluForumBundle\Service\CounterUpdater;
use Manuxi\SuluForumBundle\Service\ForumService;
use Manuxi\SuluForumBundle\Service\PostLimiter;
use Manuxi\SuluForumBundle\Service\ProfileService;

/**
 * Limits against mass posting and size limits.
 */
class LimitsTest extends ForumKernelTestCase
{
    private function serviceWithLimits(int $minSeconds, int $perHour, int $topicsPerDay, int $maxBody = 20000): ForumService
    {
        $container = static::getContainer();

        return new ForumService(
            $this->em,
            $container->get(ContentRenderer::class),
            $container->get(CounterUpdater::class),
            new PostLimiter($container->get(PostRepository::class), $minSeconds, $perHour, $topicsPerDay),
            $container->get(ProfileService::class),
            new AlwaysVisiblePolicy(),
            $maxBody,
        );
    }

    public function testPostsPerHourAreLimited(): void
    {
        $category = $this->createCategory('general');
        $member = $this->createMember('flooder');
        $service = $this->serviceWithLimits(0, 3, 0);
        $topic = $service->createTopic($category, $member, 'A topic', 'First post');
        $service->reply($topic, $member, 'Two');
        $service->reply($topic, $member, 'Three');

        try {
            $service->reply($topic, $member, 'Four');
            $this->fail('The fourth post within an hour must be refused.');
        } catch (RateLimitExceededException $exception) {
            $this->assertSame('forum.error.too_many_posts', $exception->getTranslationKey());
        }

        $this->assertSame(3, $this->em->getRepository(Post::class)->count([]));
        $this->assertSame(2, $topic->getReplyCount());
    }

    public function testOldPostsDoNotCountAgainstTheHourlyLimit(): void
    {
        $category = $this->createCategory('general');
        $member = $this->createMember('flooder');
        $service = $this->serviceWithLimits(0, 2, 0);
        $topic = $service->createTopic($category, $member, 'A topic', 'First post');
        $service->reply($topic, $member, 'Two');
        $this->em->getConnection()->executeStatement("UPDATE forum_posts SET created_at = '2020-01-01 00:00:00'");
        $this->em->clear();

        $topic = $this->em->find(\Manuxi\SuluForumBundle\Entity\Topic::class, $topic->getId());
        $reply = $service->reply($topic, $this->em->find(\Sulu\Bundle\SecurityBundle\Entity\User::class, $member->getId()), 'Three');
        $this->assertNotNull($reply->getId());
    }

    public function testMinimumSecondsBetweenPosts(): void
    {
        $category = $this->createCategory('general');
        $member = $this->createMember('hasty');
        $service = $this->serviceWithLimits(30, 0, 0);
        $topic = $service->createTopic($category, $member, 'A topic', 'First post');

        $this->expectException(RateLimitExceededException::class);
        $service->reply($topic, $member, 'Too soon');
    }

    public function testNewTopicsPerDayAreLimited(): void
    {
        $category = $this->createCategory('general');
        $member = $this->createMember('flooder');
        $service = $this->serviceWithLimits(0, 0, 2);
        $service->createTopic($category, $member, 'Topic one', 'Text');
        $service->createTopic($category, $member, 'Topic two', 'Text');

        // Replies are fine, a third topic is not.
        $service->reply($this->em->getRepository(\Manuxi\SuluForumBundle\Entity\Topic::class)->findOneBy([]), $member, 'A reply');
        $this->expectException(RateLimitExceededException::class);
        $service->createTopic($category, $member, 'Topic three', 'Text');
    }

    public function testLimitsApplyPerAccount(): void
    {
        $category = $this->createCategory('general');
        $first = $this->createMember('first');
        $second = $this->createMember('second');
        $service = $this->serviceWithLimits(60, 0, 0);

        $service->createTopic($category, $first, 'Topic one', 'Text');
        $topic = $service->createTopic($category, $second, 'Topic two', 'Text');
        $this->assertNotNull($topic->getId());
    }

    public function testLimitsThroughTheWebsite(): void
    {
        $category = $this->createCategory('general');
        $member = $this->createMember('flooder');
        $topic = $this->serviceWithLimits(0, 0, 0)->createTopic($category, $member, 'A topic', 'Text');
        $this->em->clear();

        $limited = $this->serviceWithLimits(300, 0, 0);
        static::getContainer()->set(ForumService::class, $limited);
        $this->loginAs($member);
        $this->submit('/topic/' . $topic->getId() . '/a-topic', ['body' => 'Immediately again']);

        $this->assertSame(422, $this->code());
        $this->assertSame(1, $this->em->getRepository(Post::class)->count([]));
    }

    public function testSizeLimits(): void
    {
        $category = $this->createCategory('general');
        $member = $this->createMember('writer');
        $service = $this->serviceWithLimits(0, 0, 0, 100);

        foreach ([['ab', 'Text'], [str_repeat('t', 151), 'Text'], ['A fine title', 'x'], ['A fine title', str_repeat('x', 101)], ['A fine title', "   \n  "]] as [$title, $body]) {
            try {
                $service->createTopic($category, $member, $title, $body);
                $this->fail('Should be refused: ' . substr($title, 0, 10) . ' / ' . \strlen($body));
            } catch (ForumValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(0, $this->em->getRepository(Post::class)->count([]));
    }

    public function testControlCharactersAreRemovedFromTheText(): void
    {
        $category = $this->createCategory('general');
        $member = $this->createMember('writer');
        $topic = $this->serviceWithLimits(0, 0, 0)->createTopic($category, $member, "A\x00 title\r\n with break", "Hello\x00\x07 world\r\nnext line");

        $this->assertSame('A title with break', $topic->getTitle());
        $post = $this->em->getRepository(Post::class)->findOneBy(['topic' => $topic]);
        $this->assertSame("Hello world\nnext line", $post?->getBody());
    }

    public function testWritingNeedsAProfile(): void
    {
        $category = $this->createCategory('general');
        $user = $this->createUser('without-profile');

        $this->expectException(ForumValidationException::class);
        $this->serviceWithLimits(0, 0, 0)->createTopic($category, $user, 'A topic', 'Text');
    }

    public function testTopicTypeIsStored(): void
    {
        $category = $this->createCategory('general');
        $member = $this->createMember('writer');
        $topic = $this->serviceWithLimits(0, 0, 0)->createTopic($category, $member, 'Just chatting', 'Text', TopicType::Discussion);

        $this->assertFalse($topic->isQuestion());
    }
}
