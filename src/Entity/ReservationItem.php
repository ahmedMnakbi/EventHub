<?php

namespace App\Entity;

use App\Repository\ReservationItemRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Line of a reservation: a quantity of one ticket type. Created by Reservation::addItem(). */
#[ORM\Entity(repositoryClass: ReservationItemRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_reservation_item_ticket_type', columns: ['reservation_id', 'ticket_type_id'])]
class ReservationItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $quantity;

    /** Copy of the price at reservation time: a later price change does not affect it. */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    private string $unitPrice;

    #[ORM\ManyToOne(inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Reservation $reservation;

    /** No cascade: the database refuses to delete a ticket type that has been reserved. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private TicketType $ticketType;

    public function __construct(Reservation $reservation, TicketType $ticketType, int $quantity)
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité doit être supérieure à 0.');
        }

        $this->reservation = $reservation;
        $this->ticketType = $ticketType;
        $this->quantity = $quantity;
        $this->unitPrice = (string) $ticketType->getPrice();
    }

    public function getSubtotal(): string
    {
        return bcmul($this->unitPrice, (string) $this->quantity, 2);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getUnitPrice(): string
    {
        return $this->unitPrice;
    }

    public function getReservation(): Reservation
    {
        return $this->reservation;
    }

    public function getTicketType(): TicketType
    {
        return $this->ticketType;
    }
}
