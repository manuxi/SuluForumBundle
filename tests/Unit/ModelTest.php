<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Tests\Unit;

use DateTimeImmutable;
use InvalidArgumentException;
use Manuxi\SuluForumBundle\Entity\Category;
use Manuxi\SuluForumBundle\Entity\MemberProfile;
use Manuxi\SuluForumBundle\Model\TopicSort;
use Manuxi\SuluForumBundle\Model\Visibility;
use Manuxi\SuluForumBundle\Repository\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sulu\Component\Security\Authentication\UserInterface;

class ModelTest extends TestCase
{
    public function testOnlyVisibleIsPublic(): void
    {
        $this->assertTrue(Visibility::Visible->isPublic());
        $this->assertFalse(Visibility::Pending->isPublic());
        $this->assertFalse(Visibility::Hidden->isPublic());
        $this->assertFalse(Visibility::Deleted->isPublic());
    }

    public function testSortFromRequestOnlyKnowsTheFixedList(): void
    {
        $this->assertSame(TopicSort::Views, TopicSort::fromRequest('views'));
        $this->assertSame(TopicSort::Latest, TopicSort::fromRequest('nonsense'));
        $this->assertSame(TopicSort::Latest, TopicSort::fromRequest(null));
        $this->assertSame(TopicSort::Latest, TopicSort::fromRequest(['views']));
        $this->assertSame(TopicSort::Latest, TopicSort::fromRequest(5));
    }

    public function testEverySortUsesFixedDqlFieldsOnly(): void
    {
        foreach (TopicSort::cases() as $sort) {
            foreach ($sort->orderBy() as $field => $direction) {
                $this->assertMatchesRegularExpression('/^t\.[a-zA-Z]+$/', $field);
                $this->assertContains($direction, ['ASC', 'DESC']);
            }
            $this->assertSame('t.pinned', array_key_first($sort->orderBy()), 'pinned topics come first');
        }
    }

    /**
     * @return iterable<string, array{mixed, int, int, int}>
     */
    public static function pages(): iterable
    {
        yield 'first by default' => [null, 100, 20, 1];
        yield 'valid' => ['3', 100, 20, 3];
        yield 'int' => [2, 100, 20, 2];
        yield 'zero' => ['0', 100, 20, 1];
        yield 'negative' => ['-4', 100, 20, 1];
        yield 'too big' => ['9999', 100, 20, 5];
        yield 'text' => ['abc', 100, 20, 1];
        yield 'array' => [['1'], 100, 20, 1];
        yield 'empty list' => ['5', 0, 20, 1];
        yield 'overflow' => ['99999999999999999999999', 100, 20, 5];
    }

    #[DataProvider('pages')]
    public function testPageNumbersAreClamped(mixed $requested, int $total, int $perPage, int $expected): void
    {
        $this->assertSame($expected, Page::normalize($requested, $total, $perPage));
    }

    public function testPage(): void
    {
        $page = new Page(['a'], 2, 20, 45);

        $this->assertSame(3, $page->pages);
        $this->assertTrue($page->hasPrevious());
        $this->assertTrue($page->hasNext());
        $this->assertSame(1, (new Page([], 1, 20, 0))->pages);
    }

    public function testCategoriesHaveTwoLevelsAtMost(): void
    {
        $root = new Category('ws', 'de', 'Root', 'root');
        $child = (new Category('ws', 'de', 'Child', 'child'))->setParent($root);

        $this->assertSame($root, $child->getParent());
        $this->expectException(InvalidArgumentException::class);
        (new Category('ws', 'de', 'Grandchild', 'grandchild'))->setParent($child);
    }

    public function testBanEndsByItself(): void
    {
        $profile = new MemberProfile($this->createStub(UserInterface::class), 'Someone');
        $now = new DateTimeImmutable('2026-06-01 12:00:00');

        $this->assertFalse($profile->isBanned($now));

        $profile->ban(new DateTimeImmutable('2026-06-02 12:00:00'), 'spam');
        $this->assertTrue($profile->isBanned($now));
        $this->assertFalse($profile->isBanned(new DateTimeImmutable('2026-06-02 12:00:01')));
        $this->assertSame('spam', $profile->getBanReason());

        $profile->unban();
        $this->assertFalse($profile->isBanned($now));
        $this->assertNull($profile->getBanReason());
    }
}
