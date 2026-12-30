<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use Manuxi\SuluForumBundle\Entity\MemberProfile;
use Manuxi\SuluForumBundle\Exception\ForumValidationException;
use Manuxi\SuluForumBundle\Repository\MemberProfileRepository;
use Sulu\Component\Security\Authentication\UserInterface;

/**
 * Member profiles. A profile (and with it the public display name) is created by the member, so the login name or
 * e-mail address of the Sulu user is never published.
 */
class ProfileService
{
    private const NAME_PATTERN = '/^[\p{L}\p{N}][\p{L}\p{N} _.\-]*[\p{L}\p{N}]$/u';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MemberProfileRepository $profiles,
    ) {
    }

    public function find(UserInterface $user): ?MemberProfile
    {
        return $this->profiles->findOneByUser($user);
    }

    /**
     * Creates the profile or renames it (only as long as the member has not posted, because every post keeps the
     * name it was written with).
     */
    public function save(UserInterface $user, string $displayName): MemberProfile
    {
        $displayName = trim((string) preg_replace('/\s+/u', ' ', $displayName));
        $this->validateName($displayName, $this->find($user));

        $profile = $this->find($user);
        if (null === $profile) {
            $profile = new MemberProfile($user, $displayName);
            $this->entityManager->persist($profile);
        } elseif ($profile->getDisplayName() !== $displayName) {
            if ($profile->getPostCount() > 0) {
                throw new ForumValidationException(['forum.error.name_locked' => []]);
            }
            $profile->setDisplayName($displayName);
        }

        $this->entityManager->flush();

        return $profile;
    }

    private function validateName(string $name, ?MemberProfile $own): void
    {
        $length = mb_strlen($name);
        if ($length < MemberProfile::NAME_MIN_LENGTH || $length > MemberProfile::NAME_MAX_LENGTH) {
            throw new ForumValidationException(['forum.error.name_length' => ['min' => MemberProfile::NAME_MIN_LENGTH, 'max' => MemberProfile::NAME_MAX_LENGTH]]);
        }
        if (1 !== preg_match(self::NAME_PATTERN, $name)) {
            throw new ForumValidationException(['forum.error.name_chars' => []]);
        }

        $existing = $this->entityManager->createQueryBuilder()
            ->select('m')
            ->from(MemberProfile::class, 'm')
            ->where('LOWER(m.displayName) = :name')
            ->setParameter('name', mb_strtolower($name))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        if ($existing instanceof MemberProfile && $existing->getId() !== $own?->getId()) {
            throw new ForumValidationException(['forum.error.name_taken' => []]);
        }
    }
}
