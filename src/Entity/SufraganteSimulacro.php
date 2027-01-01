<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Tarjeta que ya votó en el simulacro: la de un estudiante o una de prueba.
 */
#[ORM\Entity]
class SufraganteSimulacro
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50, unique: true)]
    private string $documento;

    public function __construct(string $documento)
    {
        $this->documento = $documento;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDocumento(): string
    {
        return $this->documento;
    }
}
