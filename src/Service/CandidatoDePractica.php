<?php

namespace App\Service;

use App\Entity\Candidato;

/**
 * Candidato ficticio del simulacro. No se guarda: solo sirve para dibujar el mismo tarjetón.
 */
final class CandidatoDePractica extends Candidato
{
    public function __construct(private readonly int $opcion, string $nombre, private readonly bool $blanco = false)
    {
        parent::__construct();
        $this->setNombre($nombre);
        $this->setNumero($blanco ? null : $opcion);
    }

    public function getId(): int
    {
        return $this->opcion;
    }

    public function isEnBlanco(): bool
    {
        return $this->blanco;
    }
}
