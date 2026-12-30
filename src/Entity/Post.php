<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Manuxi\SuluForumBundle\Model\PostFormat;
use Manuxi\SuluForumBundle\Model\Visibility;
use Manuxi\SuluForumBundle\Repository\PostRepository;
use Sulu\Component\Security\Authentication\UserInterface;

#[ORM\Entity(repositoryClass: PostRepository::class)]
#[ORM\Table(name: 'forum_posts')]
#[ORM\Index(name: 'idx_forum_post_topic', columns: ['topic_id', 'visibility', 'created_at'])]
#[ORM\Index(name: 'idx_forum_post_author', columns: ['author_id', 'created_at'])]
class Post
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Topic::class)]
    #[ORM\JoinColumn(name: 'topic_id', nullable: false, onDelete: 'CASCADE')]
    private Topic $topic;

    /** Null for imported posts and removed accounts. */
    #[ORM\ManyToOne(targetEntity: UserInterface::class)]
    #[ORM\JoinColumn(name: 'author_id', nullable: true, onDelete: 'SET NULL')]
    private ?UserInterface $author;

    /** Always set, also for imported posts. Empty after the account was removed. */
    #[ORM\Column(name: 'author_name', type: 'string', length: 100)]
    private string $authorName;

    /** Source text as written (Markdown) or imported (HTML). */
    #[ORM\Column(type: 'text', length: 16777215)]
    private string $body;

    #[ORM\Column(type: 'string', length: 20, enumType: PostFormat::class)]
    private PostFormat $format;

    /** Rendered and sanitized HTML. Sanitized again on display. */
    #[ORM\Column(name: 'body_html', type: 'text', length: 16777215)]
    private string $bodyHtml;

    #[ORM\Column(type: 'string', length: 20, enumType: Visibility::class)]
    private Visibility $visibility = Visibility::Visible;

    #[ORM\Column(name: 'is_first', type: 'boolean', options: ['default' => false])]
    private bool $first = false;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'edited_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $editedAt = null;

    public function __construct(
        Topic $topic,
        ?UserInterface $author,
        string $authorName,
        string $body,
        PostFormat $format,
        string $bodyHtml,
        bool $first = false,
        ?DateTimeImmutable $createdAt = null,
    ) {
        $this->topic = $topic;
        $this->author = $author;
        $this->authorName = $authorName;
        $this->body = $body;
        $this->format = $format;
        $this->bodyHtml = $bodyHtml;
        $this->first = $first;
        $this->createdAt = $createdAt ?? new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTopic(): Topic
    {
        return $this->topic;
    }

    public function getAuthor(): ?UserInterface
    {
        return $this->author;
    }

    public function getAuthorName(): string
    {
        return $this->authorName;
    }

    public function isByRemovedAccount(): bool
    {
        return null === $this->author && '' === $this->authorName;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getFormat(): PostFormat
    {
        return $this->format;
    }

    public function getBodyHtml(): string
    {
        return $this->bodyHtml;
    }

    public function edit(string $body, string $bodyHtml, DateTimeImmutable $now): self
    {
        $this->body = $body;
        $this->bodyHtml = $bodyHtml;
        $this->editedAt = $now;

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

    public function isFirst(): bool
    {
        return $this->first;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getEditedAt(): ?DateTimeImmutable
    {
        return $this->editedAt;
    }
}
