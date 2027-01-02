<?php

namespace App\Repository;

use App\Entity\Candidato;
use App\Entity\Votacion;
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
}
