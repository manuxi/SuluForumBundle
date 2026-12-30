<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Controller\Website;

use Manuxi\SuluForumBundle\Model\TopicSort;
use Manuxi\SuluForumBundle\Repository\CategoryRepository;
use Manuxi\SuluForumBundle\Repository\TopicRepository;
use Manuxi\SuluForumBundle\Service\ForumHelper;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

class CategoryController extends AbstractForumController
{
    public function __construct(
        ForumHelper $forum,
        private readonly CategoryRepository $categories,
        private readonly TopicRepository $topics,
    ) {
        parent::__construct($forum);
    }

    #[Route('/category/{slug}', name: 'sulu_forum_category', requirements: ['slug' => '[a-z0-9][a-z0-9\-]*'], methods: ['GET'])]
    public function __invoke(Request $request, string $slug): Response
    {
        [$webspace, $locale] = $this->forum->scope($request);
        $category = $this->categories->findOneBySlug($webspace, $locale, $slug);
        if (null === $category) {
            throw new NotFoundHttpException('Category not found.');
        }

        // The sort order comes from a fixed list; anything else falls back to the default.
        $sort = TopicSort::fromRequest($request->query->get('sort'));
        $page = $this->topics->paginatePublicByCategory($category, $sort, $request->query->get('page'), $this->forum->topicsPerPage());

        $children = $this->categories->findChildren($category);

        return $this->render('@SuluForum/category.html.twig', [
            'category' => $category,
            'children' => $children,
            'statistics' => $this->categories->getStatistics($children),
            'topics' => $page,
            'sort' => $sort,
            'sorts' => TopicSort::cases(),
        ]);
    }
}
