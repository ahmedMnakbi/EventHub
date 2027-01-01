<?php

namespace App\Service;

use App\Entity\Payment;
use App\Entity\Reservation;
use App\Entity\ReservationItem;
use App\Enum\PaymentStatus;
use App\Enum\ReservationStatus;
use App\Exception\PaymentException;
use App\Repository\PaymentRepository;
use App\Repository\TicketTypeRepository;
use App\Service\ticket\TicketIssuer;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Payment of the reservations.
 *
 * Each change locks the row of the reservation first, so that a payment, a cancellation
 * and a webhook call on the same reservation are always handled one after the other.
 */
class PaymentService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PaymentGateway $gateway,
        private readonly PaymentRepository $paymentRepository,
        private readonly TicketTypeRepository $ticketTypeRepository,
        private readonly LoggerInterface $logger,
        private readonly TicketIssuer $ticketIssuer,
        #[Autowire(env: 'STRIPE_CURRENCY')]
        private readonly string $currency,
    ) {
    }

    /**
     * Address of the Stripe page where the client pays.
     *
     * @throws PaymentException
     */
    public function start(Reservation $reservation, string $successUrl, string $cancelUrl): string
    {
        return $this->transaction(function () use ($reservation, $successUrl, $cancelUrl): string {
            $this->entityManager->refresh($reservation, LockMode::PESSIMISTIC_WRITE);
            $payment = $this->findPayment($reservation);

            // A page already exists: always go back to it, so the client cannot pay twice.
            if ($payment !== null && $reservation->getStatus() === ReservationStatus::Pending) {
                $session = $this->gateway->getSession($payment->getStripeSessionId());

                if ($session->open && $session->url !== null) {
                    return $session->url;
                }

                throw new PaymentException($session->complete ? 'Votre paiement est en cours de confirmation.' : 'Le délai de paiement est dépassé.');
            }
            if (!$reservation->isPayable()) {
                throw new PaymentException('Cette réservation ne peut plus être payée.');
            }

            $session = $this->gateway->createSession($reservation, $this->currency, $successUrl, $cancelUrl);
            $this->entityManager->persist(new Payment($reservation, $session->id, $this->currency));

            return $session->url ?? throw new PaymentException('Le délai de paiement est dépassé.');
        });
    }

    /** Called by the signed webhook only. Stripe can send the same event several times. */
    public function confirm(string $sessionId, int $amountInCents, string $currency): void
    {
        $payment = $this->paymentRepository->findOneBy(['stripeSessionId' => $sessionId]);
        if ($payment === null) {
            $this->logger->warning('Paid Stripe session unknown here: {id}', ['id' => $sessionId]);

            return;
        }
        if ($payment->getAmountInCents() !== $amountInCents || $payment->getCurrency() !== $currency) {
            $this->logger->critical('Stripe session {id}: the amount paid is not the amount due.', ['id' => $sessionId]);

            return;
        }

        $reservation = $payment->getReservation();
        // Loaded before the transaction: the lock must be its first query (see ReservationService).
        $event = $reservation->getEvent();
        $this->transaction(function () use ($payment, $reservation, $event): void {
            // Same lock as a new reservation: the places are counted below.
            $this->entityManager->lock($event, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($reservation, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($payment);
            if (!in_array($payment->getStatus(), [PaymentStatus::Pending, PaymentStatus::Failed], true)) {
                return;
            }

            $payment->markPaid();
            $reservation->setStatus($this->canConfirm($reservation) ? ReservationStatus::Confirmed : ReservationStatus::Cancelled);
            $this->ticketIssuer->issue($reservation);
        });

        // Paid too late (reservation cancelled, places sold to someone else): give the money back.
        // If Stripe fails here, the webhook answers with an error and Stripe calls it again.
        if ($reservation->isCancelled() && $payment->getStatus() === PaymentStatus::Paid) {
            $this->gateway->refund($sessionId);
            $payment->setStatus(PaymentStatus::Refunded);
            $this->entityManager->flush();
        }
    }

    /** The payment page closed without payment: the places are on sale again. */
    public function expire(string $sessionId): void
    {
        $payment = $this->paymentRepository->findOneBy(['stripeSessionId' => $sessionId]);
        if ($payment === null) {
            return;
        }

        $reservation = $payment->getReservation();
        $this->transaction(function () use ($payment, $reservation): void {
            $this->entityManager->refresh($reservation, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($payment);
            if ($payment->getStatus() !== PaymentStatus::Pending) {
                return;
            }

            $payment->setStatus(PaymentStatus::Failed);
            if ($reservation->getStatus() === ReservationStatus::Pending) {
                $reservation->setStatus(ReservationStatus::Cancelled);
            }
        });
    }

    /**
     * Before a cancellation: refunds what was paid, or closes the payment page.
     * Must be called in a transaction that has locked the reservation.
     *
     * @throws PaymentException when the reservation must not be cancelled now
     */
    public function release(Reservation $reservation): void
    {
        $payment = $this->findPayment($reservation);
        if ($payment?->getStatus() === PaymentStatus::Paid) {
            $this->gateway->refund($payment->getStripeSessionId());
            $payment->setStatus(PaymentStatus::Refunded);
        } elseif ($payment?->getStatus() === PaymentStatus::Pending) {
            $session = $this->gateway->getSession($payment->getStripeSessionId());
            if ($session->complete) {
                throw new PaymentException('Votre paiement est en cours de confirmation, réessayez dans quelques minutes.');
            }
            if ($session->open) {
                $this->gateway->expireSession($session->id);
            }
            $payment->setStatus(PaymentStatus::Failed);
        }
    }

    /**
     * Unlike wrapInTransaction(), keeps the entity manager usable after a refusal.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function transaction(callable $work): mixed
    {
        $this->entityManager->beginTransaction();
        try {
            $result = $work();
            $this->entityManager->flush();
            $this->entityManager->commit();

            return $result;
        } catch (\Throwable $e) {
            $this->entityManager->rollback();

            throw $e;
        }
    }

    private function findPayment(Reservation $reservation): ?Payment
    {
        $payment = $this->paymentRepository->findOneBy(['reservation' => $reservation]);
        if ($payment !== null) {
            // It may have been loaded before the lock.
            $this->entityManager->refresh($payment);
        }

        return $payment;
    }

    private function canConfirm(Reservation $reservation): bool
    {
        if ($reservation->getStatus() !== ReservationStatus::Pending) {
            return false;
        }

        // An expired reservation no longer holds its places: they must still be free.
        return !$reservation->isExpired() || $reservation->getItems()->forAll(
            fn (int $key, ReservationItem $item) => $this->ticketTypeRepository->getRemaining($item->getTicketType()) >= $item->getQuantity(),
        );
    }
}
