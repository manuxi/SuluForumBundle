<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Manuxi\SuluForumBundle\Model\PostFormat;
use Manuxi\SuluForumBundle\Repository\PostRevisionRepository;
use Sulu\Component\Security\Authentication\UserInterface;

/**
 * The text of a post as it was before an edit.
 */
#[ORM\Entity(repositoryClass: PostRevisionRepository::class)]
#[ORM\Table(name: 'forum_post_revisions')]
#[ORM\Index(name: 'idx_forum_revision_post', columns: ['post_id', 'created_at'])]
class PostRevision
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Post::class)]
    #[ORM\JoinColumn(name: 'post_id', nullable: false, onDelete: 'CASCADE')]
    private Post $post;

    #[ORM\Column(type: 'text', length: 16777215)]
    private string $body;

    #[ORM\Column(type: 'string', length: 20, enumType: PostFormat::class)]
    private PostFormat $format;

    /** Who made the edit. Null after the account was removed. */
    #[ORM\ManyToOne(targetEntity: UserInterface::class)]
    #[ORM\JoinColumn(name: 'editor_id', nullable: true, onDelete: 'SET NULL')]
    private ?UserInterface $editor;

    #[ORM\Column(name: 'editor_name', type: 'string', length: 100)]
    private string $editorName;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    public function __construct(Post $post, ?UserInterface $editor, string $editorName, DateTimeImmutable $createdAt)
    {
        $this->post = $post;
        $this->body = $post->getBody();
        $this->format = $post->getFormat();
        $this->editor = $editor;
        $this->editorName = $editorName;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPost(): Post
    {
        return $this->post;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getFormat(): PostFormat
    {
        return $this->format;
    }

    public function getEditor(): ?UserInterface
    {
        return $this->editor;
    }

    public function getEditorName(): string
    {
        return $this->editorName;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
