<?php

namespace App\Repository;

use App\Entity\Votacion;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Votacion>
 */
class VotacionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Votacion::class);
    }

    /** @return list<Votacion> En el orden en que se crearon, que es el de los tarjetones. */
    public function enOrden(): array
    {
        return $this->findBy([], ['id' => 'ASC']);
    }

    /** El primer cargo. Si la base no tiene ninguno, uno nuevo sin guardar. */
    public function principal(): Votacion
    {
        return $this->findOneBy([], ['id' => 'ASC']) ?? new Votacion(Votacion::NOMBRE_INICIAL);
    }
}
