<?php

namespace App\Tests\Funcional;

use App\Entity\Estudiante;
use App\Entity\Grado;
use App\Entity\Grupo;
use App\Entity\Sede;
use App\Entity\Sufragante;
use App\Entity\Usuario;
use PHPUnit\Framework\Attributes\DataProvider;

final class ParticipacionTest extends CasoFuncional
{
    public function testCuentaPorGrupoGradoYSede(): void
    {
        $this->crearCenso();
        $this->ingresarComoAdministrador();
        $pagina = $this->cliente->request('GET', '/participacion');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#participacion p', 'Han votado 3 de 6 estudiantes (50,0 %)');
        // «A» se repite en dos grados y dos sedes: no se deben mezclar. El grupo sin estudiantes no aparece.
        self::assertSame([
            'Grado 10|1 de 3|2|33,3 %',
            'A|1 de 2|1|50,0 %',
            'B|0 de 1|1|0,0 %',
            'Grado 11|1 de 1|0|100,0 %',
            'A|1 de 1|0|100,0 %',
            'Total de la sede|2 de 4|2|50,0 %',
            'Grado 10|1 de 2|1|50,0 %',
            'A|1 de 2|1|50,0 %',
            'Total de la sede|1 de 2|1|50,0 %',
        ], $pagina->filter('.participacion tbody tr, .participacion tfoot tr')->each(
            static fn ($fila) => implode('|', array_slice($fila->filter('th, td')->each(static fn ($celda) => trim($celda->text())), 0, 4))
        ));
        self::assertSelectorTextNotContains('#participacion', 'Estudiante 1');
    }

    public function testElGrupoMuestraSoloSusEstudiantes(): void
    {
        $this->crearCenso();
        $this->ingresarComoAdministrador();
        $pagina = $this->cliente->request('GET', '/participacion');
        $pagina = $this->cliente->click($pagina->filter('.enlace-grupo')->first()->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Sede Norte, grado 10');
        self::assertSame(['Estudiantes que no han votado: 1', 'Estudiantes que ya votaron: 1'], $pagina->filter('h2')->each(static fn ($t) => $t->text()));
        self::assertSame(['Estudiante 2', 'Estudiante 1'], $pagina->filter('tbody td:last-child')->each(static fn ($c) => $c->text()));
    }

    public function testLaListaCompletaSigueDisponible(): void
    {
        $this->crearCenso();
        $this->ingresarComoAdministrador();
        $pagina = $this->cliente->request('GET', '/participacion/lista?completa=1');

        self::assertSame(['Estudiantes que ya votaron: 3', 'Estudiantes que no han votado: 3'], $pagina->filter('h2')->each(static fn ($t) => $t->text()));
        self::assertCount(6, $pagina->filter('tbody tr'));
    }

    public function testNoMuestraCandidatosNiDespuesDelCierre(): void
    {
        $candidato = $this->crearCandidato('Candidata Uno');
        $grupo = $this->crearEstudiante('1001')->getGrupo()->getId();
        $this->identificarse('1001');
        $this->votarPor($candidato);
        $this->ingresarComoAdministrador();

        foreach (['-1 hour' => '+1 hour', '-2 hours' => '-1 hour'] as $inicio => $fin) {
            $this->fijarHorario($inicio, $fin);
            foreach (['/participacion', '/participacion/lista', '/participacion/lista?completa=1', '/participacion/grupo/'.$grupo] as $ruta) {
                $this->cliente->request('GET', $ruta);
                self::assertResponseIsSuccessful();
                self::assertStringNotContainsString('Candidata Uno', $this->cliente->getResponse()->getContent());
            }
        }
    }

    public function testSoloSeActualizaConLaVotacionAbierta(): void
    {
        $this->crearEstudiante('1001');
        $this->ingresarComoAdministrador();
        $this->cliente->request('GET', '/participacion');
        self::assertSelectorExists('#participacion[data-actualizar="30"]');

        $this->fijarHorario('-2 hours', '-1 hour');
        $this->cliente->request('GET', '/participacion');
        self::assertSelectorNotExists('[data-actualizar]');
    }

    public function testSinEstudiantesNoFalla(): void
    {
        $this->ingresarComoAdministrador();
        $this->cliente->request('GET', '/participacion');
        self::assertSelectorTextContains('main', 'Todavía no hay estudiantes inscritos');

        $this->cliente->request('GET', '/participacion/grupo/999');
        self::assertResponseStatusCodeSame(404);
    }

    #[DataProvider('roles')]
    public function testAccesoPorRol(?string $rol, int $codigo): void
    {
        $grupo = $this->crearEstudiante('1001')->getGrupo()->getId();
        if ($rol) {
            $usuario = (new Usuario())->setEmail('cuenta@example.com')->setNombre('Cuenta')->setPassword('sin-uso')->setRoles([$rol])->setEstado(true);
            $this->em()->persist($usuario);
            $this->em()->flush();
            $this->cliente->loginUser($usuario);
        }

        foreach (['/participacion', '/participacion/lista', '/participacion/grupo/'.$grupo] as $ruta) {
            $this->cliente->request('GET', $ruta);
            self::assertResponseStatusCodeSame($codigo, $ruta);
        }
    }

    public static function roles(): iterable
    {
        yield 'administrador' => ['ROLE_ADMIN', 200];
        yield 'jurado' => ['ROLE_JURADO', 200];
        yield 'observador' => ['ROLE_OBSERVADOR', 200];
        yield 'sin cuenta' => [null, 302];
    }

    /** Norte: 10 A (1 de 2), 10 B (0 de 1), 10 C vacío y 11 A (1 de 1). Sur: 10 A (1 de 2). */
    private function crearCenso(): void
    {
        $em = $this->em();
        $n = 0;
        foreach (['Norte' => ['10' => ['A' => [true, false], 'B' => [false], 'C' => []], '11' => ['A' => [true]]], 'Sur' => ['10' => ['A' => [true, false]]]] as $nombreSede => $grados) {
            $em->persist($sede = (new Sede())->setNombre($nombreSede));
            foreach ($grados as $nombreGrado => $grupos) {
                $em->persist($grado = (new Grado())->setNombre((string) $nombreGrado)->setSede($sede));
                foreach ($grupos as $nombreGrupo => $estudiantes) {
                    $em->persist($grupo = (new Grupo())->setNombre($nombreGrupo)->setGrado($grado));
                    foreach ($estudiantes as $voto) {
                        ++$n;
                        $em->persist($estudiante = (new Estudiante())->setNombre('Estudiante '.$n)->setDocumento((string) (1000 + $n))->setGrupo($grupo));
                        if ($voto) {
                            $em->persist((new Sufragante())->setEstudiante($estudiante));
                        }
                    }
                }
            }
        }
        $em->flush();
    }
}
