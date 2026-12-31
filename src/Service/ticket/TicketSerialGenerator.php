<?php


namespace App\Service\ticket;

final class TicketSerialGenerator
{
public function generate(): string
{
return 'TKT-' . strtoupper(bin2hex(random_bytes(16)));
}
}
