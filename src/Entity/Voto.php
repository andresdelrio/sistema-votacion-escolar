<?php

namespace App\Entity;

use App\Repository\VotoRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: VotoRepository::class)]
class Voto
{
    /**
     * Aleatorio a propósito: un número consecutivo coincidiría con el de Sufragante
     * y revelaría por quién votó cada estudiante. No añadir fecha ni otro dato de orden.
     */
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'votos')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Candidato $candidato = null;

    public function __construct()
    {
        $this->id = Uuid::v4();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCandidato(): ?Candidato
    {
        return $this->candidato;
    }

    public function setCandidato(?Candidato $candidato): static
    {
        $this->candidato = $candidato;

        return $this;
    }
}
