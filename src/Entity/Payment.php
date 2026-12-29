<?php

namespace App\Entity;

use App\Enum\PaymentStatus;
use App\Repository\PaymentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Payment of a reservation on Stripe. No card data ever reaches our server. */
#[ORM\Entity(repositoryClass: PaymentRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_payment_stripe_session', columns: ['stripe_session_id'])]
class Payment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** At most one payment per reservation (unique column). */
    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Reservation $reservation;

    /** Identifier of the Stripe Checkout page, used to recognise the webhook calls. */
    #[ORM\Column(length: 255)]
    private string $stripeSessionId;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    private string $amount;

    /** ISO code in lower case, as Stripe writes it. */
    #[ORM\Column(length: 3)]
    private string $currency;

    #[ORM\Column(length: 20, enumType: PaymentStatus::class)]
    private PaymentStatus $status = PaymentStatus::Pending;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    public function __construct(Reservation $reservation, string $stripeSessionId, string $currency)
    {
        $this->reservation = $reservation;
        $this->stripeSessionId = $stripeSessionId;
        $this->amount = $reservation->getTotal();
        $this->currency = $currency;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function markPaid(): void
    {
        $this->status = PaymentStatus::Paid;
        $this->paidAt = new \DateTimeImmutable();
    }

    public function setStatus(PaymentStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReservation(): Reservation
    {
        return $this->reservation;
    }

    public function getStripeSessionId(): string
    {
        return $this->stripeSessionId;
    }

    public function getAmount(): string
    {
        return $this->amount;
    }

    /** Amount in cents, the unit used by Stripe. */
    public function getAmountInCents(): int
    {
        return (int) bcmul($this->amount, '100', 0);
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getStatus(): PaymentStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }
}
