<?php

namespace App\Repository;

use App\Entity\Event;
use App\Entity\ReservationItem;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ReservationItem>
 */
class ReservationItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ReservationItem::class);
    }

    /** Cancelled reservations count too: they stay in the history of the client. */
    public function isEventReserved(Event $event): bool
    {
        return (int) $this->createQueryBuilder('i')
            ->select('COUNT(i.id)')
            ->innerJoin('i.ticketType', 't')
            ->where('t.event = :event')
            ->setParameter('event', $event)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }
}
