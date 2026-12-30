<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Tests\Functional;

use Manuxi\SuluForumBundle\Entity\Category;
use Manuxi\SuluForumBundle\Entity\Post;
use Manuxi\SuluForumBundle\Entity\Topic;
use Manuxi\SuluForumBundle\Model\TopicState;
use Sulu\Bundle\SecurityBundle\Entity\User;

/**
 * Who may change what: author or moderator, nobody without login, nobody without a valid form.
 */
class AccessControlTest extends ForumKernelTestCase
{
    private Category $category;
    private User $author;
    private Topic $topic;
    private Post $answer;
    private User $answerAuthor;
    private User $moderator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = $this->createCategory('general');
        $this->author = $this->createMember('author');
        $this->answerAuthor = $this->createMember('answerer');
        $this->topic = $this->forumService()->createTopic($this->category, $this->author, 'A question', 'The first text');
        $this->answer = $this->forumService()->reply($this->topic, $this->answerAuthor, 'The original answer');
        $this->moderator = $this->createMember('moderator', true);
    }

    private function bodyOf(Post $post): string
    {
        $this->em->clear();

        return (string) $this->em->find(Post::class, $post->getId())?->getBody();
    }

    private function editPath(Post $post): string
    {
        return '/post/' . $post->getId() . '/edit';
    }

    public function testForeignPostCanNotBeEdited(): void
    {
        $this->loginAs($this->createMember('stranger'));

        $this->get($this->editPath($this->answer));
        $this->assertSame(403, $this->code());

        // Even a valid form of another post (valid CSRF token and spam guard) does not help.
        $crawler = $this->get($this->editPath($this->answer));
        $this->assertSame(403, $this->code());
        $this->assertSame(0, $crawler->filter('form')->count());

        $this->client->request('POST', 'http://sulu.lo/forum' . $this->editPath($this->answer), ['body' => 'hacked', '_token' => 'x']);
        $this->assertSame(403, $this->code());
        $this->assertSame('The original answer', $this->bodyOf($this->answer));
    }

    public function testForeignPostCanNotBeEditedWithTokenOfOwnPost(): void
    {
        $stranger = $this->createMember('stranger');
        $own = $this->forumService()->reply($this->topic, $stranger, 'Stranger text');

        $this->loginAs($stranger);
        $crawler = $this->get($this->editPath($own));
        $token = $crawler->filter('input[name=_token]')->attr('value');
        $guard = $crawler->filter('input[name=_form_time]')->attr('value');

        $this->client->request('POST', 'http://sulu.lo/forum' . $this->editPath($this->answer), ['body' => 'hacked', '_token' => $token, '_form_time' => $guard]);
        $this->assertSame(403, $this->code());
        $this->assertSame('The original answer', $this->bodyOf($this->answer));
    }

    public function testModeratorCanEditForeignPost(): void
    {
        $this->loginAs($this->moderator);

        $this->submit($this->editPath($this->answer), ['body' => 'Cleaned by a moderator']);
        $this->assertSame(303, $this->code());
        $this->assertSame('Cleaned by a moderator', $this->bodyOf($this->answer));
    }

    public function testAuthorCanEditOwnFirstPostAndTitle(): void
    {
        $this->loginAs($this->author);

        $this->submit($this->editPath($this->em->getRepository(Post::class)->findOneBy(['topic' => $this->topic, 'first' => true])), ['title' => 'A better title', 'body' => 'The first text, improved']);
        $this->assertSame(303, $this->code());

        $this->em->clear();
        $this->assertSame('A better title', $this->em->find(Topic::class, $this->topic->getId())?->getTitle());
    }

    public function testNobodyCanWriteWithoutLogin(): void
    {
        // Pages with forms send anonymous visitors to the login.
        $this->get('/category/general/new');
        $this->assertSame(302, $this->code());
        $this->assertStringContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));

        $before = $this->em->getRepository(Post::class)->count([]);
        $topicsBefore = $this->em->getRepository(Topic::class)->count([]);

        $this->client->request('POST', 'http://sulu.lo/forum/category/general/new', ['title' => 'Spam topic', 'body' => 'Spam body']);
        $this->assertContains($this->code(), [302, 401, 403]);
        $this->client->request('POST', 'http://sulu.lo/forum/topic/' . $this->topic->getId() . '/reply', ['body' => 'Spam reply']);
        $this->assertContains($this->code(), [302, 401, 403]);
        $this->client->request('POST', 'http://sulu.lo/forum/topic/' . $this->topic->getId() . '/solve', ['post' => (string) $this->answer->getId()]);
        $this->assertContains($this->code(), [302, 401, 403]);
        $this->get($this->editPath($this->answer));
        $this->assertContains($this->code(), [302, 401, 403]);
        $this->client->request('POST', 'http://sulu.lo/forum' . $this->editPath($this->answer), ['body' => 'hacked']);
        $this->assertContains($this->code(), [302, 401, 403]);

        $this->assertSame($before, $this->em->getRepository(Post::class)->count([]));
        $this->assertSame($topicsBefore, $this->em->getRepository(Topic::class)->count([]));
        $this->assertSame('The original answer', $this->bodyOf($this->answer));
    }

    public function testPostWithoutCsrfTokenIsRejected(): void
    {
        $this->loginAs($this->createMember('writer'));
        $before = $this->em->getRepository(Post::class)->count([]);

        $this->client->request('POST', 'http://sulu.lo/forum/topic/' . $this->topic->getId() . '/reply', ['body' => 'No token']);
        $this->assertSame(403, $this->code());

        $this->client->request('POST', 'http://sulu.lo/forum/topic/' . $this->topic->getId() . '/reply', ['body' => 'Wrong token', '_token' => 'abc']);
        $this->assertSame(403, $this->code());

        $this->assertSame($before, $this->em->getRepository(Post::class)->count([]));
    }

    public function testTokenOfAnotherFormCanNotBeReused(): void
    {
        $this->loginAs($this->createMember('writer'));
        $other = $this->forumService()->createTopic($this->category, $this->author, 'Another question', 'Other text');

        $crawler = $this->get('/topic/' . $other->getId() . '/another-question');
        $token = $crawler->filter('form[action$="/reply"] input[name=_token]')->attr('value');
        $guard = $crawler->filter('input[name=_form_time]')->attr('value');

        $this->client->request('POST', 'http://sulu.lo/forum/topic/' . $this->topic->getId() . '/reply', ['body' => 'Reuse', '_token' => $token, '_form_time' => $guard]);
        $this->assertSame(403, $this->code());
    }

    public function testFilledHoneypotIsRejected(): void
    {
        $this->loginAs($this->createMember('writer'));
        $before = $this->em->getRepository(Post::class)->count([]);

        $crawler = $this->get('/topic/' . $this->topic->getId() . '/a-question');
        $form = $crawler->filter('button[name=action][value=save]')->form(['body' => 'Bot text', 'website_url' => 'http://spam.example']);
        $this->client->submit($form);

        $this->assertSame(403, $this->code());
        $this->assertSame($before, $this->em->getRepository(Post::class)->count([]));
    }

    public function testFormWithoutTimeStampIsRejected(): void
    {
        $this->loginAs($this->createMember('writer'));

        $crawler = $this->get('/topic/' . $this->topic->getId() . '/a-question');
        $token = $crawler->filter('form[action$="/reply"] input[name=_token]')->attr('value');
        $this->client->request('POST', 'http://sulu.lo/forum/topic/' . $this->topic->getId() . '/reply', ['body' => 'Hi there', '_token' => $token]);
        $this->assertSame(403, $this->code());
    }

    public function testOnlyTheAskerOrAModeratorCanMarkTheSolution(): void
    {
        $this->loginAs($this->answerAuthor);
        $this->get('/topic/' . $this->topic->getId() . '/a-question');
        $this->assertSame(0, $this->client->getCrawler()->filter('form[action$="/solve"]')->count());

        $crawler = $this->get('/topic/' . $this->topic->getId() . '/a-question');
        $token = $crawler->filter('form[action$="/reply"] input[name=_token]')->attr('value');
        $this->client->request('POST', 'http://sulu.lo/forum/topic/' . $this->topic->getId() . '/solve', ['post' => (string) $this->answer->getId(), '_token' => $token]);
        $this->assertSame(403, $this->code());

        $this->em->clear();
        $this->assertSame(TopicState::Open, $this->em->find(Topic::class, $this->topic->getId())?->getState());

        $this->loginAs($this->moderator);
        $this->get('/topic/' . $this->topic->getId() . '/a-question');
        $this->assertSame(1, $this->client->getCrawler()->filter('form[action$="/solve"]')->count());
    }

    public function testSolutionMustBelongToTheTopic(): void
    {
        $other = $this->forumService()->createTopic($this->category, $this->author, 'Other question', 'Other text');
        $foreignAnswer = $this->forumService()->reply($other, $this->answerAuthor, 'Answer elsewhere');

        $this->loginAs($this->author);
        $crawler = $this->get('/topic/' . $this->topic->getId() . '/a-question');
        $form = $crawler->filter('form[action$="/solve"] button')->form();
        $form->setValues([]);
        $values = $form->getPhpValues();
        $values['post'] = (string) $foreignAnswer->getId();
        $this->client->request('POST', $form->getUri(), $values);

        $this->assertSame(404, $this->code());
        $this->em->clear();
        $this->assertSame(TopicState::Open, $this->em->find(Topic::class, $this->topic->getId())?->getState());
    }

    public function testLockedTopicAcceptsNoReplyAndNoEditFromMembers(): void
    {
        $this->topic->setState(TopicState::Locked);
        $this->em->flush();

        $this->loginAs($this->answerAuthor);
        $this->get('/topic/' . $this->topic->getId() . '/a-question');
        $this->assertSame(200, $this->code());
        $this->assertSame(0, $this->client->getCrawler()->filter('form[action$="/reply"]')->count());

        $this->client->request('POST', 'http://sulu.lo/forum/topic/' . $this->topic->getId() . '/reply', ['body' => 'Late reply', '_token' => 'x']);
        $this->assertSame(403, $this->code());
        $this->get($this->editPath($this->answer));
        $this->assertSame(403, $this->code());
    }

    public function testClosedCategoryAcceptsNoNewTopicsFromMembers(): void
    {
        $this->category->setClosed(true);
        $this->em->flush();

        $this->loginAs($this->author);
        $this->get('/category/general/new');
        $this->assertSame(403, $this->code());

        $this->loginAs($this->moderator);
        $this->get('/category/general/new');
        $this->assertSame(200, $this->code());
    }

    public function testBannedMemberCanNotWrite(): void
    {
        $banned = $this->createMember('banned');
        $profile = $this->em->getRepository(\Manuxi\SuluForumBundle\Entity\MemberProfile::class)->findOneBy(['user' => $banned]);
        $profile?->ban(new \DateTimeImmutable('+1 day'), 'test');
        $this->em->flush();

        $this->loginAs($banned);
        $this->get('/category/general/new');
        $this->assertSame(403, $this->code());
        $this->client->request('POST', 'http://sulu.lo/forum/topic/' . $this->topic->getId() . '/reply', ['body' => 'Banned text', '_token' => 'x']);
        $this->assertSame(403, $this->code());

        // The ban ends: writing works again. (The kernel resets the entity manager after a request: load again.)
        $profile = $this->em->getRepository(\Manuxi\SuluForumBundle\Entity\MemberProfile::class)->findOneBy(['user' => $banned]);
        $profile?->unban();
        $this->em->flush();
        $this->get('/category/general/new');
        $this->assertSame(200, $this->code(), substr((string) $this->client->getResponse()->getContent(), 0, 1500));
    }

    public function testForumPagesAreNeverCachedPublicly(): void
    {
        foreach (['/', '/category/general', '/topic/' . $this->topic->getId() . '/a-question', '/profile'] as $path) {
            $this->get($path);
            $cacheControl = (string) $this->client->getResponse()->headers->get('Cache-Control');
            $this->assertStringContainsString('private', $cacheControl, $path);
            $this->assertStringContainsString('no-store', $cacheControl, $path);
            $this->assertStringNotContainsString('public', $cacheControl, $path);
            $this->assertStringNotContainsString('s-maxage', $cacheControl, $path);
        }
    }
}
