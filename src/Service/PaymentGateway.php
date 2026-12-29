<?php

namespace App\Service;

use App\Entity\Reservation;
use App\Exception\PaymentException;

/** Calls to the payment service. An interface, so that the tests never call Stripe. */
interface PaymentGateway
{
    /**
     * Calling it again for the same reservation returns the same page, never a second one.
     *
     * @throws PaymentException
     */
    public function createSession(Reservation $reservation, string $currency, string $successUrl, string $cancelUrl): CheckoutSession;

    /** @throws PaymentException */
    public function getSession(string $sessionId): CheckoutSession;

    /**
     * Closes the payment page: the client can no longer pay.
     *
     * @throws PaymentException also when the client has just paid
     */
    public function expireSession(string $sessionId): void;

    /**
     * Gives all the money back. Does nothing when it has already been done.
     *
     * @throws PaymentException
     */
    public function refund(string $sessionId): void;
}
