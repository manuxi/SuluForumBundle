<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Tests\Functional;

use Manuxi\SuluForumBundle\Entity\MemberProfile;
use Manuxi\SuluForumBundle\Entity\Post;
use Manuxi\SuluForumBundle\Entity\Topic;
use Sulu\Bundle\SecurityBundle\Entity\User;

/**
 * A removed account: its topics and posts stay, shown as "removed member".
 */
class AccountRemovalTest extends ForumKernelTestCase
{
    public function testContributionsOfARemovedAccountStayAndLoseTheirName(): void
    {
        $category = $this->createCategory('general');
        $leaving = $this->createMember('leaving');
        $staying = $this->createMember('staying');
        $topic = $this->forumService()->createTopic($category, $leaving, 'Question of the leaving one', 'Question text');
        $this->forumService()->reply($topic, $staying, 'Answer from staying');
        $this->forumService()->reply($topic, $leaving, 'Follow-up from leaving');
        $topicId = $topic->getId();

        $this->em->remove($this->em->find(User::class, $leaving->getId()));
        $this->em->flush();
        $this->em->clear();

        // Everything is still there, counters included.
        $topic = $this->em->find(Topic::class, $topicId);
        $this->assertNotNull($topic);
        $this->assertNull($topic->getAuthor());
        $this->assertSame('', $topic->getAuthorName());
        $this->assertSame(2, $topic->getReplyCount());
        $this->assertCount(3, $this->em->getRepository(Post::class)->findBy(['topic' => $topic]));
        $this->assertCount(1, $this->em->getRepository(MemberProfile::class)->findAll(), 'the profile of the removed account is gone');

        // The page shows the neutral label and nothing of the old identity.
        $this->get('/topic/' . $topicId . '/question-of-the-leaving-one');
        $this->assertSame(200, $this->code());
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Gelöschtes Mitglied', $content);
        $this->assertStringContainsString('Answer from staying', $content);
        $this->assertStringContainsString('Follow-up from leaving', $content);
        $this->assertStringNotContainsString('Leaving', $content);
        $this->assertStringNotContainsString('leaving@example.org', $content);

        $this->get('/category/general');
        $this->assertStringContainsString('Gelöschtes Mitglied', (string) $this->client->getResponse()->getContent());
    }

    public function testNobodyOwnsThePostsOfARemovedAccount(): void
    {
        $category = $this->createCategory('general');
        $leaving = $this->createMember('leaving');
        $topic = $this->forumService()->createTopic($category, $leaving, 'Question', 'Question text');
        $reply = $this->forumService()->reply($topic, $leaving, 'A reply');
        $replyId = $reply->getId();
        $other = $this->createMember('other');
        $moderator = $this->createMember('moderator', true);

        $this->em->remove($this->em->find(User::class, $leaving->getId()));
        $this->em->flush();

        $this->loginAs($other);
        $this->get('/post/' . $replyId . '/edit');
        $this->assertSame(403, $this->code());

        $this->loginAs($moderator);
        $this->get('/post/' . $replyId . '/edit');
        $this->assertSame(200, $this->code());
    }

    public function testDisplayNameOfARemovedAccountCanBeTakenAgain(): void
    {
        $leaving = $this->createMember('leaving');
        $this->em->remove($this->em->find(User::class, $leaving->getId()));
        $this->em->flush();

        $newcomer = $this->createUser('newcomer');
        $profile = static::getContainer()->get(\Manuxi\SuluForumBundle\Service\ProfileService::class)->save($newcomer, 'Leaving');
        $this->assertSame('Leaving', $profile->getDisplayName());
    }

    public function testImportedPostsWithoutAccountKeepTheirName(): void
    {
        $category = $this->createCategory('general');
        $topic = new Topic($category, 'Imported', 'imported', \Manuxi\SuluForumBundle\Model\TopicType::Discussion, null, 'Old Name');
        $post = new Post($topic, null, 'Old Name', 'text', \Manuxi\SuluForumBundle\Model\PostFormat::Markdown, '<p>text</p>', true);
        $this->em->persist($topic);
        $this->em->persist($post);
        $this->em->flush();

        $this->get('/topic/' . $topic->getId() . '/imported');
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Old Name', $content);
        $this->assertStringNotContainsString('Gelöschtes Mitglied', $content);
    }
}
