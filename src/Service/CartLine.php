<?php

namespace App\Service;

use App\Entity\TicketType;

/** Line of the cart, with the current price and remaining places read from the database. */
final readonly class CartLine
{
    public function __construct(
        public TicketType $ticketType,
        public int $quantity,
        public int $remaining,
    ) {
    }

    public function getSubtotal(): string
    {
        return bcmul((string) $this->ticketType->getPrice(), (string) $this->quantity, 2);
    }

    public function isAvailable(): bool
    {
        return $this->quantity <= $this->remaining;
    }
}
