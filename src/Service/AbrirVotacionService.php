<?php

namespace App\Service;

use App\Entity\Voto;
use Doctrine\ORM\EntityManagerInterface;

class AbrirVotacionService
{
    public function __construct(
        private readonly EleccionActual $eleccion,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * Indica si en este momento se pueden recibir votos.
     */
    public function estaAbierta(): bool
    {
        return $this->haIniciado() && !$this->haTerminado();
    }

    public function haIniciado(): bool
    {
        return new \DateTimeImmutable() > $this->eleccion->inicio();
    }

    public function haTerminado(): bool
    {
        return new \DateTimeImmutable() > $this->eleccion->fin();
    }

    public function hayVotos(): bool
    {
        return $this->em->getRepository(Voto::class)->count([]) > 0;
    }

    /** Los candidatos no cambian mientras se vota ni cuando ya hay votos. */
    public function candidatosBloqueados(): bool
    {
        return $this->estaAbierta() || $this->hayVotos();
    }

    /** Con votos y la jornada cerrada los resultados ya se pueden ver, así que no se reabre. */
    public function horarioBloqueado(): bool
    {
        return $this->haTerminado() && $this->hayVotos();
    }
}
