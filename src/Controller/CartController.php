<?php

namespace App\Controller;

use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Exception\CartException;
use App\Service\Cart;
use App\Service\CartLine;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** The cart is open to visitors: an account is only needed to validate the reservation. */
#[Route('/panier')]
class CartController extends AbstractController
{
    public function __construct(private readonly Cart $cart)
    {
    }

    #[Route('', name: 'app_cart', methods: ['GET'])]
    public function show(): Response
    {
        $lines = $this->cart->getLines();

        return $this->render('cart/show.html.twig', [
            'lines' => $lines,
            'event' => $lines !== [] ? $lines[0]->ticketType->getEvent() : null,
            'total' => array_reduce($lines, fn (string $sum, CartLine $line) => bcadd($sum, $line->getSubtotal(), 2), '0.00'),
            'max_places' => Reservation::MAX_PLACES,
        ]);
    }

    #[Route('/ajouter/{id<\d+>}', name: 'app_cart_add', methods: ['POST'])]
    public function add(Request $request, TicketType $ticketType): Response
    {
        // A draft must stay invisible, even to someone who guesses the id of its tickets.
        if (!$ticketType->getEvent()->isPublished()) {
            throw $this->createNotFoundException();
        }

        if ($this->isTokenValid($request, 'cart-add-'.$ticketType->getId())) {
            try {
                if ($this->cart->add($ticketType, $this->getQuantity($request))) {
                    $this->addFlash('info', 'Votre panier concernait un autre événement : il a été remplacé.');
                }
                $this->addFlash('success', sprintf('Billet « %s » ajouté au panier.', $ticketType->getName()));
            } catch (CartException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        return $this->redirectToRoute('app_cart');
    }

    #[Route('/modifier/{id<\d+>}', name: 'app_cart_update', methods: ['POST'])]
    public function update(Request $request, TicketType $ticketType): Response
    {
        if ($this->isTokenValid($request, 'cart-update-'.$ticketType->getId())) {
            try {
                $this->cart->update($ticketType, $this->getQuantity($request));
                $this->addFlash('success', 'Quantité modifiée.');
            } catch (CartException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        return $this->redirectToRoute('app_cart');
    }

    // Takes the id and not the entity: a ticket type deleted meanwhile can still be removed.
    #[Route('/retirer/{id<\d+>}', name: 'app_cart_remove', methods: ['POST'])]
    public function remove(Request $request, int $id): Response
    {
        if ($this->isTokenValid($request, 'cart-remove-'.$id)) {
            $this->cart->remove($id);
            $this->addFlash('success', 'Billet retiré du panier.');
        }

        return $this->redirectToRoute('app_cart');
    }

    #[Route('/vider', name: 'app_cart_clear', methods: ['POST'])]
    public function clear(Request $request): Response
    {
        if ($this->isTokenValid($request, 'cart-clear')) {
            $this->cart->clear();
            $this->addFlash('success', 'Panier vidé.');
        }

        return $this->redirectToRoute('app_cart');
    }

    private function isTokenValid(Request $request, string $tokenId): bool
    {
        if ($this->isCsrfTokenValid($tokenId, $request->getPayload()->getString('_token'))) {
            return true;
        }
        $this->addFlash('danger', 'Jeton de sécurité invalide, réessayez.');

        return false;
    }

    /** Anything that is not a whole number becomes 0, which the cart refuses with a message. */
    private function getQuantity(Request $request): int
    {
        return filter_var($request->getPayload()->getString('quantity'), \FILTER_VALIDATE_INT) ?: 0;
    }
}
