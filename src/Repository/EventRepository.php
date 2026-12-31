<?php

namespace App\Repository;

use App\Entity\Event;
use App\Enum\EventStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Event>
 */
class EventRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Event::class);
    }

    /**
     * Query used by the admin list. Every user value goes through a bound parameter.
     * Category and venue are fetched in the same query (no N+1).
     */
    public function createAdminListQueryBuilder(?string $search, ?int $categoryId, ?EventStatus $status): QueryBuilder
    {
        $qb = $this->createQueryBuilder('e')
            ->addSelect('c', 'v')
            ->innerJoin('e.category', 'c')
            ->innerJoin('e.venue', 'v')
            ->orderBy('e.startAt', 'DESC');

        if ($search !== null && trim($search) !== '') {
            $qb->andWhere('e.title LIKE :q OR v.name LIKE :q OR v.city LIKE :q')
               ->setParameter('q', SearchHelper::likeContains($search));
        }

        if ($categoryId !== null) {
            $qb->andWhere('c.id = :category')->setParameter('category', $categoryId);
        }

        if ($status !== null) {
            $qb->andWhere('e.status = :status')->setParameter('status', $status);
        }

        return $qb;
    }

    public const SORTS = [
        'date' => ['e.startAt', 'ASC'],
        'date_desc' => ['e.startAt', 'DESC'],
        'titre' => ['e.title', 'ASC'],
        'prix' => ['minPrice', 'ASC'],
    ];

    /** Published and not finished: the only events a visitor may list. */
    private function createUpcomingQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->addSelect('c', 'v')
            ->innerJoin('e.category', 'c')
            ->innerJoin('e.venue', 'v')
            ->andWhere('e.status = :status')->setParameter('status', EventStatus::Published)
            ->andWhere('e.endAt >= :now')->setParameter('now', new \DateTimeImmutable());
    }

    public function createCatalogueQueryBuilder(
        string $search, int $categoryId, string $city,
        ?\DateTimeImmutable $from, ?\DateTimeImmutable $to, ?float $maxPrice, string $sort,
    ): QueryBuilder {
        $qb = $this->createUpcomingQueryBuilder();

        if ($search !== '') {
            $qb->andWhere('e.title LIKE :q OR e.description LIKE :q')
               ->setParameter('q', SearchHelper::likeContains($search));
        }
        if ($categoryId > 0) {
            $qb->andWhere('c.id = :category')->setParameter('category', $categoryId);
        }
        if ($city !== '') {
            $qb->andWhere('v.city = :city')->setParameter('city', $city);
        }
        // An event matches the period if it overlaps it.
        if ($from !== null) {
            $qb->andWhere('e.endAt >= :from')->setParameter('from', $from);
        }
        if ($to !== null) {
            $qb->andWhere('e.startAt < :to')->setParameter('to', $to->modify('+1 day'));
        }
        if ($maxPrice !== null) {
            $qb->andWhere('EXISTS (SELECT t.id FROM App\\Entity\\TicketType t WHERE t.event = e AND t.price <= :price)')
               ->setParameter('price', $maxPrice);
        }

        // The column never comes from the request: only a key of SORTS does.
        [$column, $direction] = self::SORTS[$sort] ?? self::SORTS['date'];
        if ($column === 'minPrice') {
            $qb->addSelect('(SELECT MIN(p.price) FROM App\\Entity\\TicketType p WHERE p.event = e) AS HIDDEN minPrice');
        }

        return $qb->orderBy($column, $direction)->addOrderBy('e.id', 'ASC');
    }

    /** @return list<Event> */
    public function findLatestUpcoming(int $limit = 3): array
    {
        return $this->createUpcomingQueryBuilder()
            ->orderBy('e.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    /** @return list<string> */
    public function findUpcomingCities(): array
    {
        return $this->createUpcomingQueryBuilder()
            ->select('DISTINCT v.city')
            ->orderBy('v.city', 'ASC')
            ->getQuery()->getSingleColumnResult();
    }
}
