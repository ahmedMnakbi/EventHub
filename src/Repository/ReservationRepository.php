<?php

namespace App\Repository;

use App\Entity\Reservation;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Reservation>
 */
class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    /** Reservations of a client, newest first, with everything the list shows (no N+1). */
    public function createUserListQueryBuilder(User $user): QueryBuilder
    {
        return $this->createQueryBuilder('r')
            ->addSelect('i', 't', 'e', 'v')
            ->innerJoin('r.items', 'i')
            ->innerJoin('i.ticketType', 't')
            ->innerJoin('t.event', 'e')
            ->innerJoin('e.venue', 'v')
            ->where('r.user = :user')
            ->setParameter('user', $user)
            ->orderBy('r.createdAt', 'DESC')
            ->addOrderBy('r.id', 'DESC');
    }
}
