<?php

namespace App\Repository;

use App\Entity\Estudiante;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Estudiante>
 *
 * @method Estudiante|null find($id, $lockMode = null, $lockVersion = null)
 * @method Estudiante|null findOneBy(array $criteria, array $orderBy = null)
 * @method Estudiante[]    findAll()
 * @method Estudiante[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class EstudianteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Estudiante::class);
    }

    /** @return Estudiante[] Por sede, grado, grupo y nombre, para repartir los códigos por salón. */
    public function paraImprimir(?string $sede = null): array
    {
        $consulta = $this->createQueryBuilder('e')
            ->addSelect('g', 'gr', 's')
            ->join('e.grupo', 'g')
            ->join('g.grado', 'gr')
            ->join('gr.sede', 's')
            ->orderBy('s.nombre')
            ->addOrderBy('gr.id')
            ->addOrderBy('g.nombre')
            ->addOrderBy('e.nombre');
        if (null !== $sede) {
            $consulta->where('s.nombre = :sede')->setParameter('sede', $sede);
        }

        return $consulta->getQuery()->getResult();
    }
}
