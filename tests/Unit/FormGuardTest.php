<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Tests\Unit;

use Manuxi\SuluForumBundle\Service\FormGuard;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class FormGuardTest extends TestCase
{
    /**
     * @param array<string, mixed> $data
     */
    private function request(array $data): Request
    {
        return new Request([], $data);
    }

    public function testHumanSpeedIsAccepted(): void
    {
        $guard = new FormGuard('secret', 3);
        $token = $guard->issueTimeToken(1000);

        $this->assertTrue($guard->isValid($this->request([FormGuard::TIME_FIELD => $token]), 1005));
    }

    public function testTooFastIsRejected(): void
    {
        $guard = new FormGuard('secret', 3);

        $this->assertFalse($guard->isValid($this->request([FormGuard::TIME_FIELD => $guard->issueTimeToken(1000)]), 1001));
    }

    public function testTooOldIsRejected(): void
    {
        $guard = new FormGuard('secret', 3, 3600);

        $this->assertFalse($guard->isValid($this->request([FormGuard::TIME_FIELD => $guard->issueTimeToken(1000)]), 1000 + 3601));
    }

    public function testFilledTrapFieldIsRejected(): void
    {
        $guard = new FormGuard('secret', 0);

        $this->assertFalse($guard->isValid($this->request([FormGuard::TIME_FIELD => $guard->issueTimeToken(1000), FormGuard::HONEYPOT_FIELD => 'http://spam.example']), 1010));
    }

    public function testMissingOrForgedTimeStampIsRejected(): void
    {
        $guard = new FormGuard('secret', 0);
        $other = new FormGuard('another secret', 0);

        $this->assertFalse($guard->isValid($this->request([]), 1010));
        $this->assertFalse($guard->isValid($this->request([FormGuard::TIME_FIELD => '1000.' . str_repeat('a', 64)]), 1010));
        $this->assertFalse($guard->isValid($this->request([FormGuard::TIME_FIELD => $other->issueTimeToken(1000)]), 1010));
        $this->assertFalse($guard->isValid($this->request([FormGuard::TIME_FIELD => 'garbage']), 1010));
    }

    public function testArrayInsteadOfTextIsABadRequest(): void
    {
        $this->expectException(\Symfony\Component\HttpFoundation\Exception\BadRequestException::class);
        (new FormGuard('secret', 0))->isValid($this->request([FormGuard::TIME_FIELD => ['x']]), 1010);
    }

    public function testTimeStampCanNotBeBackdated(): void
    {
        $guard = new FormGuard('secret', 10);
        $token = $guard->issueTimeToken(1000);
        [, $signature] = explode('.', $token);

        // A bot which changes the time stamp invalidates the signature.
        $this->assertFalse($guard->isValid($this->request([FormGuard::TIME_FIELD => '1.' . $signature]), 2000));
    }
}
