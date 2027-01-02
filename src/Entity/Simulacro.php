<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Práctica del recorrido de votación antes de la jornada. Hay una sola fila como máximo.
 */
#[ORM\Entity]
class Simulacro
{
    /** Para practicar aunque todavía no haya cargos con opciones. */
    public const CARGO_UNICO = [['id' => 1, 'nombre' => 'Práctica']];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Se cierra solo a esta hora, aunque nadie lo termine. */
    #[ORM\Column]
    private \DateTimeImmutable $fin;

    /**
     * Copia de los cargos que había al iniciarlo. Es nula en los simulacros anteriores a esta columna.
     *
     * @var list<array{id: int, nombre: string}>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $cargos;

    /** @param list<array{id: int, nombre: string}> $cargos */
    public function __construct(\DateTimeImmutable $fin, array $cargos)
    {
        $this->cargos = $cargos;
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

    /** @return list<array{id: int, nombre: string}> */
    public function getCargos(): array
    {
        return $this->cargos ?? self::CARGO_UNICO;
    }

    public function terminar(\DateTimeImmutable $fin): void
    {
        // La base guarda la hora sin zona y Doctrine la lee en la zona del servidor.
        $this->fin = $fin->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }
}
