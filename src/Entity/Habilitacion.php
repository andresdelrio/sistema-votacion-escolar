<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * El jurado comprobó la identidad del estudiante y lo habilitó para votar una vez.
 *
 * No guarda la hora ni el equipo a propósito: no hacen falta y darían pistas sobre el voto.
 * Se vacía junto con Voto y Sufragante antes de otra elección.
 */
#[ORM\Entity]
class Habilitacion
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Estudiante $estudiante;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Usuario $jurado;

    public function __construct(Estudiante $estudiante, Usuario $jurado)
    {
        $this->estudiante = $estudiante;
        $this->jurado = $jurado;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEstudiante(): Estudiante
    {
        return $this->estudiante;
    }

    public function getJurado(): Usuario
    {
        return $this->jurado;
    }
}
