<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Repository;

/**
 * One page of a list.
 *
 * @template T
 */
final class Page
{
    public readonly int $pages;

    /**
     * @param list<T> $items
     */
    public function __construct(
        public readonly array $items,
        public readonly int $page,
        public readonly int $perPage,
        public readonly int $total,
    ) {
        $this->pages = max(1, (int) ceil($total / max(1, $perPage)));
    }

    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    public function hasNext(): bool
    {
        return $this->page < $this->pages;
    }

    /**
     * Page numbers must be sane before they reach the query: at least 1, at most the last page.
     */
    public static function normalize(mixed $requested, int $total, int $perPage): int
    {
        $page = \is_scalar($requested) && is_numeric((string) $requested) ? (int) $requested : 1;
        $pages = max(1, (int) ceil($total / max(1, $perPage)));

        return min(max(1, $page), $pages);
    }
}
