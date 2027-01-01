<?php

namespace App\EventSubscriber;

use App\Service\EleccionActual;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Al preparar otra elección se retira la página de propuestas; quien lanza el evento guarda los cambios.
 */
#[AsEventListener(event: 'eleccion.preparar')]
final class RetirarPropuestasListener
{
    public function __construct(private readonly EleccionActual $eleccion)
    {
    }

    public function __invoke(): void
    {
        $this->eleccion->entidad()->setPropuestasPublicadas(false);
    }
}
