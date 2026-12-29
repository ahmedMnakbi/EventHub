<?php

namespace App\Service;

/** What we need to know about a Stripe Checkout page. */
final readonly class CheckoutSession
{
    public function __construct(
        public string $id,
        /** Address of the payment page, null once it is closed. */
        public ?string $url,
        /** The client can still pay. */
        public bool $open,
        /** The client went to the end of the payment page. */
        public bool $complete,
    ) {
    }
}
