<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Service;

use Symfony\Component\HttpFoundation\Request;

/**
 * Cheap spam protection for the forms without a third-party captcha: a hidden field which humans leave empty and
 * a signed time stamp, so forms that were sent faster than a person can type are rejected.
 */
class FormGuard
{
    public const HONEYPOT_FIELD = 'website_url';
    public const TIME_FIELD = '_form_time';

    public function __construct(
        private readonly string $secret,
        private readonly int $minSeconds,
        private readonly int $maxSeconds = 86400,
    ) {
    }

    public function issueTimeToken(?int $now = null): string
    {
        $now ??= time();

        return $now . '.' . $this->sign((string) $now);
    }

    public function isValid(Request $request, ?int $now = null): bool
    {
        $now ??= time();

        if ('' !== (string) $request->request->get(self::HONEYPOT_FIELD, '')) {
            return false;
        }

        $token = $request->request->get(self::TIME_FIELD);
        if (!\is_string($token) || 1 !== preg_match('/^(\d{1,12})\.([a-f0-9]{64})$/', $token, $matches)) {
            return false;
        }

        if (!hash_equals($this->sign($matches[1]), $matches[2])) {
            return false;
        }

        $age = $now - (int) $matches[1];

        return $age >= $this->minSeconds && $age <= $this->maxSeconds;
    }

    private function sign(string $value): string
    {
        return hash_hmac('sha256', 'sulu_forum_form|' . $value, $this->secret);
    }
}
