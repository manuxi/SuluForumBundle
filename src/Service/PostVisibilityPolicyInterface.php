<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Service;

use Manuxi\SuluForumBundle\Entity\MemberProfile;
use Manuxi\SuluForumBundle\Model\Visibility;

/**
 * Decides whether a new post of a member is shown at once or waits for approval.
 *
 * The default implementation shows everything. Replace the service alias
 * "Manuxi\SuluForumBundle\Service\PostVisibilityPolicyInterface" to hold back posts, for example of new members.
 */
interface PostVisibilityPolicyInterface
{
    public function visibilityForNewPost(MemberProfile $author, bool $firstPostOfTopic): Visibility;
}
