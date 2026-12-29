<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Payment;
use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Entity\User;
use App\Entity\Venue;
use App\Entity\Zone;
use App\Enum\EventStatus;
use App\Enum\PaymentStatus;
use App\Enum\ReservationStatus;
use App\Repository\ReservationRepository;
use App\Repository\TicketTypeRepository;
use App\Service\PaymentGateway;
use App\Tests\CreatesEvents;
use App\Tests\FakePaymentGateway;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Payment of a reservation. Stripe is replaced, but the signature of the webhook is really checked. */
class PaymentControllerTest extends WebTestCase
{
    use CreatesEvents;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private FakePaymentGateway $gateway;
    private TicketType $vip;
    private User $user;
    private User $other;
    private string $reference;
    private string $sessionId;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Same kernel for all requests, so they share the database transaction.
        $this->client->disableReboot();
        $this->gateway = new FakePaymentGateway();
        self::getContainer()->set(PaymentGateway::class, $this->gateway);
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();

        $category = (new Category())->setName('Concerts');
        $venue = (new Venue())->setName('Salle')->setAddress('1 rue du Test')->setCity('Tunis')->setCapacity(100);
        $zone = (new Zone())->setName('Chaises')->setCapacity(100);
        $venue->addZone($zone);
        $event = $this->createEvent($category, $venue)->setStatus(EventStatus::Published);
        $this->vip = $this->createTicketType($event, $zone, 'VIP', '80.50', 3);
        $this->user = $this->createUser('client@example.com');
        $this->other = $this->createUser('autre@example.com');
        $reservation = (new Reservation($this->user))->addItem($this->vip, 2);
        foreach ([$category, $venue, $zone, $event, $this->user, $this->other, $reservation] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
        $this->reference = $reservation->getReference();
        $this->sessionId = 'cs_test_'.$this->reference;
        $this->client->loginUser($this->user);
    }

