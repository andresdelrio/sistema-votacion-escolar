<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Una línea del historial de cambios. No se edita ni se borra desde la aplicación.
 *
 * Nunca lleva votos, habilitaciones, contraseñas, códigos de votación ni documentos. Lo escribe HistorialService.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'historial')]
#[ORM\Index(name: 'IDX_HISTORIAL_TEMA', columns: ['tema'])]
class Cambio
{
    public const TEMAS = [
        'eleccion' => 'Elección',
        'candidatos' => 'Candidatos',
        'estudiantes' => 'Estudiantes',
        'cuentas' => 'Cuentas',
        'simulacro' => 'Simulacro',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $fecha;

    /**
     * El autor se copia, sin enlazar su cuenta: el historial debe decir lo mismo aunque la cuenta cambie.
     *
     * @param list<array{dato: string, antes: ?string, despues: ?string}> $cambios Sin antes ni después, solo consta que el dato cambió
     */
    public function __construct(
        #[ORM\Column(length: 20)] private string $tema,
        #[ORM\Column(length: 255)] private string $accion,
        /** Nombre del candidato, el estudiante o la cuenta. */
        #[ORM\Column(length: 255, nullable: true)] private ?string $sobre,
        #[ORM\Column(type: Types::JSON)] private array $cambios,
        #[ORM\Column(length: 255)] private string $autor,
        #[ORM\Column(length: 180, nullable: true)] private ?string $correo,
    ) {
        $this->fecha = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFecha(): \DateTimeImmutable
    {
        return $this->fecha;
    }

    public function getTema(): string
    {
        return $this->tema;
    }

    public function getNombreTema(): string
    {
        return self::TEMAS[$this->tema] ?? $this->tema;
    }

    public function getAccion(): string
    {
        return $this->accion;
    }

    public function getSobre(): ?string
    {
        return $this->sobre;
    }

    /** @return list<array{dato: string, antes: ?string, despues: ?string}> */
    public function getCambios(): array
    {
        return $this->cambios;
    }

    public function getAutor(): string
    {
        return $this->autor;
    }

    public function getCorreo(): ?string
    {
        return $this->correo;
    }
}
