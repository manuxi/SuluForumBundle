<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Controller\Website;

use Manuxi\SuluForumBundle\Exception\ForumValidationException;
use Manuxi\SuluForumBundle\Service\ForumHelper;
use Manuxi\SuluForumBundle\Service\ProfileService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The member chooses the name under which they appear in the forum.
 */
class ProfileController extends AbstractForumController
{
    public const CSRF_ID = 'sulu_forum_profile';

    public function __construct(ForumHelper $forum, private readonly ProfileService $profiles)
    {
        parent::__construct($forum);
    }

    #[Route('/profile', name: 'sulu_forum_profile', methods: ['GET', 'POST'])]
    public function __invoke(Request $request): Response
    {
        $user = $this->forumUser();
        if (null === $user) {
            $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
            throw $this->createAccessDeniedException();
        }

        $profile = $this->profiles->find($user);
        $name = $profile?->getDisplayName() ?? '';
        $errors = [];

        if ($request->isMethod('POST')) {
            $this->forum->assertSubmission($request, self::CSRF_ID);
            $submitted = $request->request->get('display_name', '');
            $name = \is_string($submitted) ? $submitted : '';

            try {
                $this->profiles->save($user, $name);

                return $this->redirect($this->safeReturnUrl($request) ?? $this->generateUrl('sulu_forum_index'), Response::HTTP_SEE_OTHER);
            } catch (ForumValidationException $exception) {
                $errors = $this->forum->messages($exception);
            }
        }

        $response = $this->render('@SuluForum/profile.html.twig', [
            'name' => $name,
            'has_profile' => null !== $profile,
            'errors' => $errors,
            'csrf_id' => self::CSRF_ID,
            'return' => $request->request->get('return', $request->query->get('return', '')),
        ]);
        if ([] !== $errors) {
            $response->setStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $response;
    }

    /**
     * Only a path on this site, never an address of another site.
     */
    private function safeReturnUrl(Request $request): ?string
    {
        $return = $request->request->get('return');

        return \is_string($return) && 1 === preg_match('#^/(?!/)[^\\\\\r\n]*$#', $return) ? $return : null;
    }
}
