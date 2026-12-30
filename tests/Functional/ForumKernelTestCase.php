<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Manuxi\SuluForumBundle\Entity\Category;
use Manuxi\SuluForumBundle\Entity\MemberProfile;
use Manuxi\SuluForumBundle\Service\ForumService;
use Sulu\Bundle\SecurityBundle\Entity\User;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Base for the tests with a database: a fresh schema for every test, a website client with real login.
 */
abstract class ForumKernelTestCase extends SuluTestCase
{
    protected EntityManagerInterface $em;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        static::ensureKernelShutdown();
        $this->client = static::createClient(['environment' => 'test_with_security', 'sulu.context' => 'website']);
        $this->client->disableReboot();

        $this->em = static::getContainer()->get('doctrine.orm.entity_manager');

        $schemaTool = new SchemaTool($this->em);
        $schemaTool->dropDatabase();
        $schemaTool->createSchema($this->em->getMetadataFactory()->getAllMetadata());
    }

    protected function createUser(string $name): User
    {
        $user = new User();
        $user->setUsername($name);
        $user->setPassword('x');
        $user->setSalt('');
        $user->setLocale('en');
        $user->setEnabled(true);
        $user->setEmail($name . '@example.org');
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    protected function createMember(string $name, bool $moderator = false): User
    {
        $user = $this->createUser($name);
        $profile = new MemberProfile($user, ucfirst($name));
        $profile->setModerator($moderator);
        $this->em->persist($profile);
        $this->em->flush();

        return $user;
    }

    protected function createCategory(string $slug = 'general', string $name = 'General'): Category
    {
        $category = new Category('sulu-io', 'de', $name, $slug);
        $this->em->persist($category);
        $this->em->flush();

        return $category;
    }

    protected function forumService(): ForumService
    {
        return static::getContainer()->get(ForumService::class);
    }

    protected function loginAs(User $user): void
    {
        $this->client->loginUser($user, 'website');
    }

    protected function get(string $path): Crawler
    {
        return $this->client->request('GET', 'http://sulu.lo/forum' . $path);
    }

    /**
     * Opens a page, fills the form behind the given button and submits it like a browser does (CSRF token and
     * spam guard fields come from the page).
     *
     * @param array<string, string> $values
     */
    protected function submit(string $path, array $values, string $button = 'save', ?string $formPath = null): Crawler
    {
        $crawler = $this->get($formPath ?? $path);
        $this->assertSame(200, $this->client->getResponse()->getStatusCode(), 'The form page did not load: ' . $path);
        $form = $crawler->filter('button[name=action][value=' . $button . ']')->form($values);

        return $this->client->submit($form);
    }

    /**
     * @phpstan-impure
     */
    protected function code(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }
}
