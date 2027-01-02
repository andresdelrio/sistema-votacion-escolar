<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Voto de práctica. Vive en su propia tabla para que nunca entre en los resultados ni en las actas.
 */
#[ORM\Entity]
class VotoSimulacro
{
    /** Aleatorio, como en Voto, para no revelar quién votó por cada opción. */
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    /** Id de una opción ficticia de SimulacroService::tarjetones(). Es distinto en cada cargo. */
    #[ORM\Column]
    private int $opcion;

    public function __construct(int $opcion)
    {
        $this->id = Uuid::v4();
        $this->opcion = $opcion;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOpcion(): int
    {
        return $this->opcion;
    }
}
