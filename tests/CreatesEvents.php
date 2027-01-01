<?php

namespace App\Tests;

use App\Entity\Category;
use App\Entity\Event;
use App\Entity\TicketType;
use App\Entity\Venue;
use App\Entity\Zone;

/** Builds valid test events (not persisted). */
trait CreatesEvents
{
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
