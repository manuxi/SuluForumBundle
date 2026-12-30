<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Manuxi\SuluForumBundle\Model\TopicState;
use Manuxi\SuluForumBundle\Model\TopicType;
use Manuxi\SuluForumBundle\Model\Visibility;
use Manuxi\SuluForumBundle\Repository\TopicRepository;
use Sulu\Component\Security\Authentication\UserInterface;

#[ORM\Entity(repositoryClass: TopicRepository::class)]
#[ORM\Table(name: 'forum_topics')]
#[ORM\Index(name: 'idx_forum_topic_list', columns: ['category_id', 'visibility', 'last_post_at'])]
#[ORM\Index(name: 'idx_forum_topic_subject', columns: ['subject_type', 'subject_id'])]
class Topic
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Category::class)]
    #[ORM\JoinColumn(name: 'category_id', nullable: false, onDelete: 'CASCADE')]
    private Category $category;

    #[ORM\Column(type: 'string', length: 200)]
    private string $title;

    #[ORM\Column(type: 'string', length: 200)]
    private string $slug;

    #[ORM\Column(type: 'string', length: 20, enumType: TopicType::class)]
    private TopicType $type;

    #[ORM\Column(type: 'string', length: 20, enumType: TopicState::class)]
    private TopicState $state = TopicState::Open;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $pinned = false;

    #[ORM\Column(type: 'string', length: 20, enumType: Visibility::class)]
    private Visibility $visibility = Visibility::Visible;

    /** Null for imported topics and removed accounts. */
    #[ORM\ManyToOne(targetEntity: UserInterface::class)]
    #[ORM\JoinColumn(name: 'author_id', nullable: true, onDelete: 'SET NULL')]
    private ?UserInterface $author;

    /** Always set, also for imported topics. Empty after the account was removed. */
    #[ORM\Column(name: 'author_name', type: 'string', length: 100)]
    private string $authorName;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'last_post_at', type: 'datetime_immutable')]
    private DateTimeImmutable $lastPostAt;

    #[ORM\Column(name: 'last_post_author_name', type: 'string', length: 100, nullable: true)]
    private ?string $lastPostAuthorName = null;

    /**
     * Number of visible replies without the first post. Only changed by {@see \Manuxi\SuluForumBundle\Service\CounterUpdater}
     * with atomic SQL, never by setting it on the entity.
     */
    #[ORM\Column(name: 'reply_count', type: 'integer', options: ['default' => 0])]
    private int $replyCount = 0;

    #[ORM\Column(name: 'view_count', type: 'integer', options: ['default' => 0])]
    private int $viewCount = 0;

    #[ORM\ManyToOne(targetEntity: Post::class)]
    #[ORM\JoinColumn(name: 'best_post_id', nullable: true, onDelete: 'SET NULL')]
    private ?Post $bestPost = null;

    /** Optional link to foreign content, for example "article" and its id. */
    #[ORM\Column(name: 'subject_type', type: 'string', length: 60, nullable: true)]
    private ?string $subjectType = null;

    #[ORM\Column(name: 'subject_id', type: 'string', length: 100, nullable: true)]
    private ?string $subjectId = null;

    public function __construct(
        Category $category,
        string $title,
        string $slug,
        TopicType $type,
        ?UserInterface $author,
        string $authorName,
        ?DateTimeImmutable $createdAt = null,
    ) {
        $this->category = $category;
        $this->title = $title;
        $this->slug = $slug;
        $this->type = $type;
        $this->author = $author;
        $this->authorName = $authorName;
        $this->createdAt = $createdAt ?? new DateTimeImmutable();
        $this->lastPostAt = $this->createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCategory(): Category
    {
        return $this->category;
    }

    public function setCategory(Category $category): self
    {
        $this->category = $category;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title, string $slug): self
    {
        $this->title = $title;
        $this->slug = $slug;

        return $this;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getType(): TopicType
    {
        return $this->type;
    }

    public function isQuestion(): bool
    {
        return TopicType::Question === $this->type;
    }

    public function getState(): TopicState
    {
        return $this->state;
    }

    public function setState(TopicState $state): self
    {
        $this->state = $state;

        return $this;
    }

    public function isLocked(): bool
    {
        return TopicState::Locked === $this->state;
    }

    public function isSolved(): bool
    {
        return TopicState::Solved === $this->state;
    }

    public function isPinned(): bool
    {
        return $this->pinned;
    }

    public function setPinned(bool $pinned): self
    {
        $this->pinned = $pinned;

        return $this;
    }

    public function getVisibility(): Visibility
    {
        return $this->visibility;
    }

    public function setVisibility(Visibility $visibility): self
    {
        $this->visibility = $visibility;

        return $this;
    }

    public function getAuthor(): ?UserInterface
    {
        return $this->author;
    }

    public function getAuthorName(): string
    {
        return $this->authorName;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastPostAt(): DateTimeImmutable
    {
        return $this->lastPostAt;
    }

    public function getLastPostAuthorName(): ?string
    {
        return $this->lastPostAuthorName;
    }

    public function getReplyCount(): int
    {
        return $this->replyCount;
    }

    public function getViewCount(): int
    {
        return $this->viewCount;
    }

    public function getBestPost(): ?Post
    {
        return $this->bestPost;
    }

    public function setBestPost(?Post $bestPost): self
    {
        $this->bestPost = $bestPost;

        return $this;
    }

    public function getSubjectType(): ?string
    {
        return $this->subjectType;
    }

    public function getSubjectId(): ?string
    {
        return $this->subjectId;
    }

    public function setSubject(?string $type, ?string $id): self
    {
        $this->subjectType = $type;
        $this->subjectId = $id;

        return $this;
    }
}
