<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Service;

use DateTimeImmutable;
use Manuxi\SuluForumBundle\Exception\RateLimitExceededException;
use Manuxi\SuluForumBundle\Repository\PostRepository;
use Sulu\Component\Security\Authentication\UserInterface;

/**
 * Limits against mass posting, per account. The numbers come from the bundle configuration.
 */
class PostLimiter
{
    public function __construct(
        private readonly PostRepository $posts,
        private readonly int $minSecondsBetweenPosts,
        private readonly int $postsPerHour,
        private readonly int $topicsPerDay,
    ) {
    }

    /**
     * @throws RateLimitExceededException
     */
    public function assertAllowed(UserInterface $user, bool $newTopic, ?DateTimeImmutable $now = null): void
    {
        $now ??= new DateTimeImmutable();

        if ($this->minSecondsBetweenPosts > 0) {
            $latest = $this->posts->findLatestCreatedAtByAuthor($user);
            if (null !== $latest) {
                $wait = $this->minSecondsBetweenPosts - ($now->getTimestamp() - $latest->getTimestamp());
                if ($wait > 0) {
                    throw new RateLimitExceededException('forum.error.too_fast', $wait);
                }
            }
        }

        if ($this->postsPerHour > 0 && $this->posts->countByAuthorSince($user, $now->modify('-1 hour')) >= $this->postsPerHour) {
            throw new RateLimitExceededException('forum.error.too_many_posts', 3600);
        }

        if ($newTopic && $this->topicsPerDay > 0 && $this->posts->countTopicsByAuthorSince($user, $now->modify('-1 day')) >= $this->topicsPerDay) {
            throw new RateLimitExceededException('forum.error.too_many_topics', 86400);
        }
    }
}
