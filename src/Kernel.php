<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function __construct(string $environment, bool $debug)
    {
        // Las fechas de la votación se escriben en hora de Colombia. Sin esto, la cuenta
        // regresiva depende de la zona horaria con que esté configurado cada servidor.
        date_default_timezone_set('America/Bogota');

        parent::__construct($environment, $debug);
    }
}
