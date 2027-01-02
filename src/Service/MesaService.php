<?php

namespace App\Service;

use App\Entity\Estudiante;
use App\Entity\Habilitacion;
use App\Entity\Sufragante;
use App\Entity\Usuario;
use App\Service\Estudiante\PrepararDatosEstudianteService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Control de la mesa de jurados: quién puede votar y quién ya votó. Nunca consulta los votos.
 */
class MesaService
{
    public const MAXIMO_RESULTADOS = 20;
    public const MINIMO_LETRAS = 3;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EleccionActual $eleccion,
    ) {
    }

    /** Si la mesa no es obligatoria, basta con el documento y el código. */
    public function puedeVotar(Estudiante $estudiante): bool
    {
        return !$this->eleccion->entidad()->isExigeMesa() || $this->estaHabilitado($estudiante);
    }

    public function exigir(bool $exige): void
    {
        $eleccion = $this->eleccion->entidad()->setExigeMesa($exige);
        $this->em->persist($eleccion);
        $this->em->flush();
    }

    /**
     * Busca por documento exacto o por palabras del nombre.
     *
     * @return list<array<string, mixed>>
     */
    public function buscar(string $texto): array
    {
        $texto = trim($texto);
        // Un lector de códigos conectado al equipo escribe «DOCUMENTO-CODIGO».
        $documentos = [PrepararDatosEstudianteService::normalizarDocumento($texto)];
        if (preg_match('/^([A-Za-z0-9]+)-[A-Za-z0-9]{8}$/', $texto, $partes)) {
            $documentos[] = strtoupper($partes[1]);
        }
        $encontrados = $this->consulta()
            ->andWhere('e.documento IN (:documentos)')
            ->setParameter('documentos', $documentos)
            ->getQuery()->getArrayResult();
        if ($encontrados || mb_strlen($texto) < self::MINIMO_LETRAS) {
            return $encontrados;
        }

        $consulta = $this->consulta()->setMaxResults(self::MAXIMO_RESULTADOS + 1);
        foreach (\array_slice(preg_split('/\s+/u', $texto) ?: [], 0, 6) as $i => $palabra) {
            $consulta
                ->andWhere("LOWER(e.nombre) LIKE :palabra$i ESCAPE '!'")
                ->setParameter("palabra$i", '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($palabra)).'%');
        }

        return $consulta->getQuery()->getArrayResult();
    }

    public function contarPendientes(): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(h.id)')
            ->from(Habilitacion::class, 'h')
            ->leftJoin(Sufragante::class, 'su', 'WITH', 'su.estudiante = h.estudiante')
            ->where('su.id IS NULL')
            ->getQuery()->getSingleScalarResult();
    }

    /** @return list<array<string, mixed>> Estudiantes habilitados que todavía no votan. */
    public function pendientes(Pagina $pagina): array
    {
        return $this->consulta()
            ->andWhere('h.id IS NOT NULL')
            ->andWhere('su.id IS NULL')
            ->setFirstResult($pagina->salto())
            ->setMaxResults($pagina->porPagina)
            ->getQuery()->getArrayResult();
    }

    /** @return array{estudiantes: int, votaron: int} */
    public function totales(): array
    {
        return [
            'estudiantes' => $this->em->getRepository(Estudiante::class)->count([]),
            'votaron' => $this->em->getRepository(Sufragante::class)->count([]),
        ];
    }

    /** @return bool Falso si ya votó. Habilitar dos veces a la misma persona no cambia nada. */
    public function habilitar(Estudiante $estudiante, Usuario $jurado): bool
    {
        if ($this->yaVoto($estudiante)) {
            return false;
        }
        if ($this->estaHabilitado($estudiante)) {
            return true;
        }

        try {
            $this->em->persist(new Habilitacion($estudiante, $jurado));
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            // Otro jurado lo habilitó al mismo tiempo.
        }

        return true;
    }

    /** @return bool Falso si ya votó. */
    public function anular(Estudiante $estudiante): bool
    {
        if ($this->yaVoto($estudiante)) {
            return false;
        }
        $this->em->createQuery('DELETE FROM '.Habilitacion::class.' h WHERE h.estudiante = :estudiante')
            ->setParameter('estudiante', $estudiante)
            ->execute();

        return true;
    }

    /** Las habilitaciones son de una sola jornada. Quien prepara otra elección lanza este evento dentro de su transacción. */
    #[AsEventListener(event: 'eleccion.preparar')]
    public function vaciar(): void
    {
        $this->em->createQuery('DELETE FROM '.Habilitacion::class)->execute();
    }

    private function estaHabilitado(Estudiante $estudiante): bool
    {
        return $this->em->getRepository(Habilitacion::class)->count(['estudiante' => $estudiante]) > 0;
    }

    private function yaVoto(Estudiante $estudiante): bool
    {
        return $this->em->getRepository(Sufragante::class)->count(['estudiante' => $estudiante]) > 0;
    }

    private function consulta(): QueryBuilder
    {
        return $this->em->createQueryBuilder()
            ->select('e.id', 'e.nombre', 'e.documento', 'g.nombre AS grupo', 'gr.nombre AS grado', 's.nombre AS sede')
            ->addSelect('h.id AS habilitacion', 'j.nombre AS jurado', 'su.id AS sufragante')
            ->from(Estudiante::class, 'e')
            ->join('e.grupo', 'g')
            ->join('g.grado', 'gr')
            ->join('gr.sede', 's')
            ->leftJoin(Habilitacion::class, 'h', 'WITH', 'h.estudiante = e')
            ->leftJoin('h.jurado', 'j')
            ->leftJoin(Sufragante::class, 'su', 'WITH', 'su.estudiante = e')
            ->orderBy('e.nombre')
            ->addOrderBy('e.id');
    }
}
