<?php

namespace App\Service;

use App\Entity\Estudiante;
use App\Entity\Sufragante;
use Doctrine\ORM\EntityManagerInterface;

class VotacionService
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * Separa a los estudiantes que ya votaron de los que faltan, ordenados por sede, grado, grupo y nombre.
     *
     * @return array{votaron: list<array<string, mixed>>, faltan: list<array<string, mixed>>}
     */
    public function participacion(): array
    {
        $filas = $this->em->createQuery(
            'SELECT e.nombre AS nombre, g.nombre AS grupo, gr.nombre AS grado, s.nombre AS sede, su.id AS sufragante
            FROM '.Estudiante::class.' e JOIN e.grupo g JOIN g.grado gr JOIN gr.sede s
            LEFT JOIN '.Sufragante::class.' su WITH su.estudiante = e
            ORDER BY s.nombre, gr.id, g.nombre, e.nombre'
        )->getArrayResult();

        $participacion = ['votaron' => [], 'faltan' => []];
        foreach ($filas as $fila) {
            $participacion[null === $fila['sufragante'] ? 'faltan' : 'votaron'][] = $fila;
        }

        return $participacion;
    }
}
