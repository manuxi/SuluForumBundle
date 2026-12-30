<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Tests\App;

use Symfony\Component\HttpFoundation\Response;

class LoginController
{
    public function __invoke(): Response
    {
        return new Response('<html><body>login</body></html>');
    }
}
