<?php

require __DIR__ . '/vendor/autoload.php';

use App\Service\ticket\TicketQrCodeGenerator;

$generator = new TicketQrCodeGenerator();

$dataUri = $generator->generateDataUri('TKT-TEST123456');

file_put_contents(
    __DIR__ . '/test-ticket.png',
    base64_decode(explode(',', $dataUri)[1])
);

echo "QR Code generated successfully!";
