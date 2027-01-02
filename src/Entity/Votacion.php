<?php

namespace App\Entity;

use App\Repository\VotacionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Cargo que se elige en la jornada, como personero o contralor. En pantalla se llama «cargo».
 *
 * La migración deja siempre uno. Con uno solo, su nombre no se muestra a los votantes.
 */
#[ORM\Entity(repositoryClass: VotacionRepository::class)]
#[UniqueEntity(fields: ['nombre'], message: 'Ya hay un cargo con ese nombre.')]
class Votacion
{
    public const NOMBRE_INICIAL = 'Personero';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100, unique: true)]
    #[Assert\NotBlank(message: 'Escribe el nombre del cargo.')]
    #[Assert\Length(max: 100)]
    private string $nombre;

    /** Cuándo se publicaron sus resultados, en hora de Colombia. Solo vale si es posterior al cierre. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $publicada = null;

    public function __construct(string $nombre = '')
    {
        $this->nombre = $nombre;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNombre(): string
    {
        return $this->nombre;
    }

    public function setNombre(?string $nombre): static
    {
        $this->nombre = trim((string) $nombre);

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
