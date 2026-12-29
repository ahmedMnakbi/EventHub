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
use App\Tests\CreatesEvents;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

/** Real requests on the cart, in a transaction that is rolled back after each test. */
class CartControllerTest extends WebTestCase
{
    use CreatesEvents;

    private const TOKEN = 'test-token';

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private int $standard;
    private int $vip;
    private int $otherEventTicket;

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
        $event = $this->createEvent($category, $venue)->setStatus(EventStatus::Published);
        $other = $this->createEvent($category, $venue)->setStatus(EventStatus::Published)->setTitle('Autre concert');
        $standard = $this->createTicketType($event, $zone, 'Standard', '30.50', 20);
        $vip = $this->createTicketType($event, $zone, 'VIP', '80.00', 3);
        $otherTicket = $this->createTicketType($other, $zone, 'Standard', '10.00', 5);
        foreach ([$category, $venue, $zone, $event, $other] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
        [$this->standard, $this->vip, $this->otherEventTicket] = [$standard->getId(), $vip->getId(), $otherTicket->getId()];

        // Session with known CSRF tokens: the event page and its "add" form belong to step 5.
        $session = self::getContainer()->get('session.factory')->createSession();
        $session->set('_csrf/cart-clear', self::TOKEN);
        foreach ([$this->standard, $this->vip, $this->otherEventTicket] as $id) {
            foreach (['add', 'update', 'remove'] as $action) {
                $session->set("_csrf/cart-$action-$id", self::TOKEN);
            }
        }
        $session->save();
        $this->client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));
    }

    protected function tearDown(): void
    {
        $this->entityManager->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testVisitorAddsTicketsAndSeesTheTotal(): void
    {
        $this->post("ajouter/$this->standard", 2);
        $this->post("ajouter/$this->standard", 1);
        $this->post("ajouter/$this->vip", 1);

        self::assertSelectorTextContains('h2', 'Concert de test');
        $this->assertCart(4);
        // 3 × 30,50 + 1 × 80,00
        self::assertSelectorTextContains('main', '171,50 DT');
    }

    public function testPriceSentByTheBrowserIsIgnored(): void
    {
        $this->client->request('POST', "/panier/ajouter/$this->vip", ['_token' => self::TOKEN, 'quantity' => 1, 'price' => '0.01', 'unitPrice' => '0.01']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('main', '80,00 DT');
    }

    public function testTicketOfAnotherEventReplacesTheCart(): void
    {
        $this->post("ajouter/$this->standard", 2);
        $this->post("ajouter/$this->otherEventTicket", 1);

        self::assertSelectorTextContains('.alert-info', 'remplacé');
        self::assertSelectorTextContains('h2', 'Autre concert');
        $this->assertCart(1);
    }

    public function testRefusedTicketOfAnotherEventKeepsTheCart(): void
    {
        $this->post("ajouter/$this->standard", 2);
        $this->post("ajouter/$this->otherEventTicket", 6);

        self::assertSelectorTextContains('.alert-danger', 'Il ne reste que 5');
        self::assertSelectorTextContains('h2', 'Concert de test');
        $this->assertCart(2);
    }

    public function testUpdateRemoveAndClear(): void
    {
        $this->post("ajouter/$this->standard", 2);
        $this->post("ajouter/$this->vip", 1);
        $this->post("modifier/$this->standard", 5);
        $this->assertCart(6);
        $this->post("retirer/$this->vip");
        $this->assertCart(5);
        $this->post('vider');
        $this->assertCart(0);
        self::assertSelectorTextContains('main', 'Votre panier est vide');
    }

    public function testLimitPerReservationCountsAllTickets(): void
    {
        $this->post("ajouter/$this->standard", 9);
        $this->post("ajouter/$this->vip", 1);
        $this->assertCart(10);
        $this->post("modifier/$this->standard", 10);

        self::assertSelectorTextContains('.alert-danger', 'limitée à 10 places');
        $this->assertCart(10);
    }

    public function testInvalidQuantitiesAreRefused(): void
    {
        foreach (['0', '-1', '1.5', 'abc', '', '99999999999999999999'] as $quantity) {
            $this->post("ajouter/$this->standard", $quantity);
            self::assertSelectorExists('.alert-danger', "Quantity \"$quantity\" must be refused");
            $this->assertCart(0);
        }
    }

    public function testPlacesReservedByOthersAreNotAvailable(): void
    {
        $this->reserveVip(2);
        $this->post("ajouter/$this->vip", 2);

        self::assertSelectorTextContains('.alert-danger', 'Il ne reste que 1');
        $this->assertCart(0);
    }

    public function testCartWarnsWhenPlacesSellOutMeanwhile(): void
    {
        $this->post("ajouter/$this->vip", 2);
        $this->reserveVip(3);
        $this->client->request('GET', '/panier');

        self::assertSelectorTextContains('.text-danger', 'Ce billet est épuisé');
    }

    public function testDraftEventIsNotFound(): void
    {
        $this->event()->setStatus(EventStatus::Draft);
        $this->entityManager->flush();
        $this->client->request('POST', "/panier/ajouter/$this->standard", ['_token' => self::TOKEN, 'quantity' => 1]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testStartedEventIsClosed(): void
    {
        $this->event()->setStartAt(new \DateTimeImmutable('-1 hour'));
        $this->entityManager->flush();
        $this->post("ajouter/$this->standard", 1);

        self::assertSelectorTextContains('.alert-danger', 'fermées');
        $this->assertCart(0);
    }

    public function testDeletedTicketTypeLeavesTheCart(): void
    {
        $this->post("ajouter/$this->standard", 1);
        $this->post("ajouter/$this->vip", 1);
        $this->entityManager->getConnection()->delete('ticket_type', ['id' => $this->vip]);
        $this->client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        $this->assertCart(1);
    }

    public function testInvalidTokenIsRefused(): void
    {
        $this->client->request('POST', "/panier/ajouter/$this->standard", ['_token' => 'wrong', 'quantity' => 1]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-danger', 'Jeton de sécurité invalide');
        $this->assertCart(0);
    }

    public function testCartCannotBeChangedWithGet(): void
    {
        foreach (["ajouter/$this->standard", "modifier/$this->standard", "retirer/$this->standard", 'vider'] as $path) {
            $this->client->request('GET', "/panier/$path");
            self::assertResponseStatusCodeSame(405);
        }
    }

    private function post(string $path, int|string|null $quantity = null): void
    {
        $this->client->request('POST', "/panier/$path", ['_token' => self::TOKEN, 'quantity' => (string) $quantity]);
        self::assertResponseRedirects('/panier');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    /** Checks the badge of the menu (absent when the cart is empty). */
    private function assertCart(int $places): void
    {
        if ($places === 0) {
            self::assertSelectorNotExists('nav .badge');
        } else {
            self::assertSelectorTextSame('nav .badge', (string) $places);
        }
    }

    private function event(): Event
    {
        return $this->entityManager->find(TicketType::class, $this->standard)->getEvent();
    }

    private function reserveVip(int $quantity): void
    {
        $user = (new User())->setEmail('autre@example.com')->setPassword('not-a-real-hash')->setFirstName('Autre')->setLastName('Client');
        $this->entityManager->persist($user);
        $this->entityManager->persist((new Reservation($user))->addItem($this->entityManager->find(TicketType::class, $this->vip), $quantity));
        $this->entityManager->flush();
        $this->entityManager->clear();
    }
}
