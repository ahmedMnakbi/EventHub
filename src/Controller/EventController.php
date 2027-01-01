<?php

namespace App\Controller;

use App\Controller\Admin\SafePaginationTrait;
use App\Entity\Reservation;
use App\Enum\EventStatus;
use App\Repository\CategoryRepository;
use App\Repository\EventRepository;
use App\Repository\TicketTypeRepository;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/evenements')]
class EventController extends AbstractController
{
    use SafePaginationTrait;

    #[Route('', name: 'app_event_index', methods: ['GET'])]
    public function index(Request $request, EventRepository $events, CategoryRepository $categories, PaginatorInterface $paginator): Response
    {
        $query = $request->query;
        $filters = [
            'q' => trim($query->getString('q')),
            'categorie' => (int) $query->getString('categorie'),
            'ville' => trim($query->getString('ville')),
            'du' => $query->getString('du'),
            'au' => $query->getString('au'),
            'prix' => $query->getString('prix'),
            'tri' => $query->getString('tri', 'date'),
        ];

        $qb = $events->createCatalogueQueryBuilder(
            $filters['q'],
            $filters['categorie'],
            $filters['ville'],
            $this->parseDate($filters['du']),
            $this->parseDate($filters['au']),
            is_numeric($filters['prix']) ? max(0.0, (float) $filters['prix']) : null,
            $filters['tri'],
        );

        return $this->render('event/index.html.twig', [
            'events' => $this->paginateSafely($paginator, $qb, $request, ['e.id'], 9),
            'categories' => $categories->findBy([], ['name' => 'ASC']),
            'cities' => $events->findUpcomingCities(),
            'filters' => $filters,
        ]);
    }

    #[Route('/{id}-{slug}', name: 'app_event_show', requirements: ['id' => '\\d{1,9}', 'slug' => '[A-Za-z0-9-]+'], methods: ['GET'])]
    public function show(int $id, string $slug, EventRepository $events, TicketTypeRepository $ticketTypes): Response
    {
        $event = $events->findOneBy(['id' => $id, 'status' => EventStatus::Published]);
        if ($event === null) {
            throw $this->createNotFoundException('Événement introuvable.');
        }
        if ($event->getSlug() !== $slug) {
            return $this->redirectToRoute('app_event_show', ['id' => $id, 'slug' => $event->getSlug()], 301);
        }

        return $this->render('event/show.html.twig', [
            'event' => $event,
            'remaining' => $ticketTypes->getRemainingByEvent($event),
            'max_places' => Reservation::MAX_PLACES,
        ]);
    }

    /** Returns null for an empty or malformed date (the filter is then ignored). */
    private function parseDate(string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
