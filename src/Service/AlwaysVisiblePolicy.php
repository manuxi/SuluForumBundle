<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Service;

use Manuxi\SuluForumBundle\Entity\MemberProfile;
use Manuxi\SuluForumBundle\Model\Visibility;

class AlwaysVisiblePolicy implements PostVisibilityPolicyInterface
{
    public function visibilityForNewPost(MemberProfile $author, bool $firstPostOfTopic): Visibility
    {
        return Visibility::Visible;
    }
}
