<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Práctica del recorrido de votación antes de la jornada. Hay una sola fila como máximo.
 */
#[ORM\Entity]
class Simulacro
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Se cierra solo a esta hora, aunque nadie lo termine. */
    #[ORM\Column]
    private \DateTimeImmutable $fin;

    public function __construct(\DateTimeImmutable $fin)
    {
        $this->terminar($fin);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFin(): \DateTimeImmutable
    {
        return $this->fin;
    }

    public function terminar(\DateTimeImmutable $fin): void
    {
        // La base guarda la hora sin zona y Doctrine la lee en la zona del servidor.
        $this->fin = $fin->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }
}
