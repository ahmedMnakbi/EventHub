
<?php

require __DIR__ . '/vendor/autoload.php';

use App\Service\ticket\TicketSerialGenerator;

$generator = new TicketSerialGenerator();

echo $generator->generate() . PHP_EOL;
echo $generator->generate() . PHP_EOL;
