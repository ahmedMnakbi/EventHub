<?php

namespace App\Tests;

use App\Entity\Reservation;
use App\Exception\PaymentException;
use App\Service\CheckoutSession;
use App\Service\PaymentGateway;

/** Replaces Stripe in the tests and remembers what was asked. */
class FakePaymentGateway implements PaymentGateway
{
    /** @var array<string, string> session id => open, complete or expired */
    public array $sessions = [];
    /** @var list<string> */
    public array $refunds = [];
    public bool $down = false;

    public function createSession(Reservation $reservation, string $currency, string $successUrl, string $cancelUrl): CheckoutSession
    {
        $this->sessions['cs_test_'.$reservation->getReference()] = 'open';

        return $this->getSession('cs_test_'.$reservation->getReference());
    }

    public function getSession(string $sessionId): CheckoutSession
    {
        $this->failIfDown();
        $status = $this->sessions[$sessionId];

        return new CheckoutSession($sessionId, $status === 'open' ? 'https://checkout.stripe.com/c/pay/'.$sessionId : null, $status === 'open', $status === 'complete');
    }

    public function expireSession(string $sessionId): void
    {
        $this->failIfDown();
        $this->sessions[$sessionId] = 'expired';
    }

    public function refund(string $sessionId): void
    {
        $this->failIfDown();
        $this->refunds[] = $sessionId;
    }

    private function failIfDown(): void
    {
        if ($this->down) {
            throw new PaymentException('Le service de paiement ne répond pas.');
        }
    }
}
