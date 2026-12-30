<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Service;

use Manuxi\SuluForumBundle\Exception\ForumValidationException;
use Manuxi\SuluForumBundle\Exception\RateLimitExceededException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Small helpers shared by the website controllers.
 */
class ForumHelper
{
    public const CSRF_FIELD = '_token';
    public const TRANSLATION_DOMAIN = 'sulu_forum';

    public function __construct(
        private readonly ScopeResolver $scopeResolver,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly FormGuard $formGuard,
        private readonly TranslatorInterface $translator,
        private readonly int $topicsPerPage,
        private readonly int $postsPerPage,
    ) {
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    public function scope(Request $request): array
    {
        return $this->scopeResolver->resolve($request);
    }

    public function topicsPerPage(): int
    {
        return $this->topicsPerPage;
    }

    public function postsPerPage(): int
    {
        return $this->postsPerPage;
    }

    /**
     * Every form which changes data carries a CSRF token of its own and passes the spam guard.
     *
     * @throws AccessDeniedHttpException
     */
    public function assertSubmission(Request $request, string $csrfId): void
    {
        $token = $request->request->get(self::CSRF_FIELD);
        if (!\is_string($token) || !$this->csrfTokenManager->isTokenValid(new CsrfToken($csrfId, $token))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        if (!$this->formGuard->isValid($request)) {
            throw new AccessDeniedHttpException('The form was rejected.');
        }
    }

    /**
     * @return list<string> translated messages
     */
    public function messages(ForumValidationException|RateLimitExceededException $exception): array
    {
        if ($exception instanceof RateLimitExceededException) {
            return [$this->translator->trans($exception->getTranslationKey(), ['%seconds%' => $exception->getRetryAfter()], self::TRANSLATION_DOMAIN)];
        }

        $messages = [];
        foreach ($exception->getErrors() as $key => $parameters) {
            $placeholders = [];
            foreach ($parameters as $name => $value) {
                $placeholders['%' . $name . '%'] = $value;
            }
            $messages[] = $this->translator->trans($key, $placeholders, self::TRANSLATION_DOMAIN);
        }

        return $messages;
    }
}
