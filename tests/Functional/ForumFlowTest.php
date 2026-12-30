<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Tests\Functional;

use Manuxi\SuluForumBundle\Entity\MemberProfile;
use Manuxi\SuluForumBundle\Entity\Post;
use Manuxi\SuluForumBundle\Entity\Topic;
use Manuxi\SuluForumBundle\Model\TopicState;

/**
 * The path a member takes in the browser: look at a category, ask a question, answer, edit, mark as solved.
 */
class ForumFlowTest extends ForumKernelTestCase
{
    public function testWholeConversation(): void
    {
        $category = $this->createCategory('hardware', 'Hardware');
        $asker = $this->createMember('asker');
        $helper = $this->createMember('helper');

        // 1. Everybody sees the category.
        $this->get('/');
        $this->assertSame(200, $this->code());
        $this->assertStringContainsString('Hardware', (string) $this->client->getResponse()->getContent());
        $this->get('/category/hardware');
        $this->assertSame(200, $this->code());

        // 2. Ask a question.
        $this->loginAs($asker);
        $this->submit('/category/hardware/new', ['title' => 'My router resets', 'body' => "It **resets** every hour.\n\n- Fritzbox\n- cable"]);
        $this->assertSame(303, $this->code());
        $topic = $this->em->getRepository(Topic::class)->findOneBy(['title' => 'My router resets']);
        $this->assertInstanceOf(Topic::class, $topic);
        $this->assertSame('Asker', $topic->getAuthorName());
        $this->assertSame('my-router-resets', $topic->getSlug());
        $this->assertSame(0, $topic->getReplyCount());
        $topicPath = '/topic/' . $topic->getId() . '/' . $topic->getSlug();

        $this->get($topicPath);
        $this->assertSame(200, $this->code());
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('<strong>resets</strong>', $content);
        $this->assertStringContainsString('<li>Fritzbox</li>', $content);

        // 3. Another member answers.
        $this->loginAs($helper);
        $this->submit($topicPath, ['body' => 'Try another power supply.']);
        $this->assertSame(303, $this->code());
        $this->assertStringContainsString('#post-', (string) $this->client->getResponse()->headers->get('Location'));

        $this->em->clear();
        $topic = $this->em->find(Topic::class, $topic->getId());
        $this->assertSame(1, $topic->getReplyCount());
        $this->assertSame('Helper', $topic->getLastPostAuthorName());
        /** @var Post $answer */
        $answer = $this->em->getRepository(Post::class)->findOneBy(['topic' => $topic, 'first' => false]);

        // 4. The helper corrects their answer.
        $this->submit('/post/' . $answer->getId() . '/edit', ['body' => 'Try another power supply, **really**.']);
        $this->assertSame(303, $this->code());
        $this->em->clear();
        $answer = $this->em->find(Post::class, $answer->getId());
        $this->assertStringContainsString('<strong>really</strong>', $answer->getBodyHtml());
        $this->assertNotNull($answer->getEditedAt());
        $this->assertCount(1, $this->em->getRepository(\Manuxi\SuluForumBundle\Entity\PostRevision::class)->findAll());

        // 5. The asker marks the answer as solution.
        $this->loginAs($asker);
        $this->get($topicPath);
        $form = $this->client->getCrawler()->filter('form[action$="/solve"] button')->form();
        $this->client->submit($form);
        $this->assertSame(303, $this->code());
        $this->em->clear();
        $topic = $this->em->find(Topic::class, $topic->getId());
        $this->assertSame(TopicState::Solved, $topic->getState());
        $this->assertSame($answer->getId(), $topic->getBestPost()?->getId());

        $this->get('/category/hardware');
        $this->assertStringContainsString('My router resets', (string) $this->client->getResponse()->getContent());
    }

    public function testMemberWithoutProfileIsSentToTheNameForm(): void
    {
        $this->createCategory('general');
        $user = $this->createUser('newcomer');
        $this->loginAs($user);

        $this->get('/category/general/new');
        $this->assertSame(302, $this->code());
        $this->assertStringContainsString('/forum/profile', (string) $this->client->getResponse()->headers->get('Location'));

        $crawler = $this->get('/profile');
        $this->client->submit($crawler->filter('form')->form(['display_name' => 'Newcomer One']));
        $this->assertSame(303, $this->code());
        $this->get('/category/general/new');
        $this->assertSame(200, $this->code());
    }

