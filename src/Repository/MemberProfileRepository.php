<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Manuxi\SuluForumBundle\Entity\MemberProfile;
use Sulu\Component\Security\Authentication\UserInterface;

/**
 * @extends ServiceEntityRepository<MemberProfile>
 */
class MemberProfileRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MemberProfile::class);
    }

    public function findOneByUser(UserInterface $user): ?MemberProfile
    {
        return $this->findOneBy(['user' => $user]);
    }

    public function findOneByDisplayName(string $displayName): ?MemberProfile
    {
        return $this->findOneBy(['displayName' => $displayName]);
    }
}
