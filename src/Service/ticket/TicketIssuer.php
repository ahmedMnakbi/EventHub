<?php

namespace App\Service\ticket;

use App\Entity\Reservation;
use App\Entity\Ticket;
use App\Enum\ReservationStatus;
use App\Repository\TicketRepository;
use Doctrine\ORM\EntityManagerInterface;

final class TicketIssuer
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TicketRepository $tickets,
        private readonly TicketSerialGenerator $serials,
    ) {
    }

    /**
     * One ticket per place of a confirmed reservation, only once.
     * Must be called in a transaction that has locked or just created the reservation; the caller flushes.
     */
    public function issue(Reservation $reservation): void
    {
        if ($reservation->getStatus() !== ReservationStatus::Confirmed || $this->tickets->findByReservation($reservation) !== []) {
            return;
        }

        foreach ($reservation->getItems() as $item) {
            for ($position = 1; $position <= $item->getQuantity(); ++$position) {
                $this->entityManager->persist(new Ticket($item, $position, $this->serials->generate()));
            }
        }
    }
}
