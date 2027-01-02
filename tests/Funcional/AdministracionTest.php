<?php

namespace App\Tests\Funcional;

use App\Entity\Candidato;
use App\Entity\Estudiante;
use App\Entity\Grupo;
use App\Entity\Sede;
use App\Entity\Voto;
use PHPUnit\Framework\Attributes\DataProvider;

final class AdministracionTest extends CasoFuncional
{
    /** @return iterable<array{string}> */
    public static function paginasPrivadas(): iterable
    {
        yield ['/qr'];
        yield ['/qr/Norte'];
        yield ['/participacion'];
        yield ['/resultados'];
        yield ['/registrar_estudiantes'];
        yield ['/registrar_estudiantes/nuevo'];
        yield ['/candidatos'];
        yield ['/candidatos/nuevo'];
        yield ['/eleccion'];
        yield ['/eleccion/escudo'];
        yield ['/eleccion/nueva'];
        yield ['/eleccion/anteriores'];
        yield ['/usuarios'];
        yield ['/usuarios/nuevo'];
        yield ['/panel'];
    }

    #[DataProvider('paginasPrivadas')]
    public function testLasPaginasPrivadasPidenIniciarSesion(string $ruta): void
    {
        $this->cliente->request('GET', $ruta);

        self::assertResponseRedirects('/login');
    }

    #[DataProvider('paginasPrivadas')]
    public function testElAdministradorVeLasPaginasPrivadas(string $ruta): void
    {
        $this->fijarHorario('+1 hour', '+2 hours');
        $this->crearCandidato();
        $this->crearEstudiante('1001');
        $this->ingresarComoAdministrador();

        $this->cliente->request('GET', $ruta);

        self::assertResponseIsSuccessful();
    }

    public function testLaCargaSoloSeGuardaAlConfirmarla(): void
    {
        $this->crearEstudiante('1001');
        $this->ingresarComoAdministrador();

        $this->subirEstudiantes("Norte;10;10A;Ana;1001\nNorte;11;11A;Luis;1002\nNorte;11;11B;Otra;1002\nNorte;11;;Eva;1003\n");

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Guardar 2 estudiantes');
        self::assertSelectorTextContains('main', 'El documento 1002 ya está en la fila 2');
        self::assertSame(1, $this->contar(Estudiante::class));

        $this->cliente->submitForm('Guardar 2 estudiantes');

        self::assertResponseRedirects('/registrar_estudiantes');
        self::assertSame(2, $this->contar(Estudiante::class));
        $ana = $this->em()->getRepository(Estudiante::class)->findOneBy(['documento' => '1001']);
        $this->em()->refresh($ana);
        self::assertSame('10A', $ana->getGrupo()->getNombre());

        // Una segunda confirmación no tiene nada pendiente.
        $this->cliente->request('POST', '/registrar_estudiantes/confirmar');
        self::assertResponseRedirects('/registrar_estudiantes');
        self::assertSame(2, $this->contar(Estudiante::class));
    }

    public function testUnaRevisionReemplazadaNoSePuedeConfirmar(): void
    {
        $this->ingresarComoAdministrador();
        $this->subirEstudiantes("Norte;11;11A;Ana;1001\n");
        $revisionAnterior = $this->cliente->getCrawler()->selectButton('Guardar 1 estudiante')->form();
        $this->subirEstudiantes("Norte;11;11A;Luis;1002\n");

        $this->cliente->submit($revisionAnterior);

        self::assertSame(0, $this->contar(Estudiante::class));
    }

    public function testDespuesDelCierreConVotosNoSeCarganEstudiantes(): void
    {
        $candidato = $this->crearCandidato();
        $this->ingresarComoAdministrador();
        $this->subirEstudiantes("Norte;11;11A;Ana;1001\n");
        $confirmacion = $this->cliente->getCrawler()->selectButton('Guardar 1 estudiante')->form();

        $em = $this->em();
        $em->persist((new Voto())->setCandidato($em->getReference(Candidato::class, $candidato->getId())));
        $em->flush();
        $this->fijarHorario('-2 hours', '-1 hour');

        $this->cliente->submit($confirmacion);
        self::assertResponseRedirects('/registrar_estudiantes');
        $this->cliente->followRedirect();
        self::assertSelectorTextContains('.alert-warning', 'ya cerró');
        self::assertSelectorNotExists('input[type=file]');
        self::assertSame(0, $this->contar(Estudiante::class));
    }

    public function testSinVotosSePreparaOtraEleccionAunqueLaFechaHayaPasado(): void
    {
        $this->fijarHorario('-2 hours', '-1 hour');
        $this->ingresarComoAdministrador();
        $this->subirEstudiantes("Norte;11;11A;Ana;1001\n");
        $this->cliente->submitForm('Guardar 1 estudiante');

        self::assertSame(1, $this->contar(Estudiante::class));
    }

    public function testReconoceDocumentosGuardadosConPuntos(): void
    {
        $this->crearEstudiante('1.001');
        $this->ingresarComoAdministrador();
        $this->subirEstudiantes("Norte;11;11A;Ana;1.001\n");

        $this->cliente->submitForm('Guardar 1 estudiante');

        self::assertSame(1, $this->contar(Estudiante::class));
        self::assertNotNull($this->em()->getRepository(Estudiante::class)->findOneBy(['documento' => '1001']));
    }

    public function testUnArchivoIlegibleSeExplica(): void
    {
        $this->ingresarComoAdministrador();

        $this->subirEstudiantes('basura', 'xlsx');

        self::assertResponseIsUnprocessable();
        self::assertSelectorTextContains('form[name=subir_archivo]', 'No se pudo abrir el archivo de Excel');
    }