    protected function tearDown(): void
    {
        $this->entityManager->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testClientPaysAndWebhookConfirms(): void
    {
        $this->pay();
        self::assertResponseRedirects('https://checkout.stripe.com/c/pay/'.$this->sessionId, 303);
        self::assertStringContainsString("form-action 'self' https://checkout.stripe.com;", $this->policy());
        self::assertSame('161.00', $this->payment()->getAmount());

        // Coming back from Stripe confirms nothing by itself.
        $this->client->request('GET', $this->url('/paiement-reussi'));
        self::assertSelectorTextContains('h1', 'Confirmation en cours');
        self::assertSame(ReservationStatus::Pending, $this->reservation()->getStatus());

        // Stripe can send the same event twice.
        $this->webhook('completed');
        $this->webhook('completed');
        self::assertSame(ReservationStatus::Confirmed, $this->reservation()->getStatus());
        self::assertSame(PaymentStatus::Paid, $this->payment()->getStatus());
        self::assertNotNull($this->payment()->getPaidAt());
        self::assertSame([], $this->gateway->refunds);

        $this->client->request('GET', $this->url('/paiement-reussi'));
        self::assertSelectorTextContains('h1', 'Paiement réussi');
        $this->client->request('GET', $this->url());
        self::assertSelectorNotExists('form[action$="/payer"]');
    }

    public function testForgedWebhookIsRefused(): void
    {
        $this->pay();
        $payload = $this->payload('completed');
        $time = time();
        $signatures = [
            'no signature' => '',
            'other secret' => $this->sign($payload, 'other-secret', $time),
            'empty secret' => $this->sign($payload, '', $time),
            'other content' => $this->sign($payload.' ', $this->secret(), $time),
            'old call replayed' => $this->sign($payload, $this->secret(), $time - 3600),
        ];
        foreach ($signatures as $case => $signature) {
            $this->client->request('POST', '/paiement/webhook', server: ['HTTP_STRIPE_SIGNATURE' => $signature], content: $payload);
            self::assertSame(400, $this->client->getResponse()->getStatusCode(), $case);
        }
        self::assertSame(ReservationStatus::Pending, $this->reservation()->getStatus());
    }

    public function testWrongAmountUnpaidOrUnknownSessionConfirmsNothing(): void
    {
        $this->pay();
        $this->webhook('completed', ['amount_total' => 100]);
        $this->webhook('completed', ['currency' => 'usd']);
        $this->webhook('completed', ['payment_status' => 'unpaid']);
        $this->webhook('completed', ['id' => 'cs_test_unknown']);

        self::assertSame(ReservationStatus::Pending, $this->reservation()->getStatus());
        self::assertSame(PaymentStatus::Pending, $this->payment()->getStatus());
    }

    public function testSecondClickGoesBackToTheSamePage(): void
    {
        $this->pay();
        $this->pay();

        self::assertResponseRedirects('https://checkout.stripe.com/c/pay/'.$this->sessionId);
        self::assertCount(1, $this->entityManager->getRepository(Payment::class)->findAll());
    }

    public function testPaymentPageClosedReleasesThePlaces(): void
    {
        $this->pay();
        self::assertSame(1, $this->remaining());
        $this->webhook('expired');

        self::assertSame(ReservationStatus::Cancelled, $this->reservation()->getStatus());
        self::assertSame(3, $this->remaining());
    }

    /** Events can arrive in the wrong order. */
    public function testLateExpiredEventDoesNotCancelAPaidReservation(): void
    {
        $this->pay();
        $this->webhook('completed');
        $this->webhook('expired');

        self::assertSame(ReservationStatus::Confirmed, $this->reservation()->getStatus());
    }

    public function testCancellingAPaidReservationRefundsIt(): void
    {
        $this->pay();
        $this->webhook('completed');
        $this->cancel();

        self::assertSame([$this->sessionId], $this->gateway->refunds);
        self::assertSame(PaymentStatus::Refunded, $this->payment()->getStatus());
        self::assertSame(ReservationStatus::Cancelled, $this->reservation()->getStatus());

        // Repeated event after the refund: nothing more happens.
        $this->webhook('completed');
        self::assertCount(1, $this->gateway->refunds);
    }

    public function testReservationIsKeptWhenTheRefundFails(): void
    {
        $this->pay();
        $this->webhook('completed');
        $this->gateway->down = true;
        $this->cancel();

        self::assertSelectorTextContains('.alert-danger', 'ne répond pas');
        self::assertSame(ReservationStatus::Confirmed, $this->reservation()->getStatus());
        self::assertSame(PaymentStatus::Paid, $this->payment()->getStatus());
    }

    public function testCancellingClosesThePaymentPage(): void
    {
        $this->pay();
        $this->cancel();

        self::assertSame('expired', $this->gateway->sessions[$this->sessionId]);
        self::assertSame(ReservationStatus::Cancelled, $this->reservation()->getStatus());
    }

    public function testCannotCancelWhileAPaymentIsBeingConfirmed(): void
    {
        $this->pay();
        $this->gateway->sessions[$this->sessionId] = 'complete';
        $this->cancel();

        self::assertSelectorTextContains('.alert-danger', 'en cours de confirmation');
        self::assertSame(ReservationStatus::Pending, $this->reservation()->getStatus());
    }

    public function testUnpaidReservationExpires(): void
    {
        self::assertSame(1, $this->remaining());
        $this->age(61);
        self::assertSame(1, $this->remaining(), 'A client may still be on the payment page');
        $this->client->request('GET', $this->url());
        self::assertSelectorNotExists('form[action$="/payer"]');

        $this->age(101);
        self::assertSame(3, $this->remaining());
        $this->client->request('GET', $this->url());
        self::assertSelectorTextContains('.alert', 'délai de paiement est dépassé');

        $repository = self::getContainer()->get(ReservationRepository::class);
        self::assertSame(1, $repository->cancelExpired());
        self::assertSame(0, $repository->cancelExpired());
        self::assertSame(ReservationStatus::Cancelled, $this->reservation()->getStatus());
    }

    public function testPaidTooLate(): void
    {
        // Webhook received after the places were sold to someone else: refunded.
        $this->pay();
        $this->age(200);
        $this->entityManager->persist((new Reservation($this->entityManager->find(User::class, $this->other->getId())))
            ->addItem($this->entityManager->find(TicketType::class, $this->vip->getId()), 2));
        $this->entityManager->flush();
        $this->gateway->down = true;
        $this->webhook('completed', status: 500);
        self::assertSame(PaymentStatus::Paid, $this->payment()->getStatus(), 'Not refunded yet: Stripe will call again');
        $this->gateway->down = false;
        $this->webhook('completed');

        self::assertSame([$this->sessionId], $this->gateway->refunds);
        self::assertSame(PaymentStatus::Refunded, $this->payment()->getStatus());
        self::assertSame(ReservationStatus::Cancelled, $this->reservation()->getStatus());
        self::assertSame(1, $this->remaining());
    }

    public function testLatePaymentIsConfirmedWhenPlacesAreStillFree(): void
    {
        $this->pay();
        $this->age(200);
        $this->webhook('completed');

        self::assertSame(ReservationStatus::Confirmed, $this->reservation()->getStatus());
        self::assertSame(1, $this->remaining());
    }

    public function testStripeDown(): void
    {
        $this->client->request('GET', $this->url());
        $this->gateway->down = true;
        $this->client->submitForm('Payer 161,00 DT');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-danger', 'ne répond pas');
        self::assertNull($this->payment());
    }

    public function testPaymentIsProtected(): void
    {
        $this->client->request('GET', $this->url('/payer'));
        self::assertResponseStatusCodeSame(405);
        $this->client->request('POST', $this->url('/payer'), ['_token' => 'wrong']);
        self::assertResponseRedirects($this->url());

        $this->client->loginUser($this->other);
        $this->client->request('POST', $this->url('/payer'));
        self::assertResponseStatusCodeSame(403);
        foreach (['/paiement-reussi', '/paiement-annule'] as $path) {
            $this->client->request('GET', $this->url($path));
            self::assertResponseStatusCodeSame(403);
        }
        self::assertSame([], $this->gateway->sessions);
    }

    private function createUser(string $email): User
    {
        return (new User())->setEmail($email)->setPassword('not-a-real-hash')->setFirstName('Test')->setLastName('Client');
    }

    private function pay(): void
    {
        $this->client->request('GET', $this->url());
        $this->client->submitForm('Payer 161,00 DT');
    }

    private function cancel(): void
    {
        $this->client->request('GET', $this->url());
        $this->client->submitForm('Annuler la réservation');
        $this->client->followRedirect();
    }

    /** @param array<string, mixed> $changes */
    private function webhook(string $type, array $changes = [], int $status = 204): void
    {
        $payload = $this->payload($type, $changes);
        $this->client->request('POST', '/paiement/webhook', server: ['HTTP_STRIPE_SIGNATURE' => $this->sign($payload, $this->secret(), time())], content: $payload);
        self::assertResponseStatusCodeSame($status);
    }

    /** @param array<string, mixed> $changes */
    private function payload(string $type, array $changes = []): string
    {
        return json_encode(['id' => 'evt_test', 'object' => 'event', 'type' => 'checkout.session.'.$type, 'data' => ['object' => $changes + [
            'id' => $this->sessionId, 'object' => 'checkout.session', 'amount_total' => 16100, 'currency' => 'eur', 'payment_status' => 'paid',
        ]]], \JSON_THROW_ON_ERROR);
    }

    private function sign(string $payload, string $secret, int $time): string
    {
        return "t=$time,v1=".hash_hmac('sha256', "$time.$payload", $secret);
    }

    private function secret(): string
    {
        return $_SERVER['STRIPE_WEBHOOK_SECRET'];
    }

    /** Makes the reservation older. */
    private function age(int $minutes): void
    {
        $this->entityManager->getConnection()->update('reservation', ['created_at' => (new \DateTimeImmutable("-$minutes minutes"))->format('Y-m-d H:i:s')], ['reference' => $this->reference]);
        $this->entityManager->clear();
    }

    private function policy(): string
    {
        $this->client->request('GET', $this->url());

        return (string) $this->client->getResponse()->headers->get('Content-Security-Policy');
    }

    private function reservation(): Reservation
    {
        $this->entityManager->clear();

        return $this->entityManager->getRepository(Reservation::class)->findOneBy(['reference' => $this->reference]);
    }

    private function payment(): ?Payment
    {
        return $this->entityManager->getRepository(Payment::class)->findOneBy(['reservation' => $this->reservation()]);
    }

    private function remaining(): int
    {
        $this->entityManager->clear();
        $repository = self::getContainer()->get(TicketTypeRepository::class);

        return $repository->getRemaining($repository->find($this->vip->getId()));
    }

    private function url(string $path = ''): string
    {
        return '/compte/reservations/'.$this->reference.$path;
    }
}
