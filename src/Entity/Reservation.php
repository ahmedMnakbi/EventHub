<?php

namespace App\Entity;

use App\Enum\ReservationStatus;
use App\Repository\ReservationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Tickets reserved by a client, always for a single event. */
#[ORM\Entity(repositoryClass: ReservationRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_reservation_reference', columns: ['reference'])]
#[ORM\Index(columns: ['status'], name: 'idx_reservation_status')]
class Reservation
{
    /** Limit per reservation, so that one client cannot block a whole event. */
    public const MAX_PLACES = 10;

    /** Time given to the client to go to the payment page. */
    public const PAYMENT_MINUTES = 60;

    /** The payment page closes after this time. Stripe wants it open for at least 30 minutes. */
    private const PAYMENT_PAGE_MINUTES = 95;

    /** An unpaid reservation holds its places a little longer than the page, then they are on sale again. */
    private const HOLD_MINUTES = 100;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Random public identifier, used in URLs instead of the id. */
    #[ORM\Column(length: 20)]
    private string $reference;

    #[ORM\Column(length: 20, enumType: ReservationStatus::class)]
    private ReservationStatus $status = ReservationStatus::Pending;

    /** Sum of the items, kept up to date by addItem(). Exact decimal, never a float. */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    private string $total = '0.00';

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    /**
     * Composition: items are deleted with their reservation.
     *
     * @var Collection<int, ReservationItem>
     */
    #[ORM\OneToMany(targetEntity: ReservationItem::class, mappedBy: 'reservation', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $items;

    public function __construct(User $user)
    {
        $this->user = $user;
        $this->reference = 'EVH-'.strtoupper(bin2hex(random_bytes(6)));
        $this->createdAt = new \DateTimeImmutable();
        $this->items = new ArrayCollection();
    }

    /** Adds a line at the current price of the ticket type, and updates the total. */
    public function addItem(TicketType $ticketType, int $quantity): static
    {
        // Business rule: a reservation concerns a single event.
        if ($this->getEvent() !== null && $this->getEvent() !== $ticketType->getEvent()) {
            throw new \LogicException('Une réservation ne concerne qu\'un seul événement.');
        }

        $item = new ReservationItem($this, $ticketType, $quantity);
        $this->items->add($item);
        $this->total = bcadd($this->total, $item->getSubtotal(), 2);

        return $this;
    }

    /** The event is deduced from the reserved ticket types. */
    public function getEvent(): ?Event
    {
        return ($this->items->first() ?: null)?->getTicketType()->getEvent();
    }

    /** Number of places reserved (all ticket types). */
    public function getTotalQuantity(): int
    {
        return array_sum($this->items->map(fn (ReservationItem $item) => $item->getQuantity())->toArray());
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getStatus(): ReservationStatus
    {
        return $this->status;
    }

    public function setStatus(ReservationStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function isCancelled(): bool
    {
        return $this->status === ReservationStatus::Cancelled;
    }

    /** Until the event starts, like booking. */
    public function isCancellable(): bool
    {
        return !$this->isCancelled() && $this->getEvent()?->getStartAt() > new \DateTimeImmutable();
    }

    public function getPaymentDeadline(): \DateTimeImmutable
    {
        return $this->createdAt->modify('+'.self::PAYMENT_MINUTES.' minutes');
    }

    public function getPaymentPageEnd(): \DateTimeImmutable
    {
        return $this->createdAt->modify('+'.self::PAYMENT_PAGE_MINUTES.' minutes');
    }

    /** Pending reservations created before this date no longer hold their places. */
    public static function getExpiryLimit(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('-'.self::HOLD_MINUTES.' minutes');
    }

    public function isExpired(): bool
    {
        return $this->status === ReservationStatus::Pending && $this->createdAt <= self::getExpiryLimit();
    }

    public function isPayable(): bool
    {
        return $this->status === ReservationStatus::Pending
            && $this->getPaymentDeadline() > new \DateTimeImmutable()
            && $this->getEvent()?->isBookable();
    }

    public function getTotal(): string
    {
        return $this->total;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    /** @return Collection<int, ReservationItem> */
    public function getItems(): Collection
    {
        return $this->items;
    }
}
