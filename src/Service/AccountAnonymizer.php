<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use Manuxi\SuluForumBundle\Entity\MemberProfile;
use Manuxi\SuluForumBundle\Entity\Post;
use Manuxi\SuluForumBundle\Entity\PostRevision;
use Manuxi\SuluForumBundle\Entity\Topic;
use Sulu\Component\Security\Authentication\UserInterface;

/**
 * Cuts the link between a removed account and its contributions. Posts and topics stay readable, the author is
 * shown as "removed member": name and account are cleared, the member profile (display name, ban) is deleted.
 *
 * Runs automatically when a Sulu user is removed through Doctrine (see
 * {@see \Manuxi\SuluForumBundle\EventSubscriber\UserRemovalListener}) and can be called by the application.
 */
class AccountAnonymizer
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function anonymize(UserInterface $user): void
    {
        $profile = $this->entityManager->getRepository(MemberProfile::class)->findOneBy(['user' => $user]);
        $displayName = $profile?->getDisplayName();

        $this->entityManager->createQuery('UPDATE ' . Post::class . " p SET p.author = NULL, p.authorName = '' WHERE p.author = :user")
            ->setParameter('user', $user)->execute();
        $this->entityManager->createQuery('UPDATE ' . Topic::class . " t SET t.author = NULL, t.authorName = '' WHERE t.author = :user")
            ->setParameter('user', $user)->execute();
        $this->entityManager->createQuery('UPDATE ' . PostRevision::class . " r SET r.editor = NULL, r.editorName = '' WHERE r.editor = :user")
            ->setParameter('user', $user)->execute();

        if (null !== $displayName) {
            $this->entityManager->createQuery('UPDATE ' . Topic::class . " t SET t.lastPostAuthorName = '' WHERE t.lastPostAuthorName = :name")
                ->setParameter('name', $displayName)->execute();
            $this->entityManager->createQuery('DELETE FROM ' . MemberProfile::class . ' m WHERE m.user = :user')
                ->setParameter('user', $user)->execute();
        }

        $this->refreshLoadedObjects();
    }

    /**
     * The UPDATE statements above bypass the objects which are already loaded: reload them, and forget the profile
     * which was deleted.
     */
    private function refreshLoadedObjects(): void
    {
        $identityMap = $this->entityManager->getUnitOfWork()->getIdentityMap();

        foreach ([Post::class, Topic::class, PostRevision::class] as $class) {
            foreach ($identityMap[$class] ?? [] as $object) {
                $this->entityManager->refresh($object);
            }
        }
        foreach ($identityMap[MemberProfile::class] ?? [] as $profile) {
            $this->entityManager->detach($profile);
        }
    }
}
