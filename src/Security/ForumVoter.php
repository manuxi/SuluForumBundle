<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Security;

use Manuxi\SuluForumBundle\Entity\Category;
use Manuxi\SuluForumBundle\Entity\MemberProfile;
use Manuxi\SuluForumBundle\Entity\Post;
use Manuxi\SuluForumBundle\Entity\Topic;
use Manuxi\SuluForumBundle\Model\PostFormat;
use Manuxi\SuluForumBundle\Repository\MemberProfileRepository;
use Sulu\Component\Security\Authentication\UserInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * The only place that decides who may do what in the forum. Every change on the website asks this voter first.
 *
 * - Anybody may read what is visible.
 * - Writing needs a signed-in Sulu user with a forum profile who is not banned.
 * - Changing a post: its author or a moderator. Imported HTML posts only by a moderator.
 * - Marking a question as solved: the author of the question or a moderator.
 * - Closed categories and locked topics only take new content from moderators.
 *
 * A moderator is a member profile with the moderator flag or a user with the configured role.
 *
 * @extends Voter<string, Category|Topic|Post>
 */
class ForumVoter extends Voter
{
    public const TOPIC_CREATE = 'sulu_forum.topic.create';
    public const POST_REPLY = 'sulu_forum.post.reply';
    public const POST_EDIT = 'sulu_forum.post.edit';
    public const TOPIC_SOLVE = 'sulu_forum.topic.solve';

    public function __construct(
        private readonly MemberProfileRepository $profiles,
        private readonly string $moderatorRole = 'ROLE_FORUM_MODERATOR',
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return match ($attribute) {
            self::TOPIC_CREATE => $subject instanceof Category,
            self::POST_REPLY, self::TOPIC_SOLVE => $subject instanceof Topic,
            self::POST_EDIT => $subject instanceof Post,
            default => false,
        };
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof UserInterface) {
            return false;
        }

        $profile = $this->profiles->findOneByUser($user);
        if (null === $profile || $profile->isBanned()) {
            return false;
        }

        $moderator = $this->isModerator($profile, $user);

        return match (true) {
            self::TOPIC_CREATE === $attribute && $subject instanceof Category => $moderator || !$subject->isClosed(),
            self::POST_REPLY === $attribute && $subject instanceof Topic => $this->canReply($subject, $moderator),
            self::POST_EDIT === $attribute && $subject instanceof Post => $this->canEdit($subject, $user, $moderator),
            self::TOPIC_SOLVE === $attribute && $subject instanceof Topic => $this->canSolve($subject, $user, $moderator),
            default => false,
        };
    }

    private function canReply(Topic $topic, bool $moderator): bool
    {
        if ($moderator) {
            return true;
        }

        return $topic->getVisibility()->isPublic() && !$topic->isLocked() && !$topic->getCategory()->isClosed();
    }

    private function canEdit(Post $post, UserInterface $user, bool $moderator): bool
    {
        if ($moderator) {
            return true;
        }

        $author = $post->getAuthor();
        if (null === $author || $author->getId() !== $user->getId()) {
            return false;
        }

        // Imported HTML is not edited by members, they only write Markdown.
        if (PostFormat::Markdown !== $post->getFormat()) {
            return false;
        }

        $topic = $post->getTopic();

        return $post->getVisibility()->isPublic() && !$topic->isLocked() && !$topic->getCategory()->isClosed();
    }

    private function canSolve(Topic $topic, UserInterface $user, bool $moderator): bool
    {
        if (!$topic->isQuestion() || $topic->isLocked()) {
            return false;
        }

        $author = $topic->getAuthor();

        return $moderator || (null !== $author && $author->getId() === $user->getId());
    }

    private function isModerator(MemberProfile $profile, UserInterface $user): bool
    {
        return $profile->isModerator() || \in_array($this->moderatorRole, $user->getRoles(), true);
    }
}
