<?php

namespace App\Service;

use App\Entity\Eleccion;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Datos de la elección en curso: los guardados en pantalla o, si no hay, los de las variables de entorno.
 */
class EleccionActual implements ResetInterface
{
    private const ZONA = 'America/Bogota';

    private ?Eleccion $eleccion = null;

    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire(env: 'INSTITUCION')] private readonly string $institucion,
        #[Autowire(env: 'TIPO_DE_ELECCION')] private readonly string $nombre,
        #[Autowire(env: 'int:ANIO_ELECCION')] private readonly int $anio,
        #[Autowire(env: 'INICIO_VOTACION')] private readonly string $inicio,
        #[Autowire(env: 'FIN_VOTACION')] private readonly string $fin,
    ) {
    }

    /** Puede no estar guardada todavía. */
    public function entidad(): Eleccion
    {
        return $this->eleccion ??= $this->em->getRepository(Eleccion::class)->findOneBy([], ['id' => 'ASC'])
            ?? (new Eleccion())
                ->setInstitucion($this->institucion)
                ->setNombre($this->nombre)
                ->setAnio($this->anio)
                ->setInicio(new \DateTimeImmutable($this->inicio))
                ->setFin(new \DateTimeImmutable($this->fin));
    }

    public function institucion(): string
    {
        return $this->entidad()->getInstitucion();
    }

    public function nombre(): string
    {
        return $this->entidad()->getNombre();
    }

    public function anio(): int
    {
        return $this->entidad()->getAnio();
    }

    public function inicio(): \DateTimeImmutable
    {
        return $this->enColombia($this->entidad()->getInicio());
    }

    public function fin(): \DateTimeImmutable
    {
        return $this->enColombia($this->entidad()->getFin());
    }

    public function publicada(): ?\DateTimeImmutable
    {
        $publicada = $this->entidad()->getPublicada();

        return $publicada ? $this->enColombia($publicada) : null;
    }

    public function reset(): void
    {
        $this->eleccion = null;
    }

    private function enColombia(\DateTimeImmutable $hora): \DateTimeImmutable
    {
        return new \DateTimeImmutable($hora->format('Y-m-d H:i:s'), new \DateTimeZone(self::ZONA));
    }
}
