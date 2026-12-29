<?php

namespace App\Repository;

use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\ReservationItem;
use App\Entity\TicketType;
use App\Enum\ReservationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TicketType>
 */
class TicketTypeRepository extends ServiceEntityRepository
{
    /** Which reservations (r) hold their places. */
    private const HOLDS_PLACES = 'r.status = :confirmed OR (r.status = :pending AND r.createdAt > :limit)';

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

    /** Places still on sale: quantity − places held by the reservations. */
    public function getRemaining(TicketType $type): int
    {
        return max(0, (int) $type->getQuantity() - $this->getSold($type));
    }

    /** Places held by the reservations: neither cancelled, nor left unpaid for too long. */
    public function getSold(TicketType $type): int
    {
        return (int) $this->getEntityManager()->createQueryBuilder()
            ->select('COALESCE(SUM(i.quantity), 0)')
            ->from(ReservationItem::class, 'i')
            ->innerJoin('i.reservation', 'r')
            ->where('i.ticketType = :type')
            ->andWhere(self::HOLDS_PLACES)
            ->setParameter('type', $type)
            ->setParameter('confirmed', ReservationStatus::Confirmed)
            ->setParameter('pending', ReservationStatus::Pending)
            ->setParameter('limit', Reservation::getExpiryLimit(), Types::DATETIME_IMMUTABLE)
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
            ->andWhere(self::HOLDS_PLACES)
            ->groupBy('i.ticketType')
            ->setParameter('event', $event)
            ->setParameter('confirmed', ReservationStatus::Confirmed)
            ->setParameter('pending', ReservationStatus::Pending)
            ->setParameter('limit', Reservation::getExpiryLimit(), Types::DATETIME_IMMUTABLE)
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
