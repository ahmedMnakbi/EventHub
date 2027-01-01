<?php

namespace App\Security;

use App\Entity\Reservation;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * A client only has access to their own reservations. Administrators are not an
 * exception here: they will use their own pages in the back-office.
 *
 * @extends Voter<string, Reservation>
 */
class ReservationVoter extends Voter
{
    public const ACCESS = 'RESERVATION_ACCESS';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::ACCESS && $subject instanceof Reservation;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $subject->getUser() === $token->getUser();
    }
}
