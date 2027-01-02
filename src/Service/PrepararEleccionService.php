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
        private readonly HistorialService $historial,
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
        $votos = $this->historial->sinAnotarCadaDato(fn () => $this->em->wrapInTransaction(function () use ($nueva, $borrarCandidatos, $borrarEstudiantes, &$fotos): int {
            $eleccion = $this->actual->entidad();
            if ($this->em->contains($eleccion)) {
                // Otra persona pudo cambiar el horario desde que se abrió la página.
                $this->em->refresh($eleccion, LockMode::PESSIMISTIC_WRITE);
            }
            if ($this->votacion->estaAbierta()) {
                throw new \LogicException('No se puede preparar otra elección con la votación abierta.');
            }

            $anterior = clone $eleccion;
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
                $this->historial->olvidarEstudiantes();
            }

            $eleccion
                ->setNombre($nueva->getNombre())
                ->setAnio($nueva->getAnio())
                ->setInicio($nueva->getInicio())
                ->setFin($nueva->getFin());
            $this->em->persist($eleccion);
            $this->anotar($anterior, $nueva, $votos, $borrarCandidatos, $borrarEstudiantes);

            return $votos;
        }));

        foreach (array_filter($fotos) as $foto) {
            if (is_file($this->fotos.'/'.$foto)) {
                unlink($this->fotos.'/'.$foto);
            }
        }

        return $votos;
    }

    /** El historial se conserva de una elección a otra, para que conste quién borró los votos. */
    private function anotar(Eleccion $anterior, Eleccion $nueva, int $votos, bool $candidatos, bool $estudiantes): void
    {
        $nombre = static fn (Eleccion $e) => $e->getNombre().' '.$e->getAnio();
        $fecha = static fn (?\DateTimeImmutable $f) => $f?->format('d/m/Y H:i');
        $this->historial->registrar('eleccion', 'Preparó otra elección', $nombre($nueva), [
            HistorialService::dato('Elección', $nombre($anterior), $nombre($nueva)),
            HistorialService::dato('Inicio de la votación', $fecha($anterior->getInicio()), $fecha($nueva->getInicio())),
            HistorialService::dato('Cierre de la votación', $fecha($anterior->getFin()), $fecha($nueva->getFin())),
            HistorialService::dato('Votos borrados', null, (string) $votos),
            HistorialService::dato('Candidatos', null, $candidatos ? 'se borraron' : 'se conservaron'),
            HistorialService::dato('Estudiantes', null, $estudiantes ? 'se borraron' : 'se conservaron'),
        ]);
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

        $candidatos = $this->candidatos->enOrdenDeTarjeton();
        $variosCargos = \count(array_unique(array_map(static fn (Candidato $c) => $c->getVotacion()->getId(), $candidatos))) > 1;
        $this->em->persist(new EleccionAnterior(
            $eleccion->getInstitucion(),
            mb_substr($this->actual->nombre(), 0, 255),
            $eleccion->getAnio(),
            $eleccion->getInicio(),
            $eleccion->getFin(),
            $this->em->getRepository(Estudiante::class)->count([]),
            $this->em->getRepository(Sufragante::class)->count([]),
            array_map(static fn (Candidato $c) => ($variosCargos ? ['cargo' => $c->getVotacion()->getNombre()] : []) + [
                'numero' => $c->getNumero(),
                'nombre' => $c->getNombre(),
                'votos' => (int) ($conteo[$c->getId()] ?? 0),
            ], $candidatos),
        ));

        return $total;
    }

    /** @param class-string $entidad */
    private function borrar(string $entidad): int
    {
        return $this->em->createQuery('DELETE FROM '.$entidad.' x')->execute();
    }
}
