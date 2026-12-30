<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Service;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Manuxi\SuluForumBundle\Content\ContentRenderer;
use Manuxi\SuluForumBundle\Entity\Category;
use Manuxi\SuluForumBundle\Entity\MemberProfile;
use Manuxi\SuluForumBundle\Entity\Post;
use Manuxi\SuluForumBundle\Entity\PostRevision;
use Manuxi\SuluForumBundle\Entity\Topic;
use Manuxi\SuluForumBundle\Exception\ForumValidationException;
use Manuxi\SuluForumBundle\Model\PostFormat;
use Manuxi\SuluForumBundle\Model\TopicState;
use Manuxi\SuluForumBundle\Model\TopicType;
use Manuxi\SuluForumBundle\Model\Visibility;
use Sulu\Component\Security\Authentication\UserInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * All write operations of the forum. The rights (author or moderator, closed category, locked topic) are checked
 * before by the voter; this class validates the data and the limits and keeps the counters correct.
 */
class ForumService
{
    public const TITLE_MIN_LENGTH = 3;
    public const TITLE_MAX_LENGTH = 150;
    public const BODY_MIN_LENGTH = 2;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ContentRenderer $renderer,
        private readonly CounterUpdater $counters,
        private readonly PostLimiter $limiter,
        private readonly ProfileService $profiles,
        private readonly PostVisibilityPolicyInterface $visibilityPolicy,
        private readonly int $maxBodyLength = 20000,
    ) {
    }

    /**
     * @throws ForumValidationException
     * @throws \Manuxi\SuluForumBundle\Exception\RateLimitExceededException
     */
    public function createTopic(
        Category $category,
        UserInterface $user,
        string $title,
        string $body,
        TopicType $type = TopicType::Question,
        ?string $subjectType = null,
        ?string $subjectId = null,
    ): Topic {
        $title = $this->normalizeTitle($title);
        $body = $this->normalizeBody($body);
        $errors = $this->validateTitle($title) + $this->validateBody($body);
        $profile = $this->requireProfile($user);
        if ([] !== $errors) {
            throw new ForumValidationException($errors);
        }

        $this->limiter->assertAllowed($user, true);

        $visibility = $this->visibilityPolicy->visibilityForNewPost($profile, true);
        $now = new DateTimeImmutable();

        $topic = new Topic($category, $title, $this->slugify($title), $type, $user, $profile->getDisplayName(), $now);
        $topic->setVisibility($visibility)->setSubject($subjectType, $subjectId);
        $post = new Post($topic, $user, $profile->getDisplayName(), $body, PostFormat::Markdown, $this->renderer->render($body, PostFormat::Markdown), true, $now);
        $post->setVisibility($visibility);

        $this->entityManager->wrapInTransaction(function () use ($topic, $post): void {
            $this->entityManager->persist($topic);
            $this->entityManager->persist($post);
        });
        $this->counters->memberPosted($profile);

        return $topic;
    }

    /**
     * @throws ForumValidationException
     * @throws \Manuxi\SuluForumBundle\Exception\RateLimitExceededException
     */
    public function reply(Topic $topic, UserInterface $user, string $body): Post
    {
        $body = $this->normalizeBody($body);
        $errors = $this->validateBody($body);
        $profile = $this->requireProfile($user);
        if ([] !== $errors) {
            throw new ForumValidationException($errors);
        }

        $this->limiter->assertAllowed($user, false);

        $post = new Post(
            $topic,
            $user,
            $profile->getDisplayName(),
            $body,
            PostFormat::Markdown,
            $this->renderer->render($body, PostFormat::Markdown)
        );
        $post->setVisibility($this->visibilityPolicy->visibilityForNewPost($profile, false));

        $this->entityManager->wrapInTransaction(function () use ($post): void {
            $this->entityManager->persist($post);
        });

        if (Visibility::Visible === $post->getVisibility()) {
            // Atomic "reply_count + 1": correct even when other members answer at the same moment.
            $this->counters->replyAdded($topic, $post);
        }
        $this->counters->memberPosted($profile);

        return $post;
    }

    /**
     * Saves the new text and keeps the old text as revision. For the first post of a topic the title can change.
     *
     * @throws ForumValidationException
     */
    public function editPost(Post $post, UserInterface $editor, string $body, ?string $title = null): void
    {
        $body = $this->normalizeBody($body);
        $errors = $this->validateBody($body);

        $topic = $post->getTopic();
        $newTitle = null;
        if ($post->isFirst() && null !== $title) {
            $newTitle = $this->normalizeTitle($title);
            $errors += $this->validateTitle($newTitle);
        }
        if ([] !== $errors) {
            throw new ForumValidationException($errors);
        }

        $profile = $this->profiles->find($editor);
        $now = new DateTimeImmutable();

        $this->entityManager->wrapInTransaction(function () use ($post, $editor, $profile, $body, $newTitle, $topic, $now): void {
            $this->entityManager->persist(new PostRevision($post, $editor, $profile?->getDisplayName() ?? '', $now));
            // Only markdown can be written: the stored format of the post (markdown or imported html) is kept.
            $post->edit($body, $this->renderer->render($body, $post->getFormat()), $now);
            if (null !== $newTitle && $newTitle !== $topic->getTitle()) {
                $topic->setTitle($newTitle, $this->slugify($newTitle));
            }
        });
    }

    /**
     * @throws ForumValidationException
     */
    public function markSolved(Topic $topic, Post $best): void
    {
        if (!$topic->isQuestion() || $best->isFirst() || $best->getTopic()->getId() !== $topic->getId() || !$best->getVisibility()->isPublic()) {
            throw new ForumValidationException(['forum.error.solve_invalid' => []]);
        }

        $topic->setBestPost($best)->setState(TopicState::Solved);
        $this->entityManager->flush();
    }

    public function reopen(Topic $topic): void
    {
        if ($topic->isSolved()) {
            $topic->setBestPost(null)->setState(TopicState::Open);
            $this->entityManager->flush();
        }
    }

    public function slugify(string $title): string
    {
        $slug = (new AsciiSlugger('de'))->slug($title)->lower()->truncate(80)->trim('-')->toString();

        return '' === $slug ? 'topic' : $slug;
    }

    private function requireProfile(UserInterface $user): MemberProfile
    {
        $profile = $this->profiles->find($user);
        if (null === $profile) {
            throw new ForumValidationException(['forum.error.profile_missing' => []]);
        }

        return $profile;
    }

    private function normalizeTitle(string $title): string
    {
        // Control characters and line breaks become one space.
        return trim((string) preg_replace('/[\s\x00-\x1F\x7F]+/u', ' ', $title));
    }

    private function normalizeBody(string $body): string
    {
        // One line break style, no control characters (tab and line breaks stay).
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $body = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $body);

        return trim($body);
    }

    /**
     * @return array<string, array<string, scalar>>
     */
    private function validateTitle(string $title): array
    {
        $length = mb_strlen($title);

        return $length < self::TITLE_MIN_LENGTH || $length > self::TITLE_MAX_LENGTH
            ? ['forum.error.title_length' => ['min' => self::TITLE_MIN_LENGTH, 'max' => self::TITLE_MAX_LENGTH]]
            : [];
    }

    /**
     * @return array<string, array<string, scalar>>
     */
    private function validateBody(string $body): array
    {
        $length = mb_strlen($body);

        return $length < self::BODY_MIN_LENGTH || $length > $this->maxBodyLength
            ? ['forum.error.body_length' => ['min' => self::BODY_MIN_LENGTH, 'max' => $this->maxBodyLength]]
            : [];
    }
}
