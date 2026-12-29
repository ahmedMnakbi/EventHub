<?php

namespace App\Controller;

use App\Controller\Admin\SafePaginationTrait;
use App\Entity\Reservation;
use App\Entity\User;
use App\Exception\PaymentException;
use App\Exception\ReservationException;
use App\Repository\PaymentRepository;
use App\Repository\ReservationRepository;
use App\Security\ReservationVoter;
use App\Service\ReservationService;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** "Mes réservations". */
#[Route('/compte/reservations')]
#[IsGranted('ROLE_USER')]
class ReservationController extends AbstractController
{
    use SafePaginationTrait;

    #[Route('', name: 'app_reservation_index', methods: ['GET'])]
    public function index(Request $request, ReservationRepository $repository, PaginatorInterface $paginator): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->render('reservation/index.html.twig', [
            'reservations' => $this->paginateSafely($paginator, $repository->createUserListQueryBuilder($user), $request, []),
        ]);
    }

    #[Route('/{reference:reservation}', name: 'app_reservation_show', methods: ['GET'])]
    #[IsGranted(ReservationVoter::ACCESS, 'reservation')]
    public function show(Reservation $reservation, PaymentRepository $paymentRepository): Response
    {
        return $this->render('reservation/show.html.twig', [
            'reservation' => $reservation,
            'payment' => $paymentRepository->findOneBy(['reservation' => $reservation]),
        ]);
    }

    #[Route('/{reference:reservation}/annuler', name: 'app_reservation_cancel', methods: ['POST'])]
    #[IsGranted(ReservationVoter::ACCESS, 'reservation')]
    public function cancel(Request $request, Reservation $reservation, ReservationService $reservationService): Response
    {
        if (!$this->isCsrfTokenValid('cancel-reservation-'.$reservation->getReference(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide, annulation refusée.');
        } else {
            try {
                $reservationService->cancel($reservation);
                $this->addFlash('success', 'Votre réservation est annulée.');
            } catch (ReservationException|PaymentException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        return $this->redirectToRoute('app_reservation_show', ['reference' => $reservation->getReference()]);
    }
}
