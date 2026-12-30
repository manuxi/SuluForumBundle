<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Exception;

use RuntimeException;

/**
 * A member writes too much in a short time.
 */
class RateLimitExceededException extends RuntimeException
{
    public function __construct(private readonly string $translationKey, private readonly int $retryAfter)
    {
        parent::__construct('Forum rate limit exceeded: ' . $translationKey);
    }

    public function getTranslationKey(): string
    {
        return $this->translationKey;
    }

    public function getRetryAfter(): int
    {
        return $this->retryAfter;
    }
}
