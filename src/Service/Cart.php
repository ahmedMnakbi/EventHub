<?php

namespace App\Service;

use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Exception\CartException;
use App\Repository\TicketTypeRepository;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Cart kept in the session, for a single event.
 *
 * Only the event id and the quantities are stored. Prices and remaining places are
 * always read from the database. The checks made here help the client: the final
 * check is made when the reservation is created, since places can sell out meanwhile.
 */
class Cart
{
    private const SESSION_KEY = 'cart';

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly TicketTypeRepository $ticketTypeRepository,
    ) {
    }

    /**
     * Adds places to the cart. A ticket of another event replaces the current cart.
     *
     * @return bool true when the cart of another event was replaced
     *
     * @throws CartException when the change is refused (the cart is then left untouched)
     */
    public function add(TicketType $ticketType, int $quantity): bool
    {
        if ($quantity < 1) {
            throw new CartException('Choisissez au moins une place.');
        }

        $eventId = $ticketType->getEvent()->getId();
        $replaced = !$this->isEmpty() && $this->read()['event'] !== $eventId;
        $quantities = $replaced ? [] : $this->read()['quantities'];
        $quantities[$ticketType->getId()] = ($quantities[$ticketType->getId()] ?? 0) + $quantity;

        $this->check($ticketType, $quantities);
        $this->write($eventId, $quantities);

        return $replaced;
    }

    /**
     * Sets the quantity of a ticket type that is already in the cart.
     *
     * @throws CartException when the change is refused (the cart is then left untouched)
     */
    public function update(TicketType $ticketType, int $quantity): void
    {
        ['event' => $eventId, 'quantities' => $quantities] = $this->read();
        if (!isset($quantities[$ticketType->getId()])) {
            throw new CartException('Ce billet n\'est plus dans votre panier.');
        }
        if ($quantity < 1) {
            throw new CartException('Choisissez au moins une place, ou retirez le billet du panier.');
        }

        $quantities[$ticketType->getId()] = $quantity;
        $this->check($ticketType, $quantities);
        $this->write($eventId, $quantities);
    }

    public function remove(int $ticketTypeId): void
    {
        ['event' => $eventId, 'quantities' => $quantities] = $this->read();
        unset($quantities[$ticketTypeId]);
        $this->write($eventId, $quantities);
    }

    public function clear(): void
    {
        $this->requestStack->getSession()->remove(self::SESSION_KEY);
    }

    public function isEmpty(): bool
    {
        return $this->read()['quantities'] === [];
    }

    public function getEventId(): ?int
    {
        return $this->read()['event'];
    }

    /** Number of places in the cart, shown in the menu of every page. */
    public function count(): int
    {
        return array_sum($this->read()['quantities']);
    }

    /** @return list<CartLine> */
    public function getLines(): array
    {
        ['event' => $eventId, 'quantities' => $quantities] = $this->read();
        if ($quantities === []) {
            return [];
        }

        $ticketTypes = $this->ticketTypeRepository->findForCart(array_keys($quantities));
        if (count($ticketTypes) < count($quantities)) {
            // An administrator deleted a ticket type meanwhile: forget it.
            $existing = array_flip(array_map(fn (TicketType $t) => $t->getId(), $ticketTypes));
            $this->write($eventId, array_intersect_key($quantities, $existing));
        }
        if ($ticketTypes === []) {
            return [];
        }

        $remaining = $this->ticketTypeRepository->getRemainingByEvent($ticketTypes[0]->getEvent());

        return array_map(
            fn (TicketType $t) => new CartLine($t, $quantities[$t->getId()], $remaining[$t->getId()]),
            $ticketTypes,
        );
    }

    /** @param list<CartLine> $lines */
    public function getTotal(array $lines): string
    {
        return array_reduce($lines, fn (string $sum, CartLine $line) => bcadd($sum, $line->getSubtotal(), 2), '0.00');
    }

    /** @param array<int, int> $quantities the cart as it would be after the change */
    private function check(TicketType $ticketType, array $quantities): void
    {
        /** @var Event $event */
        $event = $ticketType->getEvent();
        if (!$event->isBookable()) {
            throw new CartException('Les réservations sont fermées pour cet événement.');
        }

        $remaining = $this->ticketTypeRepository->getRemaining($ticketType);
        if ($remaining === 0) {
            throw new CartException(sprintf('Le billet « %s » est épuisé.', $ticketType->getName()));
        }
        if ($quantities[$ticketType->getId()] > $remaining) {
            throw new CartException(sprintf('Il ne reste que %d place(s) pour le billet « %s ».', $remaining, $ticketType->getName()));
        }

        if (array_sum($quantities) > Reservation::MAX_PLACES) {
            throw new CartException(sprintf('Une réservation est limitée à %d places.', Reservation::MAX_PLACES));
        }
    }

    /** @return array{event: int|null, quantities: array<int, int>} */
    private function read(): array
    {
        $empty = ['event' => null, 'quantities' => []];
        // Pages rendered without a session (command line, some error pages) see an empty cart.
        if (!$this->requestStack->getMainRequest()?->hasSession()) {
            return $empty;
        }

        return $this->requestStack->getSession()->get(self::SESSION_KEY, $empty);
    }

    /** @param array<int, int> $quantities */
    private function write(?int $eventId, array $quantities): void
    {
        if ($quantities === []) {
            $this->clear();

            return;
        }

        $this->requestStack->getSession()->set(self::SESSION_KEY, ['event' => $eventId, 'quantities' => $quantities]);
    }
}
