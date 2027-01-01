<?php

namespace App\Service;

use App\Entity\Estudiante;
use App\Entity\Grupo;
use App\Entity\Sufragante;
use Doctrine\ORM\EntityManagerInterface;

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
        $consulta = $this->em->createQuery(
            'SELECT e.nombre AS nombre, g.nombre AS grupo, gr.nombre AS grado, s.nombre AS sede, su.id AS sufragante
            FROM '.Estudiante::class.' e JOIN e.grupo g JOIN g.grado gr JOIN gr.sede s
            LEFT JOIN '.Sufragante::class.' su WITH su.estudiante = e
            '.($grupo ? 'WHERE g = :grupo ' : '').'ORDER BY s.nombre, gr.id, g.nombre, e.nombre'
        );
        if ($grupo) {
            $consulta->setParameter('grupo', $grupo);
        }

        $participacion = ['votaron' => [], 'faltan' => []];
        foreach ($consulta->getArrayResult() as $fila) {
            $participacion[null === $fila['sufragante'] ? 'faltan' : 'votaron'][] = $fila;
        }

        return $participacion;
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
