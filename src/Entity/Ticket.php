<?php

namespace App\Entity;

use App\Repository\TicketRepository;
use Doctrine\ORM\Mapping as ORM;

/** One place of a confirmed reservation. */
#[ORM\Entity(repositoryClass: TicketRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_ticket_item_position', columns: ['reservation_item_id', 'position'])]
class Ticket
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private ReservationItem $reservationItem,
        /** 1 to the quantity of the line: the database refuses a second ticket for the same place. */
        #[ORM\Column]
        private int $position,
        #[ORM\Column(length: 40, unique: true)]
        private string $serial,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReservationItem(): ReservationItem
    {
        return $this->reservationItem;
    }

    public function getSerial(): string
    {
        return $this->serial;
    }
}
