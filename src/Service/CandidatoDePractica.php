<?php

namespace App\Service;

use App\Entity\Candidato;

/**
 * Candidato ficticio del simulacro. No se guarda: solo sirve para dibujar el mismo tarjetón.
 *
 * El id es único en toda la página; el número se repite en cada cargo. Sin número es el voto en blanco.
 */
final class CandidatoDePractica extends Candidato
{
    public function __construct(private readonly int $opcion, string $nombre, ?int $numero = null)
    {
        parent::__construct();
        $this->setNombre($nombre);
        $this->setNumero($numero);
    }

    public function getId(): int
    {
        return $this->opcion;
    }

    public function isEnBlanco(): bool
    {
        return null === $this->getNumero();
    }
}
