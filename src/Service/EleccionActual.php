<?php

namespace App\Service;

use App\Entity\Candidato;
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
    private ?string $titulo = null;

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

    /**
     * Título general de la jornada. Si el nombre guardado menciona solo algunos de los cargos que se votan, como
     * «Elección de personero» cuando también se elige contralor, los nombra a todos. Otro nombre se respeta.
     * El que escribió el administrador está en entidad()->getNombre().
     */
    public function nombre(): string
    {
        return $this->titulo ??= $this->titulo($this->entidad()->getNombre());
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

    public function reset(): void
    {
        $this->eleccion = null;
        $this->titulo = null;
    }

    private function titulo(string $nombre): string
    {
        // Solo los cargos con opciones, que son los que tienen tarjetón.
        $cargos = array_column($this->em->createQuery(
            'SELECT DISTINCT v.id, v.nombre FROM '.Candidato::class.' c JOIN c.votacion v ORDER BY v.id'
        )->getArrayResult(), 'nombre');
        // «Elección de contralor», escrito como nombre del cargo, es «contralor».
        $cargos = array_map(static fn (string $c) => preg_replace('/^(elecci[oó]n|votaci[oó]n)\s+(de\s+(la|las|los)|del?)\s+(?=\S)/iu', '', $c), $cargos);
        $delNombre = ' '.implode(' ', self::palabras($nombre));
        $raices = array_map(self::raices(...), $cargos);
        $primeras = array_count_values(array_column($raices, 0));
        $mencionados = array_filter($raices, static function (array $suyas) use ($delNombre, $primeras): bool {
            // «Representante de primaria» y «Representante de bachillerato» solo se distinguen por el resto del nombre.
            $busca = $primeras[$suyas[0]] > 1 ? $suyas : [$suyas[0]];

            // Una palabra corta («10», «B») debe estar completa.
            return $busca === array_filter($busca, static fn (string $raiz) => str_contains($delNombre.' ', ' '.$raiz.(mb_strlen($raiz) > 3 ? '' : ' ')));
        });
        if (\count($cargos) < 2 || !$mencionados || \count($mencionados) === \count($cargos)) {
            return $nombre;
        }

        // «CONTRALOR» o «PAE» quedan como se escribieron; «Contralor» va en minúscula dentro de la frase.
        $cargos = array_map(static fn (string $c) => preg_match('/^\p{Lu}\p{Ll}/u', $c) ? mb_strtolower(mb_substr($c, 0, 1)).mb_substr($c, 1) : $c, $cargos);
        $ultimo = array_pop($cargos);

        return 'Elección de '.implode(', ', $cargos).(preg_match('/^h?[ií](?![ae])/iu', $ultimo) ? ' e ' : ' y ').$ultimo;
    }

    /**
     * El comienzo de cada palabra, sin artículos ni preposiciones: «Personero» y «Personería» son el mismo cargo.
     *
     * @return non-empty-list<string>
     */
    private static function raices(string $cargo): array
    {
        $raices = array_map(static fn (string $palabra) => mb_substr($palabra, 0, 6), self::palabras($cargo));

        return $raices ?: [self::simple($cargo)];
    }

    /** @return list<string> */
    private static function palabras(string $texto): array
    {
        $palabras = preg_split('/[^\p{L}\p{N}]+/u', self::simple($texto), -1, \PREG_SPLIT_NO_EMPTY);

        return array_values(array_diff($palabras, ['de', 'del', 'el', 'la', 'los', 'las', 'y', 'e']));
    }

    private static function simple(string $texto): string
    {
        return strtr(mb_strtolower(trim($texto)), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']);
    }

    /** Las fechas se guardan en hora de Colombia, pero Doctrine las lee con la zona del servidor. */
    public function enColombia(\DateTimeImmutable $hora): \DateTimeImmutable
    {
        return new \DateTimeImmutable($hora->format('Y-m-d H:i:s'), new \DateTimeZone(self::ZONA));
    }
}
