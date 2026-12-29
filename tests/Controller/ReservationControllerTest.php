<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Entity\User;
use App\Entity\Venue;
use App\Entity\Zone;
use App\Enum\EventStatus;
use App\Enum\ReservationStatus;
use App\Repository\TicketTypeRepository;
use App\Tests\CreatesEvents;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Checkout, "Mes réservations" and the rules of the back-office on reserved tickets. */
class ReservationControllerTest extends WebTestCase
{
    use CreatesEvents;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private Event $event;
    private TicketType $standard;
    private TicketType $vip;
    private TicketType $free;
    private User $user;
    private User $other;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Same kernel for all requests, so they share the database transaction.
        $this->client->disableReboot();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();

        $category = (new Category())->setName('Concerts');
        $venue = (new Venue())->setName('Salle')->setAddress('1 rue du Test')->setCity('Tunis')->setCapacity(100);
        $zone = (new Zone())->setName('Chaises')->setCapacity(100);
        $venue->addZone($zone);
        $this->event = $this->createEvent($category, $venue)->setStatus(EventStatus::Published);
        $this->standard = $this->createTicketType($this->event, $zone, 'Standard', '30.50', 20);
        $this->vip = $this->createTicketType($this->event, $zone, 'VIP', '80.00', 3);
        $this->free = $this->createTicketType($this->event, $zone, 'Gratuit', '0.00', 5);
        $this->user = $this->createUser('client@example.com');
        $this->other = $this->createUser('autre@example.com');
        foreach ([$category, $venue, $zone, $this->event, $this->user, $this->other] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
    }

