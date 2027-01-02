<?php

namespace App\Entity;

use App\Repository\CandidatoRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

#[ORM\Entity(repositoryClass: CandidatoRepository::class)]
#[UniqueEntity(fields: ['votacion', 'numero'], errorPath: 'numero', message: 'Otro candidato ya tiene este número.')]
class Candidato
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Cargo al que aspira. El voto en blanco también pertenece a uno. */
    #[ORM\ManyToOne(cascade: ['persist'])]
    #[ORM\JoinColumn(nullable: false)]
    private ?Votacion $votacion = null;

    #[ORM\Column(length: 255)]
    private ?string $nombre = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $documento = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $eslogan = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $imagen = null;

    /** Una por línea, para la página pública de propuestas. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $propuestas = null;

    /** Número en el tarjetón. El voto en blanco no lleva. */
    #[ORM\Column(nullable: true)]
    private ?int $numero = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $enBlanco = false;

    #[ORM\OneToMany(mappedBy: 'candidato', targetEntity: Voto::class)]
    private Collection $votos;

    public function __construct()
    {
        $this->votos = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getVotacion(): ?Votacion
    {
        return $this->votacion;
    }

    public function setVotacion(Votacion $votacion): static
    {
        $this->votacion = $votacion;

        return $this;
    }

    public function getNombre(): ?string
    {
        return $this->nombre;
    }

    public function setNombre(string $nombre): static
    {
        $this->nombre = $nombre;

        return $this;
    }

    public function getDocumento(): ?string
    {
        return $this->documento;
    }

    public function setDocumento(?string $documento): static
    {
        $this->documento = $documento;

        return $this;
    }

    public function getEslogan(): ?string
    {
        return $this->eslogan;
    }

    public function setEslogan(?string $eslogan): static
    {
        $this->eslogan = $eslogan;

        return $this;
    }

    public function getPropuestas(): ?string
    {
        return $this->propuestas;
    }

    public function setPropuestas(?string $propuestas): static
    {
        $this->propuestas = $propuestas;

        return $this;
    }

    /**
     * Sin líneas vacías ni las viñetas o números que trae un texto copiado de Word.
     *
     * @return list<string>
     */
    public function getListaPropuestas(): array
    {
        $lineas = preg_split('/\R/u', $this->propuestas ?? '');
        $lineas = array_map(static fn (string $linea) => trim(preg_replace('/^\s*(?:[-–•*·]|\d{1,2}[.)])\s+/u', '', $linea)), $lineas);

        return array_values(array_filter($lineas, static fn (string $linea) => '' !== $linea));
    }

    public function getImagen(): ?string
    {
        return $this->imagen;
    }

    public function setImagen(string $imagen): static
    {
        $this->imagen = $imagen;

        return $this;
    }

    public function getNumero(): ?int
    {
        return $this->numero;
    }

    public function setNumero(?int $numero): static
    {
        $this->numero = $numero;

        return $this;
    }

    public function isEnBlanco(): bool
    {
        return $this->enBlanco;
    }

    public static function votoEnBlanco(Votacion $votacion): self
    {
        $candidato = new self();
        $candidato->votacion = $votacion;
        $candidato->nombre = 'Voto en blanco';
        $candidato->enBlanco = true;

        return $candidato;
    }

    /**
     * @return Collection<int, Voto>
     */
    public function getVotos(): Collection
    {
        return $this->votos;
    }

    public function addVoto(Voto $voto): static
    {
        if (!$this->votos->contains($voto)) {
            $this->votos->add($voto);
            $voto->setCandidato($this);
        }

        return $this;
    }

    public function removeVoto(Voto $voto): static
    {
        if ($this->votos->removeElement($voto)) {
            // set the owning side to null (unless already changed)
            if ($voto->getCandidato() === $this) {
                $voto->setCandidato(null);
            }
        }

        return $this;
    }
}