    public function testProfileFormCreatesProfileAndKeepsLoginNamePrivate(): void
    {
        $this->createCategory('general');
        $user = $this->createUser('private-login');
        $this->loginAs($user);

        $crawler = $this->get('/profile');
        $this->assertSame(200, $this->code());
        $form = $crawler->filter('form')->form(['display_name' => 'Pat Example']);
        $this->client->submit($form);
        $this->assertSame(303, $this->code());

        $profile = $this->em->getRepository(MemberProfile::class)->findOneBy([]);
        $this->assertSame('Pat Example', $profile?->getDisplayName());

        $this->get('/profile');
        $this->assertStringNotContainsString('private-login', (string) $this->client->getResponse()->getContent());
    }

    public function testProfileNameIsValidatedAndUnique(): void
    {
        $this->createMember('taken');
        $other = $this->createUser('other');
        $this->loginAs($other);

        foreach (['ab', str_repeat('x', 31), '<b>x</b>', 'Taken', 'TAKEN'] as $bad) {
            $crawler = $this->get('/profile');
            $this->client->submit($crawler->filter('form')->form(['display_name' => $bad]));
            $this->assertSame(422, $this->code(), 'Name should be rejected: ' . $bad);
        }
        $this->assertCount(1, $this->em->getRepository(MemberProfile::class)->findAll());
    }

    public function testRedirectAfterProfileOnlyGoesToOwnPaths(): void
    {
        $user = $this->createUser('redirecting');
        $this->loginAs($user);

        $crawler = $this->get('/profile');
        $form = $crawler->filter('form')->form(['display_name' => 'Redirector', 'return' => 'https://evil.example/']);
        $this->client->submit($form);
        $this->assertSame(303, $this->code());
        $this->assertStringNotContainsString('evil.example', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testPreviewShowsRenderedTextWithoutSaving(): void
    {
        $this->createCategory('general');
        $this->loginAs($this->createMember('writer'));

        $this->submit('/category/general/new', ['title' => 'Just a preview', 'body' => 'Some *text*'], 'preview');
        $this->assertSame(200, $this->code());
        $this->assertStringContainsString('<em>text</em>', (string) $this->client->getResponse()->getContent());
        $this->assertCount(0, $this->em->getRepository(Topic::class)->findAll());
    }

    public function testInvalidInputShowsErrorsAndKeepsTheDraft(): void
    {
        $this->createCategory('general');
        $this->loginAs($this->createMember('writer'));

        $this->submit('/category/general/new', ['title' => 'x', 'body' => 'my draft text']);
        $this->assertSame(422, $this->code());
        $this->assertStringContainsString('my draft text', (string) $this->client->getResponse()->getContent());
        $this->assertCount(0, $this->em->getRepository(Topic::class)->findAll());
    }

    public function testOldSlugRedirectsToTheCanonicalAddress(): void
    {
        $category = $this->createCategory('general');
        $topic = $this->forumService()->createTopic($category, $this->createMember('writer'), 'A fine title', 'Body text');

        $this->get('/topic/' . $topic->getId() . '/something-else');
        $this->assertSame(301, $this->code());
        $this->assertStringEndsWith('/forum/topic/' . $topic->getId() . '/a-fine-title', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testViewCounterGoesUp(): void
    {
        $category = $this->createCategory('general');
        $topic = $this->forumService()->createTopic($category, $this->createMember('writer'), 'A fine title', 'Body text');

        $this->get('/topic/' . $topic->getId() . '/a-fine-title');
        $this->get('/topic/' . $topic->getId() . '/a-fine-title');

        $this->em->clear();
        $this->assertSame(2, $this->em->find(Topic::class, $topic->getId())?->getViewCount());
    }

    public function testQuestionCanBeReopened(): void
    {
        $category = $this->createCategory('general');
        $asker = $this->createMember('asker');
        $topic = $this->forumService()->createTopic($category, $asker, 'A fine title', 'Body text');
        $answer = $this->forumService()->reply($topic, $this->createMember('helper'), 'The answer');
        $this->forumService()->markSolved($topic, $answer);

        $this->loginAs($asker);
        $this->get('/topic/' . $topic->getId() . '/a-fine-title');
        $form = $this->client->getCrawler()->filter('form')->reduce(
            static fn ($form): bool => $form->filter('input[name=action][value=reopen]')->count() > 0
        )->filter('button')->form();
        $this->client->submit($form);
        $this->assertSame(303, $this->code());

        $this->em->clear();
        $topic = $this->em->find(Topic::class, $topic->getId());
        $this->assertSame(TopicState::Open, $topic->getState());
        $this->assertNull($topic->getBestPost());
    }
}
