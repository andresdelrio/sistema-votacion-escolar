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

    /** @return array<string, array{sede: string, grado: string, grupo: string}> Grupos registrados, por su ruta. */
    public function grupos(): array
    {
        $registrados = $this->em->createQuery(
            'SELECT g, gr, s FROM '.Grupo::class.' g JOIN g.grado gr JOIN gr.sede s ORDER BY s.nombre, gr.id, g.nombre'
        )->getResult();

        $grupos = [];
        foreach ($registrados as $grupo) {
            $grado = $grupo->getGrado();
            $dato = ['sede' => $grado->getSede()->getNombre(), 'grado' => $grado->getNombre(), 'grupo' => $grupo->getNombre()];
            $grupos[$this->ruta(...array_values($dato))] ??= $dato;
        }

        return $grupos;
    }

    /**
     * Usa los nombres ya registrados aunque se escriban con otras mayúsculas, para no duplicar el grupo.
     *
     * @return array{sede: string, grado: string, grupo: string}
     */
    public function ubicar(string $sede, string $grado, string $grupo): array
    {
        $escrito = ['sede' => $sede, 'grado' => $grado, 'grupo' => $grupo];
        $candidatos = $this->grupos();
        foreach ($escrito as $nivel => $nombre) {
            $iguales = array_filter($candidatos, static fn (array $g) => $g[$nivel] === $nombre)
                ?: array_filter($candidatos, static fn (array $g) => mb_strtolower($g[$nivel]) === mb_strtolower($nombre));
            if (!$iguales) {
                break;
            }
            $escrito[$nivel] = reset($iguales)[$nivel];
            $candidatos = array_filter($iguales, static fn (array $g) => $g[$nivel] === $escrito[$nivel]);
        }

        return $escrito;
    }

    /** @return array<string, string>|null Datos de quien ya tiene ese documento normalizado. */
    public function buscar(string $documento): ?array
    {
        $estudiante = $this->estudiantesPorDocumento()[$documento] ?? null;

        return $estudiante ? $this->describir($estudiante) : null;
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