    public function testInscribeUnEstudianteEnUnGrupoRegistrado(): void
    {
        $this->crearEstudiante('1001');
        $this->ingresarComoAdministrador();

        $this->inscribir(['nombre' => '  Luis   Díaz ', 'documento' => '1.002', 'grupo' => 'Norte / 11 / 11A']);

        self::assertResponseRedirects('/registrar_estudiantes/nuevo');
        $luis = $this->em()->getRepository(Estudiante::class)->findOneBy(['documento' => '1002']);
        self::assertSame('Luis Díaz', $luis->getNombre());
        self::assertSame('11A', $luis->getGrupo()->getNombre());
        self::assertSame(1, $this->contar(Grupo::class));

        // Con su código ya puede votar.
        $this->crearCandidato();
        $this->identificarse('1002');
        self::assertResponseRedirects('/tarjeton');
    }

    public function testInscribeEnUnGrupoNuevoSinDuplicarLosQueExisten(): void
    {
        $this->ingresarComoAdministrador();
        $this->inscribir(['nombre' => 'Ana', 'documento' => '1001', 'sede_nueva' => 'Norte', 'grado_nuevo' => '11', 'grupo_nuevo' => '11A']);
        $this->inscribir(['nombre' => 'Luis', 'documento' => '1002', 'sede_nueva' => 'NORTE', 'grado_nuevo' => '11', 'grupo_nuevo' => '11a']);
        $this->inscribir(['nombre' => 'Eva', 'documento' => '1003', 'sede_nueva' => 'norte', 'grado_nuevo' => '11', 'grupo_nuevo' => '11B']);

        self::assertSame(3, $this->contar(Estudiante::class));
        self::assertSame(1, $this->contar(Sede::class));
        self::assertSame(2, $this->contar(Grupo::class));
    }

    public function testNoInscribeDosVecesElMismoDocumento(): void
    {
        $this->crearEstudiante('1.001');
        $this->ingresarComoAdministrador();

        $this->inscribir(['nombre' => 'Otra persona', 'documento' => '1001', 'grupo' => 'Norte / 11 / 11A']);

        self::assertResponseIsUnprocessable();
        self::assertSelectorTextContains('form', 'Ese documento ya está inscrito: Ana, Norte / 11 / 11A');
        self::assertSame(1, $this->contar(Estudiante::class));
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function inscripcionesIncompletas(): iterable
    {
        $bien = ['nombre' => 'Luis', 'documento' => '1002', 'grupo' => 'Norte / 11 / 11A'];
        yield 'sin nombre' => [['nombre' => ' '] + $bien, 'Escribe el nombre.'];
        yield 'sin documento' => [['documento' => '.'] + $bien, 'Escribe el documento.'];
        yield 'documento con símbolos' => [['documento' => '10*2'] + $bien, 'solo puede tener números y letras'];
        yield 'sin grupo' => [['grupo' => ''] + $bien, 'Elige el grupo o escribe uno nuevo.'];
        yield 'grupo nuevo a medias' => [['grupo' => '', 'sede_nueva' => 'Sur', 'grado_nuevo' => '6'] + $bien, 'Escribe el grupo.'];
        yield 'dos grupos' => [['sede_nueva' => 'Sur'] + $bien, 'no los dos'];
    }

    /** @param array<string, string> $datos */
    #[DataProvider('inscripcionesIncompletas')]
    public function testExplicaLoQueFaltaParaInscribir(array $datos, string $mensaje): void
    {
        $this->crearEstudiante('1001');
        $this->ingresarComoAdministrador();

        $this->inscribir($datos);

        self::assertResponseIsUnprocessable();
        self::assertSelectorTextContains('form', $mensaje);
        self::assertSame(1, $this->contar(Estudiante::class));
    }

    public function testDespuesDelCierreConVotosNoSeInscribe(): void
    {
        $candidato = $this->crearCandidato();
        $this->crearEstudiante('1001');
        $this->ingresarComoAdministrador();
        $formulario = $this->cliente->request('GET', '/registrar_estudiantes/nuevo')->selectButton('Inscribir')->form();

        $em = $this->em();
        $em->persist((new Voto())->setCandidato($em->getReference(Candidato::class, $candidato->getId())));
        $em->flush();
        $this->fijarHorario('-2 hours', '-1 hour');

        $this->cliente->submit($formulario, [
            'inscribir_estudiante[nombre]' => 'Luis',
            'inscribir_estudiante[documento]' => '1002',
            'inscribir_estudiante[grupo]' => 'Norte / 11 / 11A',
        ]);

        self::assertSelectorTextContains('.alert-warning', 'ya cerró');
        self::assertSame(1, $this->contar(Estudiante::class));
    }

    /** @param array<string, string> $datos */
    private function inscribir(array $datos): void
    {
        $formulario = $this->cliente->request('GET', '/registrar_estudiantes/nuevo')->selectButton('Inscribir')->form();
        foreach ($datos as $campo => $valor) {
            $formulario["inscribir_estudiante[$campo]"] = $valor;
        }
        $this->cliente->submit($formulario);
    }

    private function subirEstudiantes(string $contenido, string $extension = 'csv'): void
    {
        $archivo = tempnam(sys_get_temp_dir(), 'estudiantes').'.'.$extension;
        file_put_contents($archivo, $contenido);

        try {
            $formulario = $this->cliente->request('GET', '/registrar_estudiantes')->filter('form[name=subir_archivo]')->form();
            $formulario['subir_archivo[file]']->upload($archivo);
            $this->cliente->submit($formulario);
        } finally {
            unlink($archivo);
        }
    }
}
