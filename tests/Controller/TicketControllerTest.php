<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\Reservation;
use App\Entity\User;
use App\Entity\Venue;
use App\Entity\Zone;
use App\Enum\EventStatus;
use App\Enum\ReservationStatus;
use App\Repository\TicketRepository;
use App\Service\ticket\TicketIssuer;
use App\Tests\CreatesEvents;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class TicketControllerTest extends WebTestCase
{
    use CreatesEvents;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private Reservation $reservation;
    private User $owner;
    private User $other;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();

        $category = (new Category())->setName('Billets test');
        $venue = (new Venue())->setName('Salle')->setAddress('1 rue du Test')->setCity('Tunis')->setCapacity(100);
        $zone = (new Zone())->setName('Chaises')->setCapacity(100);
        $venue->addZone($zone);
        $event = $this->createEvent($category, $venue)->setStatus(EventStatus::Published);
        $type = $this->createTicketType($event, $zone, 'Standard', '10.00', 5);
        [$this->owner, $this->other] = [$this->user('billets@example.com'), $this->user('intrus@example.com')];
        $this->reservation = (new Reservation($this->owner))->addItem($type, 3)->setStatus(ReservationStatus::Confirmed);
        foreach ([$category, $venue, $zone, $event, $this->owner, $this->other, $this->reservation] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
    }

    protected function tearDown(): void
    {
        $file = self::getContainer()->getParameter('kernel.project_dir').'/var/tickets/'.$this->reservation->getReference().'.pdf';
        if (is_file($file)) {
            unlink($file);
        }
        $this->entityManager->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testThreePlacesGiveThreeTicketsOnlyOnce(): void
    {
        $issuer = self::getContainer()->get(TicketIssuer::class);
        $tickets = self::getContainer()->get(TicketRepository::class);
        foreach ([1, 2] as $attempt) {
            $issuer->issue($this->reservation);
            $this->entityManager->flush();
        }

        $serials = array_map(fn ($ticket) => $ticket->getSerial(), $tickets->findByReservation($this->reservation));
        self::assertCount(3, array_unique($serials));
    }

    public function testOwnerDownloadsAPdf(): void
    {
        $this->client->loginUser($this->owner);
        $this->client->request('GET', $this->url());

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'application/pdf');
    }

    public function testAnotherClientIsRefused(): void
    {
        $this->client->loginUser($this->other);
        $this->client->request('GET', $this->url());

        self::assertResponseStatusCodeSame(403);
    }

    public function testCancelledReservationHasNoTickets(): void
    {
        $this->reservation->setStatus(ReservationStatus::Cancelled);
        $this->entityManager->flush();
        $this->client->loginUser($this->owner);
        $this->client->request('GET', $this->url());

        self::assertResponseStatusCodeSame(404);
    }

    private function url(): string
    {
        return '/compte/reservations/'.$this->reservation->getReference().'/billets';
    }

    private function user(string $email): User
    {
        return (new User())->setEmail($email)->setPassword('not-a-real-hash')->setFirstName('Client')->setLastName('Test');
    }
}
