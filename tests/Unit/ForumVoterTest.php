<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Tests\Unit;

use DateTimeImmutable;
use Manuxi\SuluForumBundle\Entity\Category;
use Manuxi\SuluForumBundle\Entity\MemberProfile;
use Manuxi\SuluForumBundle\Entity\Post;
use Manuxi\SuluForumBundle\Entity\Topic;
use Manuxi\SuluForumBundle\Model\PostFormat;
use Manuxi\SuluForumBundle\Model\TopicState;
use Manuxi\SuluForumBundle\Model\TopicType;
use Manuxi\SuluForumBundle\Model\Visibility;
use Manuxi\SuluForumBundle\Repository\MemberProfileRepository;
use Manuxi\SuluForumBundle\Security\ForumVoter;
use PHPUnit\Framework\TestCase;
use stdClass;
use Sulu\Component\Security\Authentication\UserInterface;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class ForumVoterTest extends TestCase
{
    private const GRANTED = VoterInterface::ACCESS_GRANTED;
    private const DENIED = VoterInterface::ACCESS_DENIED;

    /** @var array<int, MemberProfile> */
    private array $profiles = [];

    /**
     * @param list<string> $roles
     */
    private function user(int $id, array $roles = []): UserInterface
    {
        $user = $this->createStub(UserInterface::class);
        $user->method('getId')->willReturn($id);
        $user->method('getRoles')->willReturn($roles);

        return $user;
    }

    /**
     * @param list<string> $roles
     */
    private function member(int $id, bool $moderator = false, ?DateTimeImmutable $bannedUntil = null, array $roles = [], bool $withProfile = true): TokenInterface
    {
        $user = $this->user($id, $roles);
        if ($withProfile) {
            $profile = new MemberProfile($user, 'Member' . $id);
            $profile->setModerator($moderator);
            if (null !== $bannedUntil) {
                $profile->ban($bannedUntil);
            }
            $this->profiles[$id] = $profile;
        }

        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        return $token;
    }

    private function voter(): ForumVoter
    {
        $repository = $this->createStub(MemberProfileRepository::class);
        $repository->method('findOneByUser')->willReturnCallback(fn (UserInterface $user): ?MemberProfile => $this->profiles[$user->getId()] ?? null);

        return new ForumVoter($repository, 'ROLE_FORUM_MODERATOR');
    }

    private function vote(TokenInterface $token, string $attribute, object $subject): int
    {
        return $this->voter()->vote($token, $subject, [$attribute]);
    }

    private function category(bool $closed = false): Category
    {
        return (new Category('ws', 'de', 'Cat', 'cat'))->setClosed($closed);
    }

    private function topic(?UserInterface $author = null, TopicType $type = TopicType::Question, ?Category $category = null): Topic
    {
        return new Topic($category ?? $this->category(), 'Title', 'title', $type, $author, 'Author');
    }

    private function post(Topic $topic, ?UserInterface $author, PostFormat $format = PostFormat::Markdown): Post
    {
        return new Post($topic, $author, 'Author', 'x', $format, '<p>x</p>');
    }

    public function testAnonymousVisitorsMayDoNothing(): void
    {
        $token = new NullToken();
        $topic = $this->topic($this->user(1));

        $this->assertSame(self::DENIED, $this->vote($token, ForumVoter::TOPIC_CREATE, $this->category()));
        $this->assertSame(self::DENIED, $this->vote($token, ForumVoter::POST_REPLY, $topic));
        $this->assertSame(self::DENIED, $this->vote($token, ForumVoter::POST_EDIT, $this->post($topic, $this->user(1))));
        $this->assertSame(self::DENIED, $this->vote($token, ForumVoter::TOPIC_SOLVE, $topic));
    }

    public function testSignedInUserWithoutProfileMayDoNothing(): void
    {
        $token = $this->member(7, withProfile: false);

        $this->assertSame(self::DENIED, $this->vote($token, ForumVoter::TOPIC_CREATE, $this->category()));
        $this->assertSame(self::DENIED, $this->vote($token, ForumVoter::POST_REPLY, $this->topic()));
    }

    public function testMemberCreatesAndRepliesButNotInClosedOrLockedPlaces(): void
    {
        $token = $this->member(7);

        $this->assertSame(self::GRANTED, $this->vote($token, ForumVoter::TOPIC_CREATE, $this->category()));
        $this->assertSame(self::DENIED, $this->vote($token, ForumVoter::TOPIC_CREATE, $this->category(true)));
        $this->assertSame(self::GRANTED, $this->vote($token, ForumVoter::POST_REPLY, $this->topic()));
        $this->assertSame(self::DENIED, $this->vote($token, ForumVoter::POST_REPLY, $this->topic()->setState(TopicState::Locked)));
        $this->assertSame(self::DENIED, $this->vote($token, ForumVoter::POST_REPLY, $this->topic(null, TopicType::Question, $this->category(true))));
        $this->assertSame(self::DENIED, $this->vote($token, ForumVoter::POST_REPLY, $this->topic()->setVisibility(Visibility::Hidden)));
    }

    public function testModeratorMayWriteInClosedAndLockedPlaces(): void
    {
        $token = $this->member(8, true);

        $this->assertSame(self::GRANTED, $this->vote($token, ForumVoter::TOPIC_CREATE, $this->category(true)));
        $this->assertSame(self::GRANTED, $this->vote($token, ForumVoter::POST_REPLY, $this->topic()->setState(TopicState::Locked)));
    }

    public function testRoleAlsoMakesAModerator(): void
    {
        $token = $this->member(9, false, null, ['ROLE_FORUM_MODERATOR']);

        $this->assertSame(self::GRANTED, $this->vote($token, ForumVoter::POST_EDIT, $this->post($this->topic(), $this->user(1))));
    }

    public function testBannedMemberMayDoNothingUntilTheBanEnds(): void
    {
        $banned = $this->member(7, false, new DateTimeImmutable('+1 day'));
        $this->assertSame(self::DENIED, $this->vote($banned, ForumVoter::TOPIC_CREATE, $this->category()));
        $this->assertSame(self::DENIED, $this->vote($banned, ForumVoter::POST_REPLY, $this->topic()));
        $this->assertSame(self::DENIED, $this->vote($banned, ForumVoter::POST_EDIT, $this->post($this->topic(), $this->user(7))));

        $over = $this->member(7, false, new DateTimeImmutable('-1 minute'));
        $this->assertSame(self::GRANTED, $this->vote($over, ForumVoter::TOPIC_CREATE, $this->category()));
    }

    public function testBannedModeratorIsBannedToo(): void
    {
        $this->assertSame(self::DENIED, $this->vote($this->member(7, true, new DateTimeImmutable('+1 day')), ForumVoter::POST_EDIT, $this->post($this->topic(), $this->user(1))));
    }

    public function testOnlyTheAuthorOrAModeratorEditsAPost(): void
    {
        $post = $this->post($this->topic(), $this->user(1));

        $this->assertSame(self::GRANTED, $this->vote($this->member(1), ForumVoter::POST_EDIT, $post));
        $this->assertSame(self::DENIED, $this->vote($this->member(2), ForumVoter::POST_EDIT, $post));
        $this->assertSame(self::GRANTED, $this->vote($this->member(3, true), ForumVoter::POST_EDIT, $post));
    }

    public function testPostsWithoutAccountBelongToNobody(): void
    {
        $post = $this->post($this->topic(), null);

        $this->assertSame(self::DENIED, $this->vote($this->member(1), ForumVoter::POST_EDIT, $post));
        $this->assertSame(self::GRANTED, $this->vote($this->member(3, true), ForumVoter::POST_EDIT, $post));
    }

    public function testAuthorCanNotEditInLockedTopicsOrNotPublicPostsOrImportedHtml(): void
    {
        $author = $this->member(1);

        $this->assertSame(self::DENIED, $this->vote($author, ForumVoter::POST_EDIT, $this->post($this->topic()->setState(TopicState::Locked), $this->user(1))));
        $this->assertSame(self::DENIED, $this->vote($author, ForumVoter::POST_EDIT, $this->post($this->topic(), $this->user(1))->setVisibility(Visibility::Hidden)));
        $this->assertSame(self::DENIED, $this->vote($author, ForumVoter::POST_EDIT, $this->post($this->topic(), $this->user(1), PostFormat::Html)));
        $this->assertSame(self::DENIED, $this->vote($author, ForumVoter::POST_EDIT, $this->post($this->topic(null, TopicType::Question, $this->category(true)), $this->user(1))));
    }

    public function testSolveOnlyForTheAskerOrAModeratorAndOnlyForQuestions(): void
    {
        $question = $this->topic($this->user(1));
        $discussion = $this->topic($this->user(1), TopicType::Discussion);

        $this->assertSame(self::GRANTED, $this->vote($this->member(1), ForumVoter::TOPIC_SOLVE, $question));
        $this->assertSame(self::DENIED, $this->vote($this->member(2), ForumVoter::TOPIC_SOLVE, $question));
        $this->assertSame(self::GRANTED, $this->vote($this->member(3, true), ForumVoter::TOPIC_SOLVE, $question));
        $this->assertSame(self::DENIED, $this->vote($this->member(1), ForumVoter::TOPIC_SOLVE, $discussion));
        $this->assertSame(self::DENIED, $this->vote($this->member(1), ForumVoter::TOPIC_SOLVE, $this->topic($this->user(1))->setState(TopicState::Locked)));
        $this->assertSame(self::DENIED, $this->vote($this->member(1), ForumVoter::TOPIC_SOLVE, $this->topic(null)));
    }

    public function testVoterAbstainsOnForeignAttributesAndSubjects(): void
    {
        $voter = $this->voter();
        $token = $this->member(1);

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, $this->topic(), ['SOMETHING_ELSE']));
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, $this->category(), [ForumVoter::POST_EDIT]));
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, new stdClass(), [ForumVoter::POST_REPLY]));
    }
}
