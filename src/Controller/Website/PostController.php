<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Controller\Website;

use Manuxi\SuluForumBundle\Content\ContentRenderer;
use Manuxi\SuluForumBundle\Entity\Post;
use Manuxi\SuluForumBundle\Exception\ForumValidationException;
use Manuxi\SuluForumBundle\Model\PostFormat;
use Manuxi\SuluForumBundle\Repository\PostRepository;
use Manuxi\SuluForumBundle\Security\ForumVoter;
use Manuxi\SuluForumBundle\Service\ForumHelper;
use Manuxi\SuluForumBundle\Service\ForumService;
use Manuxi\SuluForumBundle\Service\ProfileService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

class PostController extends AbstractForumController
{
    public function __construct(
        ForumHelper $forum,
        private readonly PostRepository $posts,
        private readonly ForumService $service,
        private readonly ProfileService $profiles,
        private readonly ContentRenderer $renderer,
    ) {
        parent::__construct($forum);
    }

    #[Route('/post/{id}/edit', name: 'sulu_forum_post_edit', requirements: ['id' => '\d{1,10}'], methods: ['GET', 'POST'])]
    public function edit(Request $request, int $id): Response
    {
        $post = $this->posts->findPublic($id);
        if (null === $post || !$post->getTopic()->getVisibility()->isPublic()) {
            throw new NotFoundHttpException('Post not found.');
        }

        $user = $this->forumUser();
        if (null !== $user && null === $this->profiles->find($user)) {
            return $this->redirectToRoute('sulu_forum_profile', ['return' => $request->getRequestUri()]);
        }
        $this->denyAccessUnlessGranted(ForumVoter::POST_EDIT, $post);
        \assert(null !== $user);

        $form = ['title' => $post->getTopic()->getTitle(), 'body' => $post->getBody()];
        $errors = [];
        $preview = null;

        if ($request->isMethod('POST')) {
            $this->forum->assertSubmission($request, self::editToken($post));
            $form['title'] = $this->text($request, 'title', $form['title']);
            $form['body'] = $this->text($request, 'body', '');

            if ('preview' === $request->request->get('action')) {
                $preview = $this->renderer->render($form['body'], $post->getFormat());
            } else {
                try {
                    $this->service->editPost($post, $user, $form['body'], $post->isFirst() ? $form['title'] : null);
                    $topic = $post->getTopic();

                    return $this->redirectToRoute('sulu_forum_topic', ['id' => $topic->getId(), 'slug' => $topic->getSlug()], Response::HTTP_SEE_OTHER);
                } catch (ForumValidationException $exception) {
                    $errors = $this->forum->messages($exception);
                }
            }
        }

        $response = $this->render('@SuluForum/post_edit.html.twig', [
            'post' => $post,
            'topic' => $post->getTopic(),
            'form' => $form,
            'errors' => $errors,
            'preview' => $preview,
            'csrf_id' => self::editToken($post),
            'is_markdown' => PostFormat::Markdown === $post->getFormat(),
        ]);
        if ([] !== $errors) {
            $response->setStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $response;
    }

    public static function editToken(Post $post): string
    {
        return 'sulu_forum_edit_' . $post->getId();
    }

    private function text(Request $request, string $name, string $default): string
    {
        $value = $request->request->get($name, $default);

        return \is_string($value) ? $value : $default;
    }
}
