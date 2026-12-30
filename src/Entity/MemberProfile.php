<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Manuxi\SuluForumBundle\Repository\MemberProfileRepository;
use Sulu\Component\Security\Authentication\UserInterface;

/**
 * The forum side of a Sulu user: public display name, trust level and ban. The display name is chosen by the member,
 * so neither the login name nor the e-mail address is ever shown.
 */
#[ORM\Entity(repositoryClass: MemberProfileRepository::class)]
#[ORM\Table(name: 'forum_member_profiles')]
#[ORM\UniqueConstraint(name: 'uniq_forum_profile_user', columns: ['user_id'])]
#[ORM\UniqueConstraint(name: 'uniq_forum_profile_name', columns: ['display_name'])]
class MemberProfile
{
    public const NAME_MIN_LENGTH = 3;
    public const NAME_MAX_LENGTH = 30;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    /** Null once the Sulu account has been removed. */
    #[ORM\OneToOne(targetEntity: UserInterface::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: true, onDelete: 'SET NULL')]
    private ?UserInterface $user;

    #[ORM\Column(name: 'display_name', type: 'string', length: 60)]
    private string $displayName;

    /** 0 = new member; higher levels are set by moderation. */
    #[ORM\Column(name: 'trust_level', type: 'smallint', options: ['default' => 0])]
    private int $trustLevel = 0;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $moderator = false;

    #[ORM\Column(name: 'banned_until', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $bannedUntil = null;

    #[ORM\Column(name: 'ban_reason', type: 'string', length: 255, nullable: true)]
    private ?string $banReason = null;

    #[ORM\Column(name: 'post_count', type: 'integer', options: ['default' => 0])]
    private int $postCount = 0;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    public function __construct(UserInterface $user, string $displayName)
    {
        $this->user = $user;
        $this->displayName = $displayName;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?UserInterface
    {
        return $this->user;
    }

    public function getDisplayName(): string
    {
        return $this->displayName;
    }

    public function setDisplayName(string $displayName): self
    {
        $this->displayName = $displayName;

        return $this;
    }

    public function getTrustLevel(): int
    {
        return $this->trustLevel;
    }

    public function setTrustLevel(int $trustLevel): self
    {
        $this->trustLevel = $trustLevel;

        return $this;
    }

    public function isModerator(): bool
    {
        return $this->moderator;
    }

    public function setModerator(bool $moderator): self
    {
        $this->moderator = $moderator;

        return $this;
    }

    public function getBannedUntil(): ?DateTimeImmutable
    {
        return $this->bannedUntil;
    }

    public function getBanReason(): ?string
    {
        return $this->banReason;
    }

    public function ban(DateTimeImmutable $until, ?string $reason = null): self
    {
        $this->bannedUntil = $until;
        $this->banReason = $reason;

        return $this;
    }

    public function unban(): self
    {
        $this->bannedUntil = null;
        $this->banReason = null;

        return $this;
    }

    public function isBanned(?DateTimeImmutable $now = null): bool
    {
        return null !== $this->bannedUntil && $this->bannedUntil > ($now ?? new DateTimeImmutable());
    }

    public function getPostCount(): int
    {
        return $this->postCount;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