    protected function tearDown(): void
    {
        $this->entityManager->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testVisitorMustLogIn(): void
    {
        foreach (['/panier/validation', '/compte/reservations'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/connexion');
        }
    }

    public function testClientReservesThenCancels(): void
    {
        $this->login($this->user, [$this->standard->getId() => 2, $this->vip->getId() => 1]);
        $this->client->request('GET', '/panier');
        $this->client->clickLink('Valider la réservation');
        self::assertSelectorTextContains('main', '141,00 DT');
        $this->confirm();

        self::assertSelectorTextContains('.alert-success', 'enregistrée');
        self::assertSelectorNotExists('nav .badge', 'The cart must be empty');
        $reservation = $this->reservations()[0];
        self::assertSame('141.00', $reservation->getTotal());
        self::assertSame(ReservationStatus::Pending, $reservation->getStatus());
        self::assertSame($this->user->getId(), $reservation->getUser()->getId());
        self::assertSame(2, $this->remaining($this->vip));

        $this->client->request('GET', '/compte/reservations');
        self::assertSelectorTextContains('main', $reservation->getReference());
        $this->client->request('GET', $this->url($reservation));
        $this->client->submitForm('Annuler la réservation');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-success', 'annulée');
        self::assertSelectorNotExists('main form');
        self::assertSame(3, $this->remaining($this->vip));
        self::assertSame(20, $this->remaining($this->standard));
    }

    public function testPriceIsReadFromTheDatabaseAndKept(): void
    {
        $this->login($this->user, [$this->vip->getId() => 1]);
        $this->client->request('GET', '/panier/validation');
        $this->updateRow('ticket_type', $this->vip->getId(), ['price' => '90.00']);
        $this->confirm(['total' => '0.01', 'unitPrice' => '0.01']);
        self::assertSame('90.00', $this->reservations()[0]->getTotal());

        $this->updateRow('ticket_type', $this->vip->getId(), ['price' => '150.00']);
        $item = $this->reservations()[0]->getItems()->first();
        self::assertSame('150.00', $item->getTicketType()->getPrice());
        self::assertSame('90.00', $item->getUnitPrice());
    }

    public function testFreeReservationIsConfirmed(): void
    {
        $this->login($this->user, [$this->free->getId() => 2]);
        $this->client->request('GET', '/panier/validation');
        $this->confirm();

        self::assertSame(ReservationStatus::Confirmed, $this->reservations()[0]->getStatus());
    }

    public function testSoldOutMeanwhileIsRefusedAndCartIsKept(): void
    {
        $this->login($this->user, [$this->standard->getId() => 1, $this->vip->getId() => 2]);
        $this->client->request('GET', '/panier/validation');
        $this->reserve($this->other, $this->vip, 2);
        $this->confirm();

        self::assertSelectorTextContains('.alert-danger', 'Il ne reste que 1 place(s)');
        self::assertSelectorTextSame('nav .badge', '3');
        self::assertCount(1, $this->reservations(), 'Only the reservation of the other client exists');
    }

    public function testClosedEventIsRefused(): void
    {
        foreach ([['published', '-1 hour'], ['cancelled', '+1 month'], ['draft', '+1 month']] as [$status, $start]) {
            $this->updateEvent('published', '+1 month');
            $this->login($this->user, [$this->standard->getId() => 1]);
            $this->client->request('GET', '/panier/validation');
            $this->updateEvent($status, $start);
            $this->confirm();

            self::assertSelectorTextContains('.alert-danger', 'fermées');
            self::assertSame([], $this->reservations());
        }
    }

    public function testDeletedTicketTypeIsRefused(): void
    {
        $this->login($this->user, [$this->standard->getId() => 1, $this->vip->getId() => 1]);
        $this->client->request('GET', '/panier/validation');
        $this->entityManager->getConnection()->delete('ticket_type', ['id' => $this->vip->getId()]);
        $this->confirm();

        self::assertSelectorTextContains('.alert-danger', 'plus en vente');
        self::assertSame([], $this->reservations());
    }

    public function testEmptyCartAndInvalidToken(): void
    {
        $this->login($this->user, []);
        $this->client->request('GET', '/panier/validation');
        self::assertResponseRedirects('/panier');

        $this->login($this->user, [$this->standard->getId() => 1]);
        $this->client->request('POST', '/panier/validation', ['_token' => 'wrong']);
        self::assertResponseRedirects('/panier');
        self::assertSame([], $this->reservations());
    }

    public function testReservationOfAnotherClientIsForbidden(): void
    {
        $reservation = $this->reserve($this->other, $this->vip, 1);
        $admin = $this->createUser('admin@example.com')->setRoles(['ROLE_ADMIN']);
        $this->entityManager->persist($admin);
        $this->entityManager->flush();
        foreach ([$this->user, $admin] as $user) {
            $this->login($user);
            $this->client->request('GET', $this->url($reservation));
            self::assertResponseStatusCodeSame(403);
            $this->client->request('POST', $this->url($reservation).'/annuler');
            self::assertResponseStatusCodeSame(403);
            $this->client->request('GET', '/compte/reservations');
            self::assertSelectorTextNotContains('main', $reservation->getReference());
        }
        self::assertFalse($this->reservations()[0]->isCancelled());

        $this->client->request('GET', '/compte/reservations/EVH-000000000000');
        self::assertResponseStatusCodeSame(404);
    }

    public function testStartedEventCannotBeCancelled(): void
    {
        $reservation = $this->reserve($this->user, $this->vip, 1);
        $this->login($this->user);
        $this->client->request('GET', $this->url($reservation));
        $this->updateEvent('published', '-1 hour');
        // The page was opened before the event started.
        $this->client->submitForm('Annuler la réservation');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-danger', 'a commencé');
        self::assertFalse($this->reservations()[0]->isCancelled());
    }

    public function testCancelNeedsAPostAndAToken(): void
    {
        $reservation = $this->reserve($this->user, $this->vip, 1);
        $this->login($this->user);
        $this->client->request('GET', $this->url($reservation).'/annuler');
        self::assertResponseStatusCodeSame(405);
        $this->client->request('POST', $this->url($reservation).'/annuler', ['_token' => 'wrong']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-danger', 'Jeton de sécurité invalide');
        self::assertFalse($this->reservations()[0]->isCancelled());
    }

    public function testListIsPaginatedAndRefusesUnknownSort(): void
    {
        for ($i = 0; $i < 11; ++$i) {
            $this->reserve($this->user, $this->standard, 1);
        }
        $this->login($this->user);
        $crawler = $this->client->request('GET', '/compte/reservations');
        self::assertCount(10, $crawler->filter('main a[href*="/compte/reservations/EVH-"]'));
        $crawler = $this->client->request('GET', '/compte/reservations?page=2');
        self::assertCount(1, $crawler->filter('main a[href*="/compte/reservations/EVH-"]'));
        $this->client->request('GET', '/compte/reservations?sort=u.password');
        self::assertResponseStatusCodeSame(400);
    }

    public function testReservedTicketAndEventCannotBeDeleted(): void
    {
        // Even cancelled, a reservation stays in the history of the client.
        $this->reserve($this->other, $this->vip, 2)->setStatus(ReservationStatus::Cancelled);
        $this->user->setRoles(['ROLE_ADMIN']);
        $this->entityManager->flush();
        $this->login($this->user);
        $eventUrl = '/admin/evenements/'.$this->event->getId();

        foreach (["/admin/billets/{$this->vip->getId()}/supprimer" => 'déjà été réservé', "$eventUrl/supprimer" => 'il a des réservations'] as $action => $message) {
            $crawler = $this->client->request('GET', $eventUrl);
            $this->client->submit($crawler->filter("form[action=\"$action\"]")->form());
            $this->client->followRedirect();
            self::assertSelectorTextContains('.alert-danger', $message);
        }

        // A ticket type that was never reserved can still be deleted.
        $action = "/admin/billets/{$this->free->getId()}/supprimer";
        $crawler = $this->client->request('GET', $eventUrl);
        $this->client->submit($crawler->filter("form[action=\"$action\"]")->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'supprimé');
    }

    public function testQuantityCannotGoBelowPlacesSold(): void
    {
        $this->reserve($this->other, $this->vip, 2);
        $this->user->setRoles(['ROLE_ADMIN']);
        $this->entityManager->flush();
        $this->login($this->user);
        $url = "/admin/billets/{$this->vip->getId()}/modifier";

        foreach ([1 => 422, 2 => 302] as $quantity => $status) {
            $crawler = $this->client->request('GET', $url);
            $form = $crawler->filter('main form, form[name="ticket_type_form"]')->first()->form();
            $form['ticket_type_form[quantity]'] = (string) $quantity;
            $this->client->submit($form);
            self::assertResponseStatusCodeSame($status);
        }
        self::assertSame(0, $this->remaining($this->vip));
    }

    public function testZoneCannotChangeOnceReserved(): void
    {
        $venue = $this->event->getVenue();
        $venue->setCapacity(200)->addZone($pelouse = (new Zone())->setName('Pelouse')->setCapacity(100));
        $this->entityManager->persist($pelouse);
        $this->reserve($this->other, $this->vip, 1);
        $this->user->setRoles(['ROLE_ADMIN']);
        $this->entityManager->flush();
        $this->login($this->user);

        // The standard ticket has no reservation: its zone can still change.
        foreach ([[$this->vip, 'Chaises'], [$this->standard, 'Pelouse']] as [$type, $expected]) {
            $url = "/admin/billets/{$type->getId()}/modifier";
            $values = $this->client->request('GET', $url)->filter('form[name="ticket_type_form"]')->form()->getPhpValues();
            // Sent even when the field is disabled, like a tampered form.
            $values['ticket_type_form']['zone'] = (string) $pelouse->getId();
            $this->client->request('POST', $url, $values);
            self::assertResponseStatusCodeSame(302);
            $this->entityManager->clear();
            self::assertSame($expected, $this->entityManager->find(TicketType::class, $type->getId())->getZone()->getName());
        }
    }

    private function createUser(string $email): User
    {
        return (new User())->setEmail($email)->setPassword('not-a-real-hash')->setFirstName('Test')->setLastName('Client');
    }

    /** @param array<int, int>|null $quantities cart of the client: ticket type id => places */
    private function login(User $user, ?array $quantities = null): void
    {
        $this->client->loginUser($user);
        if ($quantities === null) {
            return;
        }
        $session = self::getContainer()->get('session.factory')->createSession();
        $session->setId($this->client->getCookieJar()->get($session->getName())->getValue());
        $session->start();
        $session->set('cart', ['event' => $this->event->getId(), 'quantities' => $quantities]);
        $session->save();
    }

    /** @param array<string, string> $extra fields added by a dishonest client */
    private function confirm(array $extra = []): void
    {
        $form = $this->client->getCrawler()->selectButton('Confirmer la réservation')->form();
        $this->client->request('POST', $form->getUri(), $form->getPhpValues() + $extra);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    private function reserve(User $user, TicketType $ticketType, int $quantity): Reservation
    {
        $reservation = (new Reservation($user))->addItem($ticketType, $quantity);
        $this->entityManager->persist($reservation);
        $this->entityManager->flush();

        return $reservation;
    }

    /**
     * Changes a row directly: the entities of the test are detached after each request.
     *
     * @param array<string, string> $values
     */
    private function updateRow(string $table, int $id, array $values): void
    {
        self::assertSame(1, $this->entityManager->getConnection()->update($table, $values, ['id' => $id]));
    }

    private function updateEvent(string $status, string $start): void
    {
        $values = ['status' => $status, 'start_at' => (new \DateTimeImmutable($start))->format('Y-m-d H:i:s')];
        $this->entityManager->getConnection()->update('event', $values, ['id' => $this->event->getId()]);
    }

    /** @return list<Reservation> */
    private function reservations(): array
    {
        $this->entityManager->clear();

        return $this->entityManager->getRepository(Reservation::class)->findAll();
    }

    private function remaining(TicketType $ticketType): int
    {
        $this->entityManager->clear();
        $repository = self::getContainer()->get(TicketTypeRepository::class);

        return $repository->getRemaining($repository->find($ticketType->getId()));
    }

    private function url(Reservation $reservation): string
    {
        return '/compte/reservations/'.$reservation->getReference();
    }
}
