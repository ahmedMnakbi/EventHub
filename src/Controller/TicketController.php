<?php

namespace App\Controller;

use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use App\Repository\TicketRepository;
use App\Security\ReservationVoter;
use App\Service\ticket\TicketIssuer;
use App\Service\ticket\TicketPdfGenerator;
use App\Service\ticket\TicketQrCodeGenerator;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class TicketController extends AbstractController
{
    #[Route('/compte/reservations/{reference:reservation}/billets', name: 'app_ticket_download', methods: ['GET'])]
    #[IsGranted(ReservationVoter::ACCESS, 'reservation')]
    public function download(
        Reservation $reservation,
        EntityManagerInterface $entityManager,
        TicketIssuer $issuer,
        TicketRepository $tickets,
        TicketQrCodeGenerator $qrCodes,
        TicketPdfGenerator $pdf,
        #[Autowire('%kernel.project_dir%/var/tickets')] string $directory,
    ): BinaryFileResponse {
        if ($reservation->getStatus() !== ReservationStatus::Confirmed) {
            throw $this->createNotFoundException('Aucun billet pour cette réservation.');
        }

        // Outside public/: the file can only be read through this page.
        $path = $directory.'/'.$reservation->getReference().'.pdf';
        if (!is_file($path)) {
            // Also covers the reservations confirmed before tickets existed.
            $entityManager->wrapInTransaction(function () use ($entityManager, $reservation, $issuer): void {
                $entityManager->refresh($reservation, LockMode::PESSIMISTIC_WRITE);
                $issuer->issue($reservation);
            });

            $pages = [];
            foreach ($tickets->findByReservation($reservation) as $ticket) {
                $pages[] = ['ticket' => $ticket, 'qr' => $qrCodes->generateDataUri($ticket->getSerial())];
            }
            (new Filesystem())->dumpFile($path, $pdf->generate($this->renderView('ticket/pdf.html.twig', [
                'reservation' => $reservation,
                'pages' => $pages,
            ])));
        }

        $response = $this->file($path, 'billets-'.$reservation->getReference().'.pdf', ResponseHeaderBag::DISPOSITION_ATTACHMENT);
        $response->setPrivate();

        return $response;
    }
}
