<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Model;

/**
 * The only sort orders of the topic list. The value from the URL is mapped to a case, it never reaches the SQL.
 */
enum TopicSort: string
{
    case Latest = 'latest';
    case Newest = 'newest';
    case Replies = 'replies';
    case Views = 'views';

    public static function fromRequest(mixed $value): self
    {
        return \is_string($value) ? (self::tryFrom($value) ?? self::Latest) : self::Latest;
    }

    /**
     * Fixed DQL ordering, pinned topics always first.
     *
     * @return array<string, 'ASC'|'DESC'>
     */
    public function orderBy(): array
    {
        return match ($this) {
            self::Latest => ['t.pinned' => 'DESC', 't.lastPostAt' => 'DESC', 't.id' => 'DESC'],
            self::Newest => ['t.pinned' => 'DESC', 't.createdAt' => 'DESC', 't.id' => 'DESC'],
            self::Replies => ['t.pinned' => 'DESC', 't.replyCount' => 'DESC', 't.id' => 'DESC'],
            self::Views => ['t.pinned' => 'DESC', 't.viewCount' => 'DESC', 't.id' => 'DESC'],
        };
    }
}
