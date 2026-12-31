<?php

namespace App\Service\ticket;

use Dompdf\Dompdf;
use Dompdf\Options;

final class TicketPdfGenerator
{
    public function generate(string $html): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }
}
