<?php

namespace App\Tests\Repository;

use App\Entity\Category;
use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Entity\User;
use App\Entity\Venue;
use App\Entity\Zone;
use App\Enum\ReservationStatus;
use App\Repository\TicketTypeRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Every test runs in a transaction that is rolled back: the test database stays empty. */
class TicketTypeRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private TicketTypeRepository $repository;
    private User $user;
    private Event $event;
    private TicketType $standard;
    private TicketType $vip;

    protected function setUp(): void
    {
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->repository = self::getContainer()->get(TicketTypeRepository::class);
        $this->entityManager->beginTransaction();

        $this->user = (new User())->setEmail('client@example.com')->setPassword('not-a-real-hash')
            ->setFirstName('Client')->setLastName('Test');
        $category = (new Category())->setName('Concerts');
        $venue = (new Venue())->setName('Salle')->setAddress('1 rue du Test')->setCity('Tunis')->setCapacity(100);
        $zone = (new Zone())->setName('Chaises')->setCapacity(100);
        $venue->addZone($zone);
        $this->event = $this->createEvent($category, $venue);
        $this->standard = $this->createTicketType($this->event, $zone, 'Standard', '30.50', 10);
        $this->vip = $this->createTicketType($this->event, $zone, 'VIP', '80.00', 5);

        foreach ([$this->user, $category, $venue, $zone, $this->event] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
    }

    protected function tearDown(): void
    {
        $this->entityManager->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testEverythingRemainsWithoutReservation(): void
    {
        self::assertSame(10, $this->repository->getRemaining($this->standard));
        self::assertSame(
            [$this->standard->getId() => 10, $this->vip->getId() => 5],
            $this->repository->getRemainingByEvent($this->event),
        );
    }

    public function testPendingAndConfirmedReservationsTakePlaces(): void
    {
        $this->reserve(3, ReservationStatus::Pending);
        $this->reserve(2, ReservationStatus::Confirmed);

        self::assertSame(5, $this->repository->getRemaining($this->standard));
        self::assertSame(5, $this->repository->getRemaining($this->vip));
        self::assertSame(
            [$this->standard->getId() => 5, $this->vip->getId() => 5],
            $this->repository->getRemainingByEvent($this->event),
        );
    }

    public function testCancellingPutsPlacesBackOnSale(): void
    {
        $reservation = $this->reserve(4, ReservationStatus::Confirmed);
        self::assertSame(6, $this->repository->getRemaining($this->standard));

        $reservation->setStatus(ReservationStatus::Cancelled);
        $this->entityManager->flush();

        self::assertSame(10, $this->repository->getRemaining($this->standard));
        self::assertSame(10, $this->repository->getRemainingByEvent($this->event)[$this->standard->getId()]);
    }

    public function testRemainingIsNeverNegative(): void
    {
        $this->reserve(8, ReservationStatus::Confirmed);
        $this->standard->setQuantity(5);
        $this->entityManager->flush();

        self::assertSame(0, $this->repository->getRemaining($this->standard));
        self::assertSame(0, $this->repository->getRemainingByEvent($this->event)[$this->standard->getId()]);
    }

    public function testTotalAndUnitPriceSurviveAPriceChange(): void
    {
        $reservation = (new Reservation($this->user))->addItem($this->standard, 3)->addItem($this->vip, 1);
        $this->entityManager->persist($reservation);
        $this->entityManager->flush();
        $this->standard->setPrice('99.00');
        $this->entityManager->flush();
        $this->entityManager->refresh($reservation);

        self::assertSame('171.50', $reservation->getTotal());
        self::assertSame('30.50', $reservation->getItems()->first()->getUnitPrice());
        self::assertSame(4, $reservation->getTotalQuantity());
        self::assertSame($this->event, $reservation->getEvent());
    }

    public function testReservationRefusesASecondEvent(): void
    {
        $other = $this->createEvent($this->event->getCategory(), $this->event->getVenue());
        $otherType = $this->createTicketType($other, $this->standard->getZone(), 'Standard', '10.00', 5);
        $reservation = (new Reservation($this->user))->addItem($this->standard, 1);

        $this->expectException(\LogicException::class);
        $reservation->addItem($otherType, 1);
    }

    public function testDatabaseRefusesToDeleteAReservedTicketType(): void
    {
        $this->reserve(1, ReservationStatus::Cancelled);

        $this->expectException(ForeignKeyConstraintViolationException::class);
        $this->entityManager->getConnection()->delete('ticket_type', ['id' => $this->standard->getId()]);
    }

    private function reserve(int $quantity, ReservationStatus $status): Reservation
    {
        $reservation = (new Reservation($this->user))->addItem($this->standard, $quantity)->setStatus($status);
        $this->entityManager->persist($reservation);
        $this->entityManager->flush();

        return $reservation;
    }

    private function createEvent(Category $category, Venue $venue): Event
    {
        return (new Event())->setTitle('Concert de test')->setDescription('Une description assez longue pour le test.')
            ->setStartAt(new \DateTimeImmutable('+1 month'))->setEndAt(new \DateTimeImmutable('+1 month +2 hours'))
            ->setCategory($category)->setVenue($venue);
    }

    private function createTicketType(Event $event, Zone $zone, string $name, string $price, int $quantity): TicketType
    {
        $type = (new TicketType())->setName($name)->setPrice($price)->setQuantity($quantity)->setZone($zone);
        $event->addTicketType($type);

        return $type;
    }
}
