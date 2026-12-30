<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Repository;

use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Manuxi\SuluForumBundle\Entity\Category;
use Manuxi\SuluForumBundle\Model\Visibility;

/**
 * @extends ServiceEntityRepository<Category>
 */
class CategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Category::class);
    }

    /**
     * @return list<Category>
     */
    public function findRoots(?string $webspaceKey, ?string $locale): array
    {
        $qb = $this->createQueryBuilder('c')
            ->where('c.parent IS NULL')
            ->orderBy('c.position', 'ASC')
            ->addOrderBy('c.name', 'ASC');
        $this->scope($qb, $webspaceKey, $locale);

        /** @var list<Category> $result */
        $result = $qb->getQuery()->getResult();

        return $result;
    }

    /**
     * @return list<Category>
     */
    public function findChildren(Category $parent): array
    {
        /** @var list<Category> $result */
        $result = $this->createQueryBuilder('c')
            ->where('c.parent = :parent')
            ->setParameter('parent', $parent)
            ->orderBy('c.position', 'ASC')
            ->addOrderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();

        return $result;
    }

    public function findOneBySlug(?string $webspaceKey, ?string $locale, string $slug): ?Category
    {
        $qb = $this->createQueryBuilder('c')
            ->where('c.slug = :slug')
            ->setParameter('slug', $slug)
            ->setMaxResults(1);
        $this->scope($qb, $webspaceKey, $locale);

        $result = $qb->getQuery()->getOneOrNullResult();

        return $result instanceof Category ? $result : null;
    }

    /**
     * Counts of visible content per category: topics, posts (first posts included) and the latest activity.
     *
     * @param list<Category> $categories
     *
     * @return array<int, array{topics: int, posts: int, lastPostAt: ?DateTimeImmutable}>
     */
    public function getStatistics(array $categories): array
    {
        $ids = array_values(array_filter(array_map(static fn (Category $c): ?int => $c->getId(), $categories)));
        $stats = [];
        foreach ($ids as $id) {
            $stats[$id] = ['topics' => 0, 'posts' => 0, 'lastPostAt' => null];
        }
        if ([] === $ids) {
            return $stats;
        }

        /** @var list<array{category: int|string, topics: int|string, replies: int|string|null, last: ?string}> $rows */
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(t.category) AS category', 'COUNT(t.id) AS topics', 'SUM(t.replyCount) AS replies', 'MAX(t.lastPostAt) AS last')
            ->from(\Manuxi\SuluForumBundle\Entity\Topic::class, 't')
            ->where('t.category IN (:ids)')
            ->andWhere('t.visibility = :visible')
            ->groupBy('t.category')
            ->setParameter('ids', $ids)
            ->setParameter('visible', Visibility::Visible)
            ->getQuery()
            ->getArrayResult();

        foreach ($rows as $row) {
            $topics = (int) $row['topics'];
            $stats[(int) $row['category']] = [
                'topics' => $topics,
                'posts' => $topics + (int) $row['replies'],
                'lastPostAt' => null !== $row['last'] ? new DateTimeImmutable($row['last']) : null,
            ];
        }

        return $stats;
    }

    private function scope(\Doctrine\ORM\QueryBuilder $qb, ?string $webspaceKey, ?string $locale): void
    {
        if (null !== $webspaceKey) {
            $qb->andWhere('c.webspaceKey = :webspace')->setParameter('webspace', $webspaceKey);
        }
        if (null !== $locale) {
            $qb->andWhere('c.locale = :locale')->setParameter('locale', $locale);
        }
    }
}
