<?php

namespace App\Service;

use App\Entity\Estudiante;
use App\Entity\Grupo;
use App\Entity\Sufragante;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

class VotacionService
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * Separa a los estudiantes que ya votaron de los que faltan, ordenados por sede, grado, grupo y nombre.
     * Con un grupo, solo los de ese grupo.
     *
     * @return array{votaron: list<array<string, mixed>>, faltan: list<array<string, mixed>>}
     */
    public function participacion(?Grupo $grupo = null): array
    {
        $consulta = $this->estudiantes();
        if ($grupo) {
            $consulta->where('g = :grupo')->setParameter('grupo', $grupo);
        }

        $participacion = ['votaron' => [], 'faltan' => []];
        foreach ($consulta->getQuery()->getArrayResult() as $fila) {
            $participacion[null === $fila['sufragante'] ? 'faltan' : 'votaron'][] = $fila;
        }

        return $participacion;
    }

    /** @return array{votaron: int, faltan: int} */
    public function totales(): array
    {
        $votaron = $this->em->getRepository(Sufragante::class)->count([]);

        return ['votaron' => $votaron, 'faltan' => $this->em->getRepository(Estudiante::class)->count([]) - $votaron];
    }

    /** @return list<array<string, mixed>> Una página de quienes ya votaron o de quienes faltan, en el orden de participacion(). */
    public function paginaDeParticipacion(bool $votaron, Pagina $pagina): array
    {
        return $this->estudiantes()
            ->where($votaron ? 'su.id IS NOT NULL' : 'su.id IS NULL')
            ->setFirstResult($pagina->salto())
            ->setMaxResults($pagina->porPagina)
            ->getQuery()->getArrayResult();
    }

    private function estudiantes(): QueryBuilder
    {
        return $this->em->createQueryBuilder()
            ->select('e.nombre', 'g.nombre AS grupo', 'gr.nombre AS grado', 's.nombre AS sede', 'su.id AS sufragante')
            ->from(Estudiante::class, 'e')
            ->join('e.grupo', 'g')
            ->join('g.grado', 'gr')
            ->join('gr.sede', 's')
            ->leftJoin(Sufragante::class, 'su', 'WITH', 'su.estudiante = e')
            ->orderBy('s.nombre')
            ->addOrderBy('gr.id')
            ->addOrderBy('g.nombre')
            ->addOrderBy('e.nombre')
            // Sin un orden único, un nombre repetido podría salir en dos páginas y otro en ninguna.
            ->addOrderBy('e.id');
    }

    /**
     * Cuenta cuántos estudiantes de cada grupo votaron, con subtotales por grado y sede.
     *
     * Solo usa la lista de sufragantes. No añadir aquí votos por candidato: en un grupo
     * pequeño, o en uno que votó igual, revelarían por quién votó cada estudiante.
     *
     * @return array{total: int, votaron: int, sedes: array<int, array<string, mixed>>}
     */
    public function participacionPorGrupo(): array
    {
        $filas = $this->em->createQuery(
            'SELECT s.id AS sede_id, s.nombre AS sede, gr.id AS grado_id, gr.nombre AS grado, g.id AS grupo_id, g.nombre AS grupo,
                COUNT(e.id) AS total, COUNT(su.id) AS votaron
            FROM '.Estudiante::class.' e JOIN e.grupo g JOIN g.grado gr JOIN gr.sede s
            LEFT JOIN '.Sufragante::class.' su WITH su.estudiante = e
            GROUP BY s.id, s.nombre, gr.id, gr.nombre, g.id, g.nombre
            ORDER BY s.nombre, s.id, gr.id, g.nombre'
        )->getArrayResult();

        $resumen = ['total' => 0, 'votaron' => 0, 'sedes' => []];
        foreach ($filas as $fila) {
            $resumen['sedes'][$fila['sede_id']] ??= ['nombre' => $fila['sede'], 'total' => 0, 'votaron' => 0, 'grados' => []];
            $sede = &$resumen['sedes'][$fila['sede_id']];
            $sede['grados'][$fila['grado_id']] ??= ['nombre' => $fila['grado'], 'total' => 0, 'votaron' => 0, 'grupos' => []];
            $grado = &$sede['grados'][$fila['grado_id']];
            $grado['grupos'][] = ['id' => $fila['grupo_id'], 'nombre' => $fila['grupo'], 'total' => (int) $fila['total'], 'votaron' => (int) $fila['votaron']];

            foreach (['total', 'votaron'] as $dato) {
                $resumen[$dato] += $fila[$dato];
                $sede[$dato] += $fila[$dato];
                $grado[$dato] += $fila[$dato];
            }
            unset($sede, $grado);
        }

        return $resumen;
    }
}
