<?php

namespace App\Service\ticket;

use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;

final class TicketQrCodeGenerator
{
    public function generateDataUri(string $payload): string
    {
        if (trim($payload) === '') {
            throw new \InvalidArgumentException(
                'Le contenu du QR code ne peut pas Ãªtre vide.'
            );
        }

        $qrCode = new QrCode(
            data: $payload,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 300,
            margin: 10
        );

        $writer = new PngWriter();

        return $writer->write($qrCode)->getDataUri();
    }
}
