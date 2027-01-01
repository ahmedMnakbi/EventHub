<?php

namespace App\Service;

use App\Service\ticket\TicketIssuer;
use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\ReservationStatus;
use App\Exception\CartException;
use App\Exception\PaymentException;
use App\Exception\ReservationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/** Creates and cancels reservations. */
class ReservationService
{
    public function __construct(
        private readonly TicketIssuer $ticketIssuer,
        private readonly EntityManagerInterface $entityManager,
        private readonly Cart $cart,
        private readonly PaymentService $paymentService,
    ) {
    }

    /**
     * Turns the cart into a reservation.
     *
     * Overselling is prevented by locking the row of the event (SELECT ... FOR UPDATE):
     * a second client reserving the same event waits here until the first transaction ends,
     * and only then counts the remaining places. The lock must stay the first query of the
     * transaction, otherwise the count could be made on data read before the wait.
     *
     * @throws CartException when the reservation is refused (nothing is saved, the cart is kept)
     */
    public function createFromCart(User $user): Reservation
    {
        $eventId = $this->cart->getEventId();
        if ($eventId === null) {
            throw new CartException('Votre panier est vide.');
        }

        $this->entityManager->beginTransaction();
        try {
            $event = $this->entityManager->find(Event::class, $eventId, LockMode::PESSIMISTIC_WRITE);
            $reservation = $this->build($user, $event);
            $this->entityManager->persist($reservation);
            $this->entityManager->flush();
            // Free reservations are already confirmed here.
            $this->ticketIssuer->issue($reservation);
            $this->entityManager->flush();
            $this->entityManager->commit();
        } catch (\Throwable $e) {
            $this->entityManager->rollback();

            throw $e;
        }

        // Only once everything is saved.
        $this->cart->clear();

        return $reservation;
    }

    /**
     * Cancels a reservation, and refunds it if it was paid. Its places are on sale again at once,
     * since sold places are calculated.
     *
     * @throws ReservationException when it is too late
     * @throws PaymentException     when the payment cannot be refunded or stopped (nothing is cancelled)
     */
    public function cancel(Reservation $reservation): void
    {
        $this->entityManager->beginTransaction();
        try {
            $this->entityManager->refresh($reservation, LockMode::PESSIMISTIC_WRITE);
            if (!$reservation->isCancellable()) {
                throw new ReservationException($reservation->isCancelled()
                    ? 'Cette réservation est déjà annulée.'
                    : 'L\'événement a commencé : la réservation ne peut plus être annulée.');
            }
            $this->paymentService->release($reservation);
            $reservation->setStatus(ReservationStatus::Cancelled);
            $this->entityManager->flush();
            $this->entityManager->commit();
        } catch (\Throwable $e) {
            $this->entityManager->rollback();

            throw $e;
        }
    }

    /** Checks everything again on current data: the cart may be hours old. */
    private function build(User $user, ?Event $event): Reservation
    {
        $expectedPlaces = $this->cart->count();
        $lines = $this->cart->getLines();
        if (array_sum(array_map(fn (CartLine $line) => $line->quantity, $lines)) !== $expectedPlaces) {
            throw new CartException('Un billet de votre panier n\'est plus en vente : vérifiez votre panier.');
        }
        if ($event === null || !$event->isBookable()) {
            throw new CartException('Les réservations sont fermées pour cet événement.');
        }

        $reservation = new Reservation($user);
        foreach ($lines as $line) {
            if (!$line->isAvailable()) {
                throw new CartException($line->remaining === 0
                    ? sprintf('Le billet « %s » est épuisé.', $line->ticketType->getName())
                    : sprintf('Il ne reste que %d place(s) pour le billet « %s ».', $line->remaining, $line->ticketType->getName()));
            }
            // The price is copied from the database by ReservationItem.
            $reservation->addItem($line->ticketType, $line->quantity);
        }

        // Nothing to pay: no payment will confirm it later.
        if (bccomp($reservation->getTotal(), '0', 2) === 0) {
            $reservation->setStatus(ReservationStatus::Confirmed);
        }

        return $reservation;
    }
}
