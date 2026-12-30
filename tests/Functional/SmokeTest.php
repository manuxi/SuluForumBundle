<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Tests\Functional;

class SmokeTest extends ForumKernelTestCase
{
    public function testIndexRendersEmpty(): void
    {
        $this->client->request('GET', 'http://sulu.lo/forum/');
        $response = $this->client->getResponse();
        $this->assertSame(200, $response->getStatusCode(), substr((string) $response->getContent(), 0, 2000));
    }
}
