<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\EventSubscriber;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Events;
use Manuxi\SuluForumBundle\Service\AccountAnonymizer;
use Sulu\Component\Security\Authentication\UserInterface;

/**
 * Anonymizes the forum contributions of a user right before the account is removed.
 */
#[AsDoctrineListener(event: Events::preRemove)]
class UserRemovalListener
{
    public function __construct(private readonly AccountAnonymizer $anonymizer)
    {
    }

    public function preRemove(PreRemoveEventArgs $args): void
    {
        $object = $args->getObject();
        if ($object instanceof UserInterface) {
            $this->anonymizer->anonymize($object);
        }
    }
}
