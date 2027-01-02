<?php

namespace App\Repository;

use App\Entity\Estudiante;
use App\Service\Pagina;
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

    public function contarPorSede(?string $sede = null): int
    {
        $consulta = $this->createQueryBuilder('e')->select('COUNT(e.id)');
        if (null !== $sede) {
            $consulta->join('e.grupo', 'g')->join('g.grado', 'gr')->join('gr.sede', 's')
                ->where('s.nombre = :sede')->setParameter('sede', $sede);
        }

        return (int) $consulta->getQuery()->getSingleScalarResult();
    }

    /** @return Estudiante[] Por sede, grado, grupo y nombre, para repartir los códigos por salón. */
    public function paraImprimir(?string $sede, Pagina $pagina): array
    {
        $consulta = $this->createQueryBuilder('e')
            ->addSelect('g', 'gr', 's')
            ->join('e.grupo', 'g')
            ->join('g.grado', 'gr')
            ->join('gr.sede', 's')
            ->orderBy('s.nombre')
            ->addOrderBy('gr.id')
            ->addOrderBy('g.nombre')
            ->addOrderBy('e.nombre')
            ->addOrderBy('e.id')
            ->setFirstResult($pagina->salto())
            ->setMaxResults($pagina->porPagina);
        if (null !== $sede) {
            $consulta->where('s.nombre = :sede')->setParameter('sede', $sede);
        }

        return $consulta->getQuery()->getResult();
    }
}
