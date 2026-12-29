<?php

namespace App\Repository;

use App\Entity\Event;
use App\Entity\ReservationItem;
use App\Entity\TicketType;
use App\Enum\ReservationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TicketType>
 */
class TicketTypeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TicketType::class);
    }

    /**
     * Ticket types with their event, venue and zone, in a single query.
     * Always reads the current data, even for entities that are already loaded.
     *
     * @param list<int> $ids
     *
     * @return list<TicketType>
     */
    public function findForCart(array $ids): array
    {
        return $this->createQueryBuilder('t')
            ->addSelect('e', 'v', 'z')
            ->innerJoin('t.event', 'e')
            ->innerJoin('e.venue', 'v')
            ->innerJoin('t.zone', 'z')
            ->where('t.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->orderBy('t.price', 'ASC')
            ->addOrderBy('t.id', 'ASC')
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }

    /** Places still on sale: quantity − tickets of the reservations that are not cancelled. */
    public function getRemaining(TicketType $type): int
    {
        return max(0, (int) $type->getQuantity() - $this->getSold($type));
    }

    /** Tickets of the reservations that are not cancelled. */
    public function getSold(TicketType $type): int
    {
        return (int) $this->getEntityManager()->createQueryBuilder()
            ->select('COALESCE(SUM(i.quantity), 0)')
            ->from(ReservationItem::class, 'i')
            ->innerJoin('i.reservation', 'r')
            ->where('i.ticketType = :type')
            ->andWhere('r.status != :cancelled')
            ->setParameter('type', $type)
            ->setParameter('cancelled', ReservationStatus::Cancelled)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Same calculation for all the ticket types of an event, in a single query (no N+1).
     *
     * @return array<int, int> ticket type id => remaining places
     */
    public function getRemainingByEvent(Event $event): array
    {
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(i.ticketType) AS typeId', 'SUM(i.quantity) AS sold')
            ->from(ReservationItem::class, 'i')
            ->innerJoin('i.reservation', 'r')
            ->innerJoin('i.ticketType', 't')
            ->where('t.event = :event')
            ->andWhere('r.status != :cancelled')
            ->groupBy('i.ticketType')
            ->setParameter('event', $event)
            ->setParameter('cancelled', ReservationStatus::Cancelled)
            ->getQuery()
            ->getArrayResult();
        $sold = array_column($rows, 'sold', 'typeId');

        $remaining = [];
        foreach ($event->getTicketTypes() as $type) {
            $id = (int) $type->getId();
            $remaining[$id] = max(0, (int) $type->getQuantity() - (int) ($sold[$id] ?? 0));
        }

        return $remaining;
    }
}
