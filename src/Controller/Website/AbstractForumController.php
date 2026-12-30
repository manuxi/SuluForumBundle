<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Controller\Website;

use Manuxi\SuluForumBundle\Service\ForumHelper;
use Sulu\Component\Security\Authentication\UserInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

abstract class AbstractForumController extends AbstractController
{
    public function __construct(protected readonly ForumHelper $forum)
    {
    }

    protected function forumUser(): ?UserInterface
    {
        $user = $this->getUser();

        return $user instanceof UserInterface ? $user : null;
    }

    protected function unprocessable(): Response
    {
        return new Response('', Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
