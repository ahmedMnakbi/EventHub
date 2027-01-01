<?php

namespace App\Repository;

use App\Entity\Reservation;
use App\Entity\Ticket;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Ticket>
 */
class TicketRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Ticket::class);
    }

    /** @return list<Ticket> */
    public function findByReservation(Reservation $reservation): array
    {
        return $this->createQueryBuilder('t')
            ->innerJoin('t.reservationItem', 'i')
            ->where('i.reservation = :reservation')
            ->setParameter('reservation', $reservation)
            ->orderBy('t.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
