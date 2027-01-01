<?php

namespace App\Controller;

use App\Service\PaymentService;
use Psr\Log\LoggerInterface;
use Stripe\Checkout\Session;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Exception\UnexpectedValueException;
use Stripe\Webhook;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Called by the servers of Stripe, not by a browser: no session and no CSRF token here.
 * The signature proves that the call comes from Stripe and was not modified.
 */
class StripeWebhookController
{
    #[Route('/paiement/webhook', name: 'app_stripe_webhook', methods: ['POST'])]
    public function __invoke(
        Request $request,
        PaymentService $paymentService,
        LoggerInterface $logger,
        #[\SensitiveParameter]
        #[Autowire(env: 'STRIPE_WEBHOOK_SECRET')]
        string $webhookSecret,
    ): Response {
        // With an empty secret, anyone could calculate a valid signature.
        if ($webhookSecret === '') {
            $logger->error('STRIPE_WEBHOOK_SECRET is missing: webhook refused.');

            return new Response('Webhook not configured', Response::HTTP_SERVICE_UNAVAILABLE);
        }

        try {
            // The raw body: the signature covers its exact bytes.
            $event = Webhook::constructEvent($request->getContent(), (string) $request->headers->get('Stripe-Signature'), $webhookSecret);
        } catch (SignatureVerificationException|UnexpectedValueException) {
            return new Response('Invalid signature', Response::HTTP_BAD_REQUEST);
        }

        $session = $event->data->object ?? null;
        if ($session instanceof Session) {
            match ($event->type) {
                Event::CHECKOUT_SESSION_COMPLETED => $session->payment_status === Session::PAYMENT_STATUS_PAID
                    ? $paymentService->confirm($session->id, (int) $session->amount_total, (string) $session->currency)
                    : null,
                Event::CHECKOUT_SESSION_EXPIRED => $paymentService->expire($session->id),
                default => null,
            };
        }

        return new Response('', Response::HTTP_NO_CONTENT);
    }
}
