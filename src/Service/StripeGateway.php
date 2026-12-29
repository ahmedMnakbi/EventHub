<?php

namespace App\Service;

use App\Entity\Reservation;
use App\Entity\ReservationItem;
use App\Exception\PaymentException;
use Psr\Log\LoggerInterface;
use Stripe\Checkout\Session;
use Stripe\ErrorObject;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Stripe Checkout: the client pays on a page hosted by Stripe. */
class StripeGateway implements PaymentGateway
{
    public function __construct(
        #[\SensitiveParameter]
        #[Autowire(env: 'STRIPE_SECRET_KEY')]
        private readonly string $secretKey,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function createSession(Reservation $reservation, string $currency, string $successUrl, string $cancelUrl): CheckoutSession
    {
        // Prices come from the reservation saved in the database.
        $lines = $reservation->getItems()->map(fn (ReservationItem $item) => [
            'quantity' => $item->getQuantity(),
            'price_data' => [
                'currency' => $currency,
                'unit_amount' => (int) bcmul($item->getUnitPrice(), '100', 0),
                'product_data' => ['name' => $reservation->getEvent()->getTitle().' – '.$item->getTicketType()->getName()],
            ],
        ])->toArray();

        $parameters = [
            'mode' => 'payment',
            // Cards only: the other methods can take days to confirm.
            'allowed_payment_method_types' => ['card'],
            'line_items' => array_values($lines),
            'client_reference_id' => $reservation->getReference(),
            'customer_email' => $reservation->getUser()->getEmail(),
            'locale' => 'fr',
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'expires_at' => $reservation->getPaymentPageEnd()->getTimestamp(),
        ];
        // The same request sent twice gives the same page. Stripe refuses a key reused with other
        // parameters (event renamed after a failed attempt, for example), so they are part of the key.
        $key = 'checkout-'.$reservation->getReference().'-'.hash('sha256', json_encode($parameters, \JSON_THROW_ON_ERROR));

        return $this->call(fn (StripeClient $stripe) => $this->toSession($stripe->checkout->sessions->create($parameters, ['idempotency_key' => $key])));
    }

    public function getSession(string $sessionId): CheckoutSession
    {
        return $this->call(fn (StripeClient $stripe) => $this->toSession($stripe->checkout->sessions->retrieve($sessionId)));
    }

    public function expireSession(string $sessionId): void
    {
        $this->call(fn (StripeClient $stripe) => $stripe->checkout->sessions->expire($sessionId));
    }

    public function refund(string $sessionId): void
    {
        $this->call(function (StripeClient $stripe) use ($sessionId): void {
            $paymentIntent = $stripe->checkout->sessions->retrieve($sessionId)->payment_intent;
            try {
                $stripe->refunds->create(['payment_intent' => (string) $paymentIntent], ['idempotency_key' => 'refund-'.$sessionId]);
            } catch (ApiErrorException $e) {
                if ($e->getStripeCode() !== ErrorObject::CODE_CHARGE_ALREADY_REFUNDED) {
                    throw $e;
                }
            }
        });
    }

    /**
     * @template T
     *
     * @param callable(StripeClient): T $request
     *
     * @return T
     */
    private function call(callable $request): mixed
    {
        // Test keys only: 1 dinar is charged as 1 euro, which would be wrong with real money.
        if (!str_starts_with($this->secretKey, 'sk_test_') && !str_starts_with($this->secretKey, 'rk_test_')) {
            $this->logger->error('STRIPE_SECRET_KEY is missing or is not a test key.');

            throw new PaymentException('Le paiement en ligne n\'est pas disponible pour le moment.');
        }

        try {
            return $request(new StripeClient(['api_key' => $this->secretKey, 'max_network_retries' => 1]));
        } catch (ApiErrorException $e) {
            // The details are for us, not for the client.
            $this->logger->error('Stripe error: {message}', ['message' => $e->getMessage(), 'code' => $e->getStripeCode(), 'request' => $e->getRequestId()]);

            throw new PaymentException('Le service de paiement ne répond pas, réessayez dans quelques minutes.', previous: $e);
        }
    }

    private function toSession(Session $session): CheckoutSession
    {
        return new CheckoutSession($session->id, $session->url, $session->status === Session::STATUS_OPEN, $session->status === Session::STATUS_COMPLETE);
    }
}
