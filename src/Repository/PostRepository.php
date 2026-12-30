<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Manuxi\SuluForumBundle\Entity\Post;
use Manuxi\SuluForumBundle\Entity\Topic;
use Manuxi\SuluForumBundle\Model\Visibility;
use Sulu\Component\Security\Authentication\UserInterface;

/**
 * Every method of this class that serves the public website only returns visible posts.
 *
 * @extends ServiceEntityRepository<Post>
 */
class PostRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Post::class);
    }

    /**
     * @return Page<Post>
     */
    public function paginatePublicByTopic(Topic $topic, mixed $requestedPage, int $perPage): Page
    {
        $total = (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.topic = :topic')
            ->andWhere('p.visibility = :visible')
            ->setParameter('topic', $topic)
            ->setParameter('visible', Visibility::Visible)
            ->getQuery()
            ->getSingleScalarResult();

        $page = Page::normalize($requestedPage, $total, $perPage);

        /** @var list<Post> $items */
        $items = $this->createQueryBuilder('p')
            ->where('p.topic = :topic')
            ->andWhere('p.visibility = :visible')
            ->setParameter('topic', $topic)
            ->setParameter('visible', Visibility::Visible)
            ->orderBy('p.createdAt', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage)
            ->getQuery()
            ->getResult();

        return new Page($items, $page, $perPage, $total);
    }

    public function findPublic(int $id): ?Post
    {
        $post = $this->find($id);

        return $post instanceof Post && Visibility::Visible === $post->getVisibility() ? $post : null;
    }

    /**
     * A visible post of the given topic, for example to pick the best answer.
     */
    public function findPublicInTopic(Topic $topic, int $id): ?Post
    {
        $post = $this->findPublic($id);

        return null !== $post && $post->getTopic()->getId() === $topic->getId() ? $post : null;
    }

    public function countByAuthorSince(UserInterface $author, \DateTimeImmutable $since): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.author = :author')
            ->andWhere('p.createdAt >= :since')
            ->setParameter('author', $author)
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countTopicsByAuthorSince(UserInterface $author, \DateTimeImmutable $since): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.author = :author')
            ->andWhere('p.first = true')
            ->andWhere('p.createdAt >= :since')
            ->setParameter('author', $author)
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findLatestCreatedAtByAuthor(UserInterface $author): ?\DateTimeImmutable
    {
        $value = $this->createQueryBuilder('p')
            ->select('MAX(p.createdAt)')
            ->where('p.author = :author')
            ->setParameter('author', $author)
            ->getQuery()
            ->getSingleScalarResult();

        return null !== $value ? new \DateTimeImmutable((string) $value) : null;
    }

    /**
     * Number of visible posts which come before the given one in its topic (0 for the first), to find its page.
     */
    public function countPublicBefore(Post $post): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.topic = :topic')
            ->andWhere('p.visibility = :visible')
            ->andWhere('p.createdAt < :created OR (p.createdAt = :created AND p.id < :id)')
            ->setParameter('topic', $post->getTopic())
            ->setParameter('visible', Visibility::Visible)
            ->setParameter('created', $post->getCreatedAt())
            ->setParameter('id', $post->getId())
            ->getQuery()
            ->getSingleScalarResult();
    }
}
