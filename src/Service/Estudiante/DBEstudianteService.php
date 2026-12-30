<?php

namespace App\Service\Estudiante;

use App\Entity\Estudiante;
use App\Entity\Grado;
use App\Entity\Grupo;
use App\Entity\Sede;
use Doctrine\ORM\EntityManagerInterface;

class DBEstudianteService
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /**
     * Compara los datos del archivo con la base, sin guardar nada.
     *
     * @param list<array<string, string>> $datos
     *
     * @return array{nuevos: list<array>, cambios: list<array>, grupos_nuevos: list<string>, sin_cambios: int, ausentes: int}
     */
    public function comparar(array $datos): array
    {
        $existentes = $this->estudiantesPorDocumento();
        $nuevos = $cambios = $gruposNuevos = [];
        $sinCambios = 0;

        $gruposActuales = [];
        foreach ($this->em->getRepository(Grupo::class)->findAll() as $grupo) {
            $grado = $grupo->getGrado();
            $gruposActuales[$this->ruta($grado->getSede()->getNombre(), $grado->getNombre(), $grupo->getNombre())] = true;
        }

        foreach ($datos as $dato) {
            $ruta = $this->ruta($dato['sede'], $dato['grado'], $dato['grupo']);
            if (!isset($gruposActuales[$ruta])) {
                $gruposNuevos[$ruta] = $ruta;
            }
            $estudiante = $existentes[$dato['documento']] ?? null;
            unset($existentes[$dato['documento']]);
            if (!$estudiante) {
                $nuevos[] = $dato;
                continue;
            }
            $actual = $this->describir($estudiante);
            if ($actual === $dato) {
                ++$sinCambios;
            } else {
                $cambios[] = ['antes' => $actual, 'despues' => $dato];
            }
        }

        return [
            'nuevos' => $nuevos,
            'cambios' => $cambios,
            'grupos_nuevos' => array_values($gruposNuevos),
            'sin_cambios' => $sinCambios,
            'ausentes' => count($existentes),
        ];
    }

    /**
     * Crea los estudiantes nuevos y actualiza los que cambiaron, todo o nada.
     *
     * @param list<array<string, string>> $datos
     *
     * @return array{nuevos: int, actualizados: int}
     */
    public function guardar(array $datos): array
    {
        return $this->em->wrapInTransaction(function () use ($datos): array {
            $existentes = $this->estudiantesPorDocumento();
            $sedes = $grados = $grupos = [];
            foreach ($this->em->getRepository(Sede::class)->findAll() as $sede) {
                $sedes[$sede->getNombre()] ??= $sede;
            }
            foreach ($this->em->getRepository(Grado::class)->findAll() as $grado) {
                $grados[$grado->getSede()->getNombre()][$grado->getNombre()] ??= $grado;
            }
            foreach ($this->em->getRepository(Grupo::class)->findAll() as $grupo) {
                $grado = $grupo->getGrado();
                $grupos[$grado->getSede()->getNombre()][$grado->getNombre()][$grupo->getNombre()] ??= $grupo;
            }

            $nuevos = $actualizados = 0;
            foreach ($datos as $dato) {
                $estudiante = $existentes[$dato['documento']] ?? null;
                if ($estudiante && $this->describir($estudiante) === $dato) {
                    continue;
                }

                ['sede' => $s, 'grado' => $g, 'grupo' => $gr] = $dato;
                if (!isset($sedes[$s])) {
                    $this->em->persist($sedes[$s] = (new Sede())->setNombre($s));
                }
                if (!isset($grados[$s][$g])) {
                    $this->em->persist($grados[$s][$g] = (new Grado())->setNombre($g)->setSede($sedes[$s]));
                }
                if (!isset($grupos[$s][$g][$gr])) {
                    $this->em->persist($grupos[$s][$g][$gr] = (new Grupo())->setNombre($gr)->setGrado($grados[$s][$g]));
                }

                if ($estudiante) {
                    ++$actualizados;
                } else {
                    $estudiante = new Estudiante();
                    $this->em->persist($estudiante);
                    ++$nuevos;
                }
                $estudiante->setDocumento($dato['documento'])->setNombre($dato['nombre'])->setGrupo($grupos[$s][$g][$gr]);
            }

            return ['nuevos' => $nuevos, 'actualizados' => $actualizados];
        });
    }

    private function ruta(string $sede, string $grado, string $grupo): string
    {
        return $sede.' / '.$grado.' / '.$grupo;
    }

    /** @return array<string|int, Estudiante> */
    private function estudiantesPorDocumento(): array
    {
        $estudiantes = $this->em->createQuery(
            'SELECT e, g, gr, s FROM '.Estudiante::class.' e JOIN e.grupo g JOIN g.grado gr JOIN gr.sede s'
        )->getResult();

        $porDocumento = [];
        foreach ($estudiantes as $estudiante) {
            // Las cargas antiguas guardaban el documento como venía, por ejemplo «1.000.000.001».
            $clave = PrepararDatosEstudianteService::normalizarDocumento($estudiante->getDocumento());
            if (!isset($porDocumento[$clave]) || $estudiante->getDocumento() === (string) $clave) {
                $porDocumento[$clave] = $estudiante;
            }
        }

        return $porDocumento;
    }

    /** @return array<string, string> Con las mismas claves y orden que los datos del archivo. */
    private function describir(Estudiante $estudiante): array
    {
        $grupo = $estudiante->getGrupo();
        $grado = $grupo->getGrado();

        return [
            'sede' => $grado->getSede()->getNombre(),
            'grado' => $grado->getNombre(),
            'grupo' => $grupo->getNombre(),
            'nombre' => $estudiante->getNombre(),
            'documento' => $estudiante->getDocumento(),
        ];
    }
}
