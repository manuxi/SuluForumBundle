<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Controller\Website;

use Manuxi\SuluForumBundle\Repository\CategoryRepository;
use Manuxi\SuluForumBundle\Service\ForumHelper;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class IndexController extends AbstractForumController
{
    public function __construct(ForumHelper $forum, private readonly CategoryRepository $categories)
    {
        parent::__construct($forum);
    }

    #[Route('/', name: 'sulu_forum_index', methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        [$webspace, $locale] = $this->forum->scope($request);

        $roots = $this->categories->findRoots($webspace, $locale);
        $children = [];
        $all = $roots;
        foreach ($roots as $root) {
            $children[(int) $root->getId()] = $this->categories->findChildren($root);
            $all = [...$all, ...$children[(int) $root->getId()]];
        }

        return $this->render('@SuluForum/index.html.twig', [
            'categories' => $roots,
            'children' => $children,
            'statistics' => $this->categories->getStatistics($all),
        ]);
    }
}
