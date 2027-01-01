<?php

namespace App\Service;

use App\Entity\Candidato;
use App\Entity\Eleccion;
use App\Entity\EleccionAnterior;
use App\Entity\Estudiante;
use App\Entity\Grado;
use App\Entity\Grupo;
use App\Entity\Sede;
use App\Entity\Sufragante;
use App\Entity\Voto;
use App\Repository\CandidatoRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\EventDispatcher\Event;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Deja la aplicación lista para otra elección: guarda los totales de la anterior y borra sus votos.
 */
class PrepararEleccionService
{
    /**
     * Se lanza dentro de la transacción, antes de borrar nada. Quien guarde otros datos de la
     * jornada los borra aquí, con DELETE: en MariaDB, TRUNCATE confirmaría la transacción.
     */
    public const EVENTO = 'eleccion.preparar';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CandidatoRepository $candidatos,
        private readonly EleccionActual $actual,
        private readonly AbrirVotacionService $votacion,
        private readonly EventDispatcherInterface $eventos,
        #[Autowire('%imagenes_candidatos%')] private readonly string $fotos,
    ) {
    }

    /**
     * Hace todos los cambios o ninguno.
     *
     * @param Eleccion $nueva Datos de la próxima elección. No se guarda este objeto, se copian sus datos.
     *
     * @return int Votos borrados
     */
    public function preparar(Eleccion $nueva, bool $borrarCandidatos, bool $borrarEstudiantes): int
    {
        $fotos = [];
        $votos = $this->em->wrapInTransaction(function () use ($nueva, $borrarCandidatos, $borrarEstudiantes, &$fotos): int {
            $eleccion = $this->actual->entidad();
            if ($this->em->contains($eleccion)) {
                // Otra persona pudo cambiar el horario desde que se abrió la página.
                $this->em->refresh($eleccion, LockMode::PESSIMISTIC_WRITE);
            }
            if ($this->votacion->estaAbierta()) {
                throw new \LogicException('No se puede preparar otra elección con la votación abierta.');
            }

            $votos = $this->archivar($eleccion);
            $this->eventos->dispatch(new Event(), self::EVENTO);

            if ($this->borrar(Voto::class) !== $votos) {
                throw new \RuntimeException('Se registró un voto mientras se preparaba la elección. No se borró nada.');
            }
            $this->borrar(Sufragante::class);

            if ($borrarCandidatos) {
                foreach ($this->candidatos->findBy(['enBlanco' => false]) as $candidato) {
                    $fotos[] = $candidato->getImagen();
                    $this->em->remove($candidato);
                }
            }
            if ($borrarEstudiantes) {
                array_map($this->borrar(...), [Estudiante::class, Grupo::class, Grado::class, Sede::class]);
            }

            $eleccion
                ->setNombre($nueva->getNombre())
                ->setAnio($nueva->getAnio())
                ->setInicio($nueva->getInicio())
                ->setFin($nueva->getFin());
            $this->em->persist($eleccion);

            return $votos;
        });

        foreach (array_filter($fotos) as $foto) {
            if (is_file($this->fotos.'/'.$foto)) {
                unlink($this->fotos.'/'.$foto);
            }
        }

        return $votos;
    }

    /** @return int Votos que tenía la elección */
    private function archivar(Eleccion $eleccion): int
    {
        $conteo = array_column($this->em->createQuery(
            'SELECT IDENTITY(v.candidato) AS candidato, COUNT(v.id) AS votos FROM '.Voto::class.' v GROUP BY v.candidato'
        )->getArrayResult(), 'votos', 'candidato');

        $total = array_sum($conteo);
        if (0 === $total) {
            return 0;
        }

        $this->em->persist(new EleccionAnterior(
            $eleccion->getInstitucion(),
            $eleccion->getNombre(),
            $eleccion->getAnio(),
            $eleccion->getInicio(),
            $eleccion->getFin(),
            $this->em->getRepository(Estudiante::class)->count([]),
            $this->em->getRepository(Sufragante::class)->count([]),
            array_map(static fn (Candidato $c) => [
                'numero' => $c->getNumero(),
                'nombre' => $c->getNombre(),
                'votos' => (int) ($conteo[$c->getId()] ?? 0),
            ], array_values($this->candidatos->enOrdenDeTarjeton())),
        ));

        return $total;
    }

    /** @param class-string $entidad */
    private function borrar(string $entidad): int
    {
        return $this->em->createQuery('DELETE FROM '.$entidad.' x')->execute();
    }
}
