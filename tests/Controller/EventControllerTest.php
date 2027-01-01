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

/** Public catalogue, in a transaction that is rolled back after each test. */
class EventControllerTest extends WebTestCase
{
    use CreatesEvents;

    private KernelBrowser $client;
    private Event $published;
    private Event $draft;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->beginTransaction();

        $category = (new Category())->setName('Catalogue test');
        $venue = (new Venue())->setName('Salle')->setAddress('1 rue du Test')->setCity('Ville test')->setCapacity(100);
        $zone = (new Zone())->setName('Chaises')->setCapacity(100);
        $venue->addZone($zone);
        $this->published = $this->createEvent($category, $venue)->setStatus(EventStatus::Published)->setTitle('Zebre public');
        $other = $this->createEvent($category, $venue)->setStatus(EventStatus::Published)->setTitle('Abeille publique');
        $this->draft = $this->createEvent($category, $venue)->setTitle('Brouillon secret');
        $this->createTicketType($this->published, $zone, 'Standard', '10.00', 5);
        $this->createTicketType($other, $zone, 'Standard', '50.00', 5);
        foreach ([$category, $venue, $zone, $this->published, $other, $this->draft] as $entity) {
            $entityManager->persist($entity);
        }
        $entityManager->flush();
    }

    public function testDraftIsNotFoundAndNotListed(): void
    {
        $this->client->request('GET', '/evenements', ['ville' => 'Ville test']);
        self::assertSelectorTextNotContains('main', 'Brouillon secret');

        $this->client->request('GET', $this->url($this->draft));
        self::assertResponseStatusCodeSame(404);
    }

    public function testMaxPriceFilter(): void
    {
        $this->client->request('GET', '/evenements', ['ville' => 'Ville test', 'prix' => '20']);

        self::assertSelectorTextContains('main', 'Zebre public');
        self::assertSelectorTextNotContains('main', 'Abeille publique');
    }

    public function testSortByTitleAndUnknownSort(): void
    {
        $crawler = $this->client->request('GET', '/evenements', ['ville' => 'Ville test', 'tri' => 'titre']);
        self::assertSame(['Abeille publique', 'Zebre public'], $crawler->filter('.card h3')->each(fn ($node) => trim($node->text())));

        $this->client->request('GET', '/evenements', ['tri' => 'e.id; DROP TABLE event']);
        self::assertResponseIsSuccessful();
    }

    public function testFullTicketCannotBeReserved(): void
    {
        $crawler = $this->client->request('GET', $this->url($this->published));
        self::assertCount(1, $crawler->filter('form[action^="/panier/ajouter/"]'));

        /** @var TicketType $ticket */
        $ticket = $this->published->getTicketTypes()->first();
        $this->reserveAll($ticket);

        $crawler = $this->client->request('GET', $this->url($this->published));
        self::assertSelectorTextContains('table', 'Complet');
        self::assertCount(0, $crawler->filter('form[action^="/panier/ajouter/"]'));
    }

    private function url(Event $event): string
    {
        return sprintf('/evenements/%d-%s', $event->getId(), $event->getSlug());
    }

    private function reserveAll(TicketType $ticket): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $user = (new User())->setEmail('catalogue@example.com')->setPassword('not-a-real-hash')
            ->setFirstName('Client')->setLastName('Test');
        $entityManager->persist($user);
        $entityManager->persist((new Reservation($user))->addItem($ticket, $ticket->getQuantity()));
        $entityManager->flush();
    }
}
