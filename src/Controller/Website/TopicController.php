<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Controller\Website;

use Manuxi\SuluForumBundle\Content\ContentRenderer;
use Manuxi\SuluForumBundle\Entity\Category;
use Manuxi\SuluForumBundle\Entity\Topic;
use Manuxi\SuluForumBundle\Exception\ForumValidationException;
use Manuxi\SuluForumBundle\Exception\RateLimitExceededException;
use Manuxi\SuluForumBundle\Model\PostFormat;
use Manuxi\SuluForumBundle\Model\TopicType;
use Manuxi\SuluForumBundle\Repository\CategoryRepository;
use Manuxi\SuluForumBundle\Repository\PostRepository;
use Manuxi\SuluForumBundle\Repository\TopicRepository;
use Manuxi\SuluForumBundle\Security\ForumVoter;
use Manuxi\SuluForumBundle\Service\CounterUpdater;
use Manuxi\SuluForumBundle\Service\ForumHelper;
use Manuxi\SuluForumBundle\Service\ForumService;
use Manuxi\SuluForumBundle\Service\ProfileService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

class TopicController extends AbstractForumController
{
    public function __construct(
        ForumHelper $forum,
        private readonly CategoryRepository $categories,
        private readonly TopicRepository $topics,
        private readonly PostRepository $posts,
        private readonly ForumService $service,
        private readonly ProfileService $profiles,
        private readonly CounterUpdater $counters,
        private readonly ContentRenderer $renderer,
    ) {
        parent::__construct($forum);
    }

    #[Route('/topic/{id}/{slug}', name: 'sulu_forum_topic', requirements: ['id' => '\d{1,10}', 'slug' => '[^/]*'], defaults: ['slug' => ''], methods: ['GET'])]
    public function show(Request $request, int $id, string $slug): Response
    {
        $topic = $this->findTopic($id);

        // One canonical address per topic: the slug in the URL is cosmetic.
        if ($slug !== $topic->getSlug()) {
            $query = array_filter(['page' => $request->query->get('page')], static fn (mixed $v): bool => \is_scalar($v) && '' !== $v);

            return $this->redirectToRoute('sulu_forum_topic', ['id' => $topic->getId(), 'slug' => $topic->getSlug()] + $query, Response::HTTP_MOVED_PERMANENTLY);
        }

        $requestedPage = 'last' === $request->query->get('page') ? \PHP_INT_MAX : $request->query->get('page');
        $response = $this->renderTopic($topic, $requestedPage);

        if ($request->isMethod('GET')) {
            $this->counters->viewed($topic);
        }

        return $response;
    }

