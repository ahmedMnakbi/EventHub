<?php

namespace App\Repository;

use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\ReservationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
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

    /** Cancels the reservations left unpaid for too long. Returns their number. */
    public function cancelExpired(): int
    {
        // A single query with the status in its condition: a payment confirmed meanwhile is never lost.
        return $this->createQueryBuilder('r')
            ->update()
            ->set('r.status', ':cancelled')
            ->where('r.status = :pending')
            ->andWhere('r.createdAt <= :limit')
            ->setParameter('cancelled', ReservationStatus::Cancelled)
            ->setParameter('pending', ReservationStatus::Pending)
            ->setParameter('limit', Reservation::getExpiryLimit(), Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->execute();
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
