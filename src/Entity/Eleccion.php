<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Datos de la jornada que se configuran en pantalla. Hay una sola fila; sin ella se usan las variables de entorno.
 *
 * Las fechas son la hora de Colombia, sin zona. Para compararlas usa EleccionActual.
 */
#[ORM\Entity]
class Eleccion
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private ?string $institucion = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private ?string $nombre = null;

    #[ORM\Column]
    #[Assert\NotBlank]
    #[Assert\Range(min: 2000, max: 2100)]
    private ?int $anio = null;

    #[ORM\Column]
    #[Assert\NotBlank]
    #[Assert\Range(min: '2000-01-01', max: '2100-12-31', notInRangeMessage: 'Revisa el año de la fecha.')]
    private ?\DateTimeImmutable $inicio = null;

    #[ORM\Column]
    #[Assert\NotBlank]
    #[Assert\Range(min: '2000-01-01', max: '2100-12-31', notInRangeMessage: 'Revisa el año de la fecha.')]
    #[Assert\GreaterThan(propertyPath: 'inicio', message: 'El cierre debe ser posterior al inicio.')]
    private ?\DateTimeImmutable $fin = null;

    /** La página pública de propuestas se abre para todos los candidatos a la vez. */
    #[ORM\Column(options: ['default' => false])]
    private bool $propuestasPublicadas = false;

    /** Solo votan los estudiantes que un jurado habilite en /mesa. */
    #[ORM\Column(options: ['default' => false])]
    private bool $exigeMesa = false;

    /** Cuándo se publicaron los resultados. Solo vale si es posterior al cierre; consulta ResultadosService. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $publicada = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getInstitucion(): ?string
    {
        return $this->institucion;
    }

    public function setInstitucion(?string $institucion): static
    {
        $this->institucion = $institucion;

        return $this;
    }

    public function getNombre(): ?string
    {
        return $this->nombre;
    }

    public function setNombre(?string $nombre): static
    {
        $this->nombre = $nombre;

        return $this;
    }

    public function getAnio(): ?int
    {
        return $this->anio;
    }

    public function setAnio(?int $anio): static
    {
        $this->anio = $anio;

        return $this;
    }

    public function getInicio(): ?\DateTimeImmutable
    {
        return $this->inicio;
    }

    public function setInicio(?\DateTimeImmutable $inicio): static
    {
        $this->inicio = $inicio;

        return $this;
    }

    public function getFin(): ?\DateTimeImmutable
    {
        return $this->fin;
    }

    public function setFin(?\DateTimeImmutable $fin): static
    {
        $this->fin = $fin;

        return $this;
    }

    public function isPropuestasPublicadas(): bool
    {
        return $this->propuestasPublicadas;
    }

    public function setPropuestasPublicadas(bool $propuestasPublicadas): static
    {
        $this->propuestasPublicadas = $propuestasPublicadas;

        return $this;
    }

    public function isExigeMesa(): bool
    {
        return $this->exigeMesa;
    }

    public function setExigeMesa(bool $exigeMesa): static
    {
        $this->exigeMesa = $exigeMesa;

        return $this;
    }

    public function getPublicada(): ?\DateTimeImmutable
    {
        return $this->publicada;
    }

    public function setPublicada(?\DateTimeImmutable $publicada): static
    {
        $this->publicada = $publicada;

        return $this;
    }
}
