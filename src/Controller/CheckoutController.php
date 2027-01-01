<?php

namespace App\Controller;

use App\Entity\User;
use App\Exception\CartException;
use App\Service\Cart;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Validation of the cart. A visitor is sent to the login page, then comes back here with the same cart. */
#[Route('/panier/validation')]
#[IsGranted('ROLE_USER')]
class CheckoutController extends AbstractController
{
    #[Route('', name: 'app_checkout', methods: ['GET'])]
    public function show(Cart $cart): Response
    {
        $lines = $cart->getLines();
        if ($lines === []) {
            return $this->redirectToRoute('app_cart');
        }

        return $this->render('cart/checkout.html.twig', [
            'lines' => $lines,
            'event' => $lines[0]->ticketType->getEvent(),
            'total' => $cart->getTotal($lines),
        ]);
    }

    #[Route('', name: 'app_checkout_confirm', methods: ['POST'])]
    public function confirm(Request $request, ReservationService $reservationService): Response
    {
        if (!$this->isCsrfTokenValid('checkout', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide, réessayez.');

            return $this->redirectToRoute('app_cart');
        }

        /** @var User $user */
        $user = $this->getUser();
        try {
            $reservation = $reservationService->createFromCart($user);
        } catch (CartException $e) {
            $this->addFlash('danger', $e->getMessage());

            return $this->redirectToRoute('app_cart');
        }
        $this->addFlash('success', 'Votre réservation est enregistrée.');

        return $this->redirectToRoute('app_reservation_show', ['reference' => $reservation->getReference()]);
    }
}