    #[Route('/category/{slug}/new', name: 'sulu_forum_topic_new', requirements: ['slug' => '[a-z0-9][a-z0-9\-]*'], methods: ['GET', 'POST'])]
    public function create(Request $request, string $slug): Response
    {
        [$webspace, $locale] = $this->forum->scope($request);
        $category = $this->categories->findOneBySlug($webspace, $locale, $slug);
        if (null === $category) {
            throw new NotFoundHttpException('Category not found.');
        }

        $user = $this->forumUser();
        if (null !== $user && null === $this->profiles->find($user)) {
            return $this->redirectToRoute('sulu_forum_profile', ['return' => $request->getRequestUri()]);
        }
        $this->denyAccessUnlessGranted(ForumVoter::TOPIC_CREATE, $category);
        \assert(null !== $user);

        $form = ['title' => '', 'body' => '', 'type' => TopicType::Question->value];
        $errors = [];
        $preview = null;

        if ($request->isMethod('POST')) {
            $this->forum->assertSubmission($request, self::newTopicToken($category));

            $form = [
                'title' => $this->text($request, 'title'),
                'body' => $this->text($request, 'body'),
                'type' => TopicType::tryFrom($this->text($request, 'type'))?->value ?? TopicType::Question->value,
            ];

            if ('preview' === $request->request->get('action')) {
                $preview = $this->renderer->render($form['body'], PostFormat::Markdown);
            } else {
                try {
                    $topic = $this->service->createTopic($category, $user, $form['title'], $form['body'], TopicType::from($form['type']));

                    return $this->redirectToRoute('sulu_forum_topic', ['id' => $topic->getId(), 'slug' => $topic->getSlug()], Response::HTTP_SEE_OTHER);
                } catch (ForumValidationException|RateLimitExceededException $exception) {
                    $errors = $this->forum->messages($exception);
                }
            }
        }

        $response = $this->render('@SuluForum/topic_new.html.twig', [
            'category' => $category,
            'form' => $form,
            'errors' => $errors,
            'preview' => $preview,
            'csrf_id' => self::newTopicToken($category),
            'types' => TopicType::cases(),
        ]);
        if ([] !== $errors) {
            $response->setStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $response;
    }

    #[Route('/topic/{id}/reply', name: 'sulu_forum_topic_reply', requirements: ['id' => '\d{1,10}'], methods: ['POST'])]
    public function reply(Request $request, int $id): Response
    {
        $topic = $this->findTopic($id);

        $user = $this->forumUser();
        if (null !== $user && null === $this->profiles->find($user)) {
            return $this->redirectToRoute('sulu_forum_profile', ['return' => $this->topicPath($topic)]);
        }
        $this->denyAccessUnlessGranted(ForumVoter::POST_REPLY, $topic);
        \assert(null !== $user);

        $this->forum->assertSubmission($request, self::replyToken($topic));
        $body = $this->text($request, 'body');

        if ('preview' === $request->request->get('action')) {
            return $this->renderTopic($topic, \PHP_INT_MAX, $body, [], $this->renderer->render($body, PostFormat::Markdown));
        }

        try {
            $post = $this->service->reply($topic, $user, $body);
        } catch (ForumValidationException|RateLimitExceededException $exception) {
            return $this->renderTopic($topic, \PHP_INT_MAX, $body, $this->forum->messages($exception), null, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->redirect($this->postUrl($post->getTopic(), $post), Response::HTTP_SEE_OTHER);
    }

    #[Route('/topic/{id}/solve', name: 'sulu_forum_topic_solve', requirements: ['id' => '\d{1,10}'], methods: ['POST'])]
    public function solve(Request $request, int $id): Response
    {
        $topic = $this->findTopic($id);
        $this->denyAccessUnlessGranted(ForumVoter::TOPIC_SOLVE, $topic);
        $this->forum->assertSubmission($request, self::solveToken($topic));

        try {
            if ('reopen' === $request->request->get('action')) {
                $this->service->reopen($topic);
            } else {
                $postId = $request->request->get('post');
                $best = \is_scalar($postId) && ctype_digit((string) $postId) ? $this->posts->findPublicInTopic($topic, (int) $postId) : null;
                if (null === $best) {
                    throw new NotFoundHttpException('Post not found.');
                }
                $this->service->markSolved($topic, $best);
            }
        } catch (ForumValidationException $exception) {
            return $this->renderTopic($topic, \PHP_INT_MAX, null, $this->forum->messages($exception), null, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->redirectToRoute('sulu_forum_topic', ['id' => $topic->getId(), 'slug' => $topic->getSlug()], Response::HTTP_SEE_OTHER);
    }

    public static function newTopicToken(Category $category): string
    {
        return 'sulu_forum_topic_new_' . $category->getId();
    }

    public static function replyToken(Topic $topic): string
    {
        return 'sulu_forum_reply_' . $topic->getId();
    }

    public static function solveToken(Topic $topic): string
    {
        return 'sulu_forum_solve_' . $topic->getId();
    }

    /**
     * @param list<string> $errors
     */
    private function renderTopic(Topic $topic, mixed $requestedPage, ?string $draft = null, array $errors = [], ?string $preview = null, int $status = Response::HTTP_OK): Response
    {
        $page = $this->posts->paginatePublicByTopic($topic, $requestedPage, $this->forum->postsPerPage());

        return $this->render('@SuluForum/topic.html.twig', [
            'topic' => $topic,
            'posts' => $page,
            'draft' => $draft ?? '',
            'errors' => $errors,
            'preview' => $preview,
            'reply_csrf_id' => self::replyToken($topic),
            'solve_csrf_id' => self::solveToken($topic),
        ], new Response('', $status));
    }

    private function findTopic(int $id): Topic
    {
        return $this->topics->findPublic($id) ?? throw new NotFoundHttpException('Topic not found.');
    }

    private function topicPath(Topic $topic): string
    {
        return $this->generateUrl('sulu_forum_topic', ['id' => $topic->getId(), 'slug' => $topic->getSlug()]);
    }

    private function postUrl(Topic $topic, \Manuxi\SuluForumBundle\Entity\Post $post): string
    {
        $page = intdiv($this->posts->countPublicBefore($post), $this->forum->postsPerPage()) + 1;

        return $this->generateUrl('sulu_forum_topic', ['id' => $topic->getId(), 'slug' => $topic->getSlug(), 'page' => $page > 1 ? $page : null]) . '#post-' . $post->getId();
    }

    private function text(Request $request, string $name): string
    {
        $value = $request->request->get($name, '');

        return \is_string($value) ? $value : '';
    }
}
