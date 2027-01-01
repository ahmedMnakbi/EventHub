<?php

namespace App\Controller;

use App\Entity\Reservation;
use App\Exception\PaymentException;
use App\Security\ReservationVoter;
use App\Service\PaymentService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** The client goes to Stripe and comes back. */
#[Route('/compte/reservations/{reference:reservation}')]
#[IsGranted('ROLE_USER')]
#[IsGranted(ReservationVoter::ACCESS, 'reservation')]
class PaymentController extends AbstractController
{
    #[Route('/payer', name: 'app_payment_start', methods: ['POST'])]
    public function start(Request $request, Reservation $reservation, PaymentService $paymentService): Response
    {
        $parameters = ['reference' => $reservation->getReference()];
        if (!$this->isCsrfTokenValid('pay-reservation-'.$reservation->getReference(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide, réessayez.');

            return $this->redirectToRoute('app_reservation_show', $parameters);
        }

        try {
            return $this->redirect($paymentService->start(
                $reservation,
                $this->generateUrl('app_payment_success', $parameters, UrlGeneratorInterface::ABSOLUTE_URL),
                $this->generateUrl('app_payment_cancelled', $parameters, UrlGeneratorInterface::ABSOLUTE_URL),
            ), Response::HTTP_SEE_OTHER);
        } catch (PaymentException $e) {
            $this->addFlash('danger', $e->getMessage());

            return $this->redirectToRoute('app_reservation_show', $parameters);
        }
    }

    /** Only shows the state of the reservation: anyone can type this address, so it confirms nothing. */
    #[Route('/paiement-reussi', name: 'app_payment_success', methods: ['GET'])]
    public function success(Reservation $reservation): Response
    {
        return $this->render('payment/success.html.twig', ['reservation' => $reservation]);
    }

    #[Route('/paiement-annule', name: 'app_payment_cancelled', methods: ['GET'])]
    public function cancelled(Reservation $reservation): Response
    {
        return $this->render('payment/cancelled.html.twig', ['reservation' => $reservation]);
    }
}
