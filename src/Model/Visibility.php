<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Model;

/**
 * Who may see a topic or post. Every public query has to use {@see Visibility::Visible}.
 */
enum Visibility: string
{
    /** Shown to everybody. */
    case Visible = 'visible';

    /** Waiting for approval, not shown publicly. */
    case Pending = 'pending';

    /** Hidden by a moderator, not shown publicly. */
    case Hidden = 'hidden';

    /** Removed, not shown publicly. */
    case Deleted = 'deleted';

    public function isPublic(): bool
    {
        return self::Visible === $this;
    }
}
