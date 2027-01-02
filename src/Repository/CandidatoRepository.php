<?php

namespace App\Repository;

use App\Entity\Candidato;
use App\Entity\Votacion;
use App\Service\Estudiante\PrepararDatosEstudianteService;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Candidato>
 *
 * @method Candidato|null find($id, $lockMode = null, $lockVersion = null)
 * @method Candidato|null findOneBy(array $criteria, array $orderBy = null)
 * @method Candidato[]    findAll()
 * @method Candidato[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class CandidatoRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Candidato::class);
    }

    /**
     * Por número; los que no tienen, por orden de creación; el voto en blanco, al final.
     * Sin indicar el cargo, los de todos, uno detrás de otro.
     *
     * @return list<Candidato>
     */
    public function enOrdenDeTarjeton(?Votacion $votacion = null): array
    {
        $consulta = $this->createQueryBuilder('c')->addSelect('v')->join('c.votacion', 'v')->orderBy('c.id');
        if ($votacion) {
            $consulta->where('v = :votacion')->setParameter('votacion', $votacion);
        }
        $candidatos = $consulta->getQuery()->getResult();
        usort($candidatos, static fn (Candidato $a, Candidato $b) => [$a->getVotacion()->getId(), $a->isEnBlanco(), $a->getNumero() ?? PHP_INT_MAX] <=> [$b->getVotacion()->getId(), $b->isEnBlanco(), $b->getNumero() ?? PHP_INT_MAX]);

        return $candidatos;
    }

    /**
     * Para el panel: todos los cargos, también los que no tienen candidatos.
     *
     * @return list<array{cargo: Votacion, candidatos: list<Candidato>, hay_blanco: bool}>
     */
    public function porCargo(): array
    {
        $cargos = $this->getEntityManager()->getRepository(Votacion::class);
        $candidatos = $this->enOrdenDeTarjeton();

        return array_map(static function (Votacion $cargo) use ($candidatos): array {
            $suyos = array_values(array_filter($candidatos, static fn (Candidato $c) => $c->getVotacion() === $cargo));

            return [
                'cargo' => $cargo,
                'candidatos' => $suyos,
                'hay_blanco' => (bool) array_filter($suyos, static fn (Candidato $c) => $c->isEnBlanco()),
            ];
        }, $cargos->findBy([], ['id' => 'ASC']) ?: [$cargos->principal()]);
    }

    /** @return list<string> Nombres de quienes aspiran a más de un cargo, según su documento */
    public function enVariosCargos(): array
    {
        $cargos = $nombres = [];
        foreach ($this->enOrdenDeTarjeton() as $candidato) {
            $documento = PrepararDatosEstudianteService::normalizarDocumento((string) $candidato->getDocumento());
            if ('' !== $documento && !$candidato->isEnBlanco()) {
                $cargos[$documento][$candidato->getVotacion()->getId()] = true;
                $nombres[$documento] ??= $candidato->getNombre();
            }
        }

        return array_values(array_intersect_key($nombres, array_filter($cargos, static fn (array $suyos) => \count($suyos) > 1)));
    }
}
