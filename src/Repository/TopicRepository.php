<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Manuxi\SuluForumBundle\Entity\Category;
use Manuxi\SuluForumBundle\Entity\Topic;
use Manuxi\SuluForumBundle\Model\TopicSort;
use Manuxi\SuluForumBundle\Model\Visibility;

/**
 * Every method of this class that serves the public website only returns visible topics.
 *
 * @extends ServiceEntityRepository<Topic>
 */
class TopicRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Topic::class);
    }

    /**
     * @return Page<Topic>
     */
    public function paginatePublicByCategory(Category $category, TopicSort $sort, mixed $requestedPage, int $perPage): Page
    {
        $total = (int) $this->createQueryBuilder('t')
            ->select('COUNT(t.id)')
            ->where('t.category = :category')
            ->andWhere('t.visibility = :visible')
            ->setParameter('category', $category)
            ->setParameter('visible', Visibility::Visible)
            ->getQuery()
            ->getSingleScalarResult();

        $page = Page::normalize($requestedPage, $total, $perPage);

        $qb = $this->createQueryBuilder('t')
            ->where('t.category = :category')
            ->andWhere('t.visibility = :visible')
            ->setParameter('category', $category)
            ->setParameter('visible', Visibility::Visible)
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);
        foreach ($sort->orderBy() as $field => $direction) {
            $qb->addOrderBy($field, $direction);
        }

        /** @var list<Topic> $items */
        $items = array_values(iterator_to_array(new Paginator($qb, false), false));

        return new Page($items, $page, $perPage, $total);
    }

    public function findPublic(int $id): ?Topic
    {
        $topic = $this->find($id);

        return $topic instanceof Topic && Visibility::Visible === $topic->getVisibility() ? $topic : null;
    }

    /**
     * Visible topics attached to a foreign content, newest activity first.
     *
     * @return list<Topic>
     */
    public function findPublicBySubject(string $type, string $id, int $limit = 20): array
    {
        /** @var list<Topic> $result */
        $result = $this->createQueryBuilder('t')
            ->where('t.subjectType = :type')
            ->andWhere('t.subjectId = :id')
            ->andWhere('t.visibility = :visible')
            ->setParameter('type', $type)
            ->setParameter('id', $id)
            ->setParameter('visible', Visibility::Visible)
            ->orderBy('t.lastPostAt', 'DESC')
            ->setMaxResults(max(1, min(100, $limit)))
            ->getQuery()
            ->getResult();

        return $result;
    }
}
