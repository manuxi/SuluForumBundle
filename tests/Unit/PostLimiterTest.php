<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Tests\Unit;

use DateTimeImmutable;
use Manuxi\SuluForumBundle\Exception\RateLimitExceededException;
use Manuxi\SuluForumBundle\Repository\PostRepository;
use Manuxi\SuluForumBundle\Service\PostLimiter;
use PHPUnit\Framework\TestCase;
use Sulu\Component\Security\Authentication\UserInterface;

class PostLimiterTest extends TestCase
{
    private function limiter(int $min, int $hour, int $day, ?DateTimeImmutable $latest, int $inHour, int $topicsInDay): PostLimiter
    {
        $posts = $this->createStub(PostRepository::class);
        $posts->method('findLatestCreatedAtByAuthor')->willReturn($latest);
        $posts->method('countByAuthorSince')->willReturn($inHour);
        $posts->method('countTopicsByAuthorSince')->willReturn($topicsInDay);

        return new PostLimiter($posts, $min, $hour, $day);
    }

    public function testAllowsNormalUse(): void
    {
        $now = new DateTimeImmutable('2026-06-01 12:00:00');
        $limiter = $this->limiter(10, 30, 10, $now->modify('-60 seconds'), 5, 1);

        $limiter->assertAllowed($this->createStub(UserInterface::class), true, $now);
        $this->addToAssertionCount(1);
    }

    public function testTooFast(): void
    {
        $now = new DateTimeImmutable('2026-06-01 12:00:00');
        $limiter = $this->limiter(10, 30, 10, $now->modify('-3 seconds'), 0, 0);

        try {
            $limiter->assertAllowed($this->createStub(UserInterface::class), false, $now);
            $this->fail('expected exception');
        } catch (RateLimitExceededException $exception) {
            $this->assertSame('forum.error.too_fast', $exception->getTranslationKey());
            $this->assertSame(7, $exception->getRetryAfter());
        }
    }

    public function testHourlyLimit(): void
    {
        $this->expectException(RateLimitExceededException::class);
        $this->limiter(0, 30, 10, null, 30, 0)->assertAllowed($this->createStub(UserInterface::class), false);
    }

    public function testTopicLimitOnlyCountsForNewTopics(): void
    {
        $limiter = $this->limiter(0, 0, 10, null, 0, 10);

        $limiter->assertAllowed($this->createStub(UserInterface::class), false);
        $this->expectException(RateLimitExceededException::class);
        $limiter->assertAllowed($this->createStub(UserInterface::class), true);
    }

    public function testZeroSwitchesLimitsOff(): void
    {
        $limiter = $this->limiter(0, 0, 0, new DateTimeImmutable(), 1000, 1000);

        $limiter->assertAllowed($this->createStub(UserInterface::class), true);
        $this->addToAssertionCount(1);
    }
}
