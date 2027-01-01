<?php

namespace App\Command;

use App\Repository\ReservationRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Tidies up the statuses, for example with a scheduled task. The places do not wait for it:
 * TicketTypeRepository already ignores the reservations that have expired.
 */
#[AsCommand(name: 'app:cancel-unpaid-reservations', description: 'Annule les réservations dont le délai de paiement est dépassé')]
class CancelUnpaidReservationsCommand extends Command
{
    public function __construct(private readonly ReservationRepository $reservationRepository)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        (new SymfonyStyle($input, $output))->success(sprintf('%d réservation(s) annulée(s).', $this->reservationRepository->cancelExpired()));

        return Command::SUCCESS;
    }
}
