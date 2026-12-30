<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use Manuxi\SuluForumBundle\Entity\MemberProfile;
use Manuxi\SuluForumBundle\Entity\Post;
use Manuxi\SuluForumBundle\Entity\Topic;
use Manuxi\SuluForumBundle\Model\Visibility;

/**
 * Changes the counters with atomic UPDATE statements ("x = x + 1"), never with a value read earlier. Two members
 * answering at the same moment therefore always count correctly, and no table or topic needs to be locked.
 */
class CounterUpdater
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * A visible reply was saved: count it and move the topic to the top of the "latest" list.
     */
    public function replyAdded(Topic $topic, Post $post): void
    {
        $this->entityManager->createQuery(
            'UPDATE ' . Topic::class . ' t SET t.replyCount = t.replyCount + 1, t.lastPostAt = :now, t.lastPostAuthorName = :name WHERE t.id = :id'
        )
            ->setParameter('now', $post->getCreatedAt())
            ->setParameter('name', $post->getAuthorName())
            ->setParameter('id', $topic->getId())
            ->execute();

        $this->entityManager->refresh($topic);
    }

    public function memberPosted(?MemberProfile $profile): void
    {
        if (null === $profile) {
            return;
        }

        $this->entityManager->createQuery(
            'UPDATE ' . MemberProfile::class . ' m SET m.postCount = m.postCount + 1 WHERE m.id = :id'
        )
            ->setParameter('id', $profile->getId())
            ->execute();
    }

    public function viewed(Topic $topic): void
    {
        $this->entityManager->createQuery(
            'UPDATE ' . Topic::class . ' t SET t.viewCount = t.viewCount + 1 WHERE t.id = :id'
        )
            ->setParameter('id', $topic->getId())
            ->execute();
    }

    /**
     * Calculates the reply counter of a topic anew from the posts. For repairs and after moderation changed the
     * visibility of posts.
     */
    public function recount(Topic $topic): void
    {
        $connection = $this->entityManager->getConnection();
        $topics = $this->entityManager->getClassMetadata(Topic::class)->getTableName();
        $posts = $this->entityManager->getClassMetadata(Post::class)->getTableName();

        $connection->executeStatement(
            \sprintf(
                'UPDATE %1$s SET reply_count = (SELECT COUNT(*) FROM %2$s p WHERE p.topic_id = %1$s.id AND p.visibility = ? AND p.is_first = 0) WHERE id = ?',
                $topics,
                $posts
            ),
            [Visibility::Visible->value, $topic->getId()]
        );

        $this->entityManager->refresh($topic);
    }
}
