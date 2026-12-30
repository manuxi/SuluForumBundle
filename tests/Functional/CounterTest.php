<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Tests\Functional;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Manuxi\SuluForumBundle\Entity\MemberProfile;
use Manuxi\SuluForumBundle\Entity\Post;
use Manuxi\SuluForumBundle\Entity\Topic;
use Manuxi\SuluForumBundle\Model\PostFormat;
use Manuxi\SuluForumBundle\Service\CounterUpdater;

/**
 * Answers written at the same moment are all counted: the counter is raised with "x = x + 1" in the database and
 * never written from a value read earlier.
 */
class CounterTest extends ForumKernelTestCase
{
    public function testAnswersFromTwoSessionsWithStaleDataAreAllCounted(): void
    {
        $category = $this->createCategory('general');
        $author = $this->createMember('author');
        $topic = $this->forumService()->createTopic($category, $author, 'Busy topic', 'Text');

        // A second session (own connection, own entity manager) which read the topic before the answers came.
        $connection = DriverManager::getConnection($this->em->getConnection()->getParams());
        $other = new EntityManager($connection, $this->em->getConfiguration());
        $staleTopic = $other->find(Topic::class, $topic->getId());
        $this->assertSame(0, $staleTopic?->getReplyCount());

        $first = $this->forumService()->reply($topic, $author, 'Answer one');
        $this->assertNotNull($first->getId());
        $this->assertSame(1, $topic->getReplyCount());

        // The second session still sees 0 in memory and raises the counter anyway from the real value.
        $post = new Post($staleTopic, null, 'Guest', 'Answer two', PostFormat::Markdown, '<p>Answer two</p>');
        $other->persist($post);
        $other->flush();
        (new CounterUpdater($other))->replyAdded($staleTopic, $post);
        $this->assertSame(2, $staleTopic->getReplyCount());

        $this->assertSame(2, (int) $this->em->getConnection()->fetchOne('SELECT reply_count FROM forum_topics WHERE id = ?', [$topic->getId()]));
    }

    public function testManyAlternatingAnswersAddUp(): void
    {
        $category = $this->createCategory('general');
        $author = $this->createMember('author');
        $topic = $this->forumService()->createTopic($category, $author, 'Busy topic', 'Text');

        $connection = DriverManager::getConnection($this->em->getConnection()->getParams());
        $other = new EntityManager($connection, $this->em->getConfiguration());
        $otherTopic = $other->find(Topic::class, $topic->getId());
        $otherCounters = new CounterUpdater($other);

        for ($i = 0; $i < 10; ++$i) {
            $this->forumService()->reply($topic, $author, 'Answer A' . $i);
            $post = new Post($otherTopic, null, 'Guest', 'Answer B' . $i, PostFormat::Markdown, '<p>b</p>');
            $other->persist($post);
            $other->flush();
            $otherCounters->replyAdded($otherTopic, $post);
        }

        $stored = (int) $this->em->getConnection()->fetchOne('SELECT reply_count FROM forum_topics WHERE id = ?', [$topic->getId()]);
        $this->assertSame(20, $stored);
        $this->assertSame(20, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM forum_posts WHERE is_first = 0'));
    }

    public function testServiceReplyIsCorrectWhenTheTopicInMemoryIsOutdated(): void
    {
        $category = $this->createCategory('general');
        $author = $this->createMember('author');
        $topic = $this->forumService()->createTopic($category, $author, 'Busy topic', 'Text');

        // Others answered in the meantime (directly in the database), the entity in memory still says 0.
        $this->em->getConnection()->executeStatement('UPDATE forum_topics SET reply_count = 5 WHERE id = ?', [$topic->getId()]);
        $this->assertSame(0, $topic->getReplyCount());

        $this->forumService()->reply($topic, $author, 'Answer six');

        $this->assertSame(6, $topic->getReplyCount());
        $this->assertSame(6, (int) $this->em->getConnection()->fetchOne('SELECT reply_count FROM forum_topics WHERE id = ?', [$topic->getId()]));
    }

    public function testMemberPostCounterAndLastPostAreMaintained(): void
    {
        $category = $this->createCategory('general');
        $author = $this->createMember('author');
        $helper = $this->createMember('helper');
        $topic = $this->forumService()->createTopic($category, $author, 'Busy topic', 'Text');
        $this->forumService()->reply($topic, $helper, 'Answer');
        $this->forumService()->reply($topic, $helper, 'Answer 2');

        $profile = $this->em->getRepository(MemberProfile::class)->findOneBy(['user' => $helper]);
        $this->em->refresh($profile);
        $this->assertSame(2, $profile->getPostCount());
        $this->assertSame('Helper', $topic->getLastPostAuthorName());
    }

    public function testRecountRepairsTheCounter(): void
    {
        $category = $this->createCategory('general');
        $author = $this->createMember('author');
        $topic = $this->forumService()->createTopic($category, $author, 'Busy topic', 'Text');
        $this->forumService()->reply($topic, $author, 'One');
        $this->forumService()->reply($topic, $author, 'Two');
        $this->em->getConnection()->executeStatement('UPDATE forum_topics SET reply_count = 99 WHERE id = ?', [$topic->getId()]);

        static::getContainer()->get(CounterUpdater::class)->recount($topic);

        $this->assertSame(2, $topic->getReplyCount());
    }
}
