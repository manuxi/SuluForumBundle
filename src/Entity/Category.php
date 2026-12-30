<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Manuxi\SuluForumBundle\Repository\CategoryRepository;

#[ORM\Entity(repositoryClass: CategoryRepository::class)]
#[ORM\Table(name: 'forum_categories')]
#[ORM\UniqueConstraint(name: 'uniq_forum_category_slug', columns: ['webspace_key', 'locale', 'slug'])]
class Category
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'parent_id', nullable: true, onDelete: 'SET NULL')]
    private ?self $parent = null;

    #[ORM\Column(type: 'string', length: 150)]
    private string $name = '';

    #[ORM\Column(type: 'string', length: 150)]
    private string $slug = '';

    #[ORM\Column(type: 'string', length: 1000, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $position = 0;

    #[ORM\Column(name: 'webspace_key', type: 'string', length: 100)]
    private string $webspaceKey;

    #[ORM\Column(type: 'string', length: 10)]
    private string $locale;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $closed = false;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    public function __construct(string $webspaceKey, string $locale, string $name, string $slug)
    {
        $this->webspaceKey = $webspaceKey;
        $this->locale = $locale;
        $this->name = $name;
        $this->slug = $slug;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getParent(): ?self
    {
        return $this->parent;
    }

    /**
     * Categories have at most two levels.
     */
    public function setParent(?self $parent): self
    {
        if (null !== $parent && null !== $parent->getParent()) {
            throw new InvalidArgumentException('Forum categories have at most two levels.');
        }

        $this->parent = $parent;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): self
    {
        $this->slug = $slug;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): self
    {
        $this->position = $position;

        return $this;
    }

    public function getWebspaceKey(): string
    {
        return $this->webspaceKey;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }

    public function setClosed(bool $closed): self
    {
        $this->closed = $closed;

        return $this;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
