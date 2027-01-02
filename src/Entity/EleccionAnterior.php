<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Resumen de una elección ya terminada, que se guarda al preparar la siguiente.
 *
 * Solo lleva totales: ni los votos uno a uno ni quién votó.
 */
#[ORM\Entity(readOnly: true)]
class EleccionAnterior
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @param list<array{cargo?: string, numero: ?int, nombre: string, votos: int}> $resultados En el orden del tarjetón. Con varios cargos, cada opción dice el suyo. */
    public function __construct(
        #[ORM\Column(length: 255)] private string $institucion,
        #[ORM\Column(length: 255)] private string $nombre,
        #[ORM\Column] private int $anio,
        #[ORM\Column] private \DateTimeImmutable $inicio,
        #[ORM\Column] private \DateTimeImmutable $fin,
        #[ORM\Column] private int $estudiantes,
        #[ORM\Column] private int $votantes,
        #[ORM\Column(type: Types::JSON)] private array $resultados,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getInstitucion(): string
    {
        return $this->institucion;
    }

    public function getNombre(): string
    {
        return $this->nombre;
    }

    public function getAnio(): int
    {
        return $this->anio;
    }

    public function getInicio(): \DateTimeImmutable
    {
        return $this->inicio;
    }

    public function getFin(): \DateTimeImmutable
    {
        return $this->fin;
    }

    public function getEstudiantes(): int
    {
        return $this->estudiantes;
    }

    public function getVotantes(): int
    {
        return $this->votantes;
    }

    /** @return list<array{cargo?: string, numero: ?int, nombre: string, votos: int}> */
    public function getResultados(): array
    {
        return $this->resultados;
    }

    /** @return array<string, list<array{cargo?: string, numero: ?int, nombre: string, votos: int}>> Los resultados por cargo. Con uno solo, la clave va vacía. */
    public function getResultadosPorCargo(): array
    {
        $cargos = [];
        foreach ($this->resultados as $resultado) {
            $cargos[$resultado['cargo'] ?? ''][] = $resultado;
        }

        return $cargos;
    }
}
