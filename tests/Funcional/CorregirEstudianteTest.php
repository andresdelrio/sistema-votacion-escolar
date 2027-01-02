<?php

namespace App\Tests\Funcional;

use App\Entity\Estudiante;
use App\Entity\Grupo;
use App\Entity\Sufragante;
use App\Entity\Voto;
use PHPUnit\Framework\Attributes\DataProvider;

final class CorregirEstudianteTest extends CasoFuncional
{
    public function testSeBuscaYSeCorrigeElNombreYElGrupo(): void
    {
        $id = $this->crearEstudiante('1001', 'Ana Peres')->getId();
        $this->ingresarComoAdministrador();
        $codigo = $this->codigoDe('1001');

        $inicio = $this->cliente->request('GET', '/registrar_estudiantes');
        $resultado = $this->cliente->submit($inicio->selectButton('Buscar')->form(['buscar' => 'peres']));
        $this->cliente->click($resultado->selectLink('Corregir o retirar a Ana Peres')->link());
        $this->guardarCambios(['nombre' => ' Ana  Pérez ', 'sede_nueva' => 'norte', 'grado_nuevo' => '10', 'grupo_nuevo' => '10B']);

        self::assertResponseRedirects("/registrar_estudiantes/$id");
        $this->cliente->followRedirect();
        self::assertSelectorNotExists('.alert-danger');
        $ana = $this->estudiante($id);
        self::assertSame(['Ana Pérez', '1001', '10B', 'Norte'], [$ana->getNombre(), $ana->getDocumento(), $ana->getGrupo()->getNombre(), $ana->getGrupo()->getGrado()->getSede()->getNombre()]);
        self::assertSame($codigo, $this->codigoDe($ana->getDocumento()));
    }

    public function testCambiarElDocumentoDejaSinEfectoLaTarjetaAnterior(): void
    {
        $id = $this->crearEstudiante('1001')->getId();
        $this->crearCandidato();
        $this->ingresarComoAdministrador();

        $this->cliente->request('GET', "/registrar_estudiantes/$id");
        $this->guardarCambios(['documento' => '1.002']);
        $this->cliente->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'la tarjeta anterior ya no sirve');

        $this->identificarse('1001');
        self::assertSelectorTextContains('body', 'no son correctos');
        $this->identificarse('1002');
        self::assertResponseRedirects('/tarjeton');
    }

    /** @return iterable<string, array{string}> */
    public static function documentosDeOtro(): iterable
    {
        yield 'igual' => ['1002'];
        yield 'guardado con puntos' => ['1.002'];
    }

    #[DataProvider('documentosDeOtro')]
    public function testNoAceptaElDocumentoDeOtroEstudiante(string $guardado): void
    {
        $this->crearEstudiante($guardado, 'Luis');
        $id = $this->crearEstudiante('1001')->getId();
        $this->ingresarComoAdministrador();

        $this->cliente->request('GET', "/registrar_estudiantes/$id");
        $this->guardarCambios(['documento' => '1002']);

        self::assertResponseIsUnprocessable();
        self::assertSelectorTextContains('form', 'Ese documento ya está inscrito: Luis');
        self::assertSame('1001', $this->estudiante($id)->getDocumento());
    }

    public function testCorregirUnDocumentoGuardadoConPuntosNoCreaOtroEstudiante(): void
    {
        $id = $this->crearEstudiante('1.001')->getId();
        $this->ingresarComoAdministrador();

        $this->cliente->request('GET', "/registrar_estudiantes/$id");
        $this->guardarCambios(['nombre' => 'Ana Díaz']);

        self::assertSame(1, $this->contar(Estudiante::class));
        self::assertSame('1001', $this->estudiante($id)->getDocumento());
    }

    public function testAQuienYaVotoSoloSeLeCorrigenNombreYGrupo(): void
    {
        $id = $this->crearEstudiante('1001')->getId();
        $candidato = $this->crearCandidato();
        $this->ingresarComoAdministrador();
        $pagina = $this->cliente->request('GET', "/registrar_estudiantes/$id");
        $retirar = $pagina->selectButton('Retirar a Ana')->form();
        $this->identificarse('1001');
        $this->votarPor($candidato);

        // La página se abrió antes de que votara.
        $this->cliente->submit($retirar);
        $this->cliente->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'ya votó');
        self::assertSelectorNotExists('details form');

        $this->guardarCambios(['nombre' => 'Ana Díaz', 'documento' => '1002']);

        $ana = $this->estudiante($id);
        self::assertSame(['Ana Díaz', '1001'], [$ana->getNombre(), $ana->getDocumento()]);
        self::assertSame([1, 1], [$this->contar(Voto::class), $this->contar(Sufragante::class)]);
    }

    public function testUnRetiradoNoVotaAunqueTengaElTarjetonAbiertoYPuedeVolver(): void
    {
        $id = $this->crearEstudiante('1001')->getId();
        $candidato = $this->crearCandidato();
        $this->ingresarComoAdministrador();
        $this->identificarse('1001');
        $tarjeton = $this->cliente->request('GET', '/tarjeton')->filter('form')->form(['vote' => (string) $candidato->getId()]);

        $pagina = $this->cliente->request('GET', "/registrar_estudiantes/$id");
        $this->cliente->submit($pagina->selectButton('Retirar a Ana')->form());
        self::assertResponseRedirects('/registrar_estudiantes');
        self::assertSame(0, $this->contar(Estudiante::class));
        self::assertSame(1, $this->contar(Grupo::class));

        $this->cliente->submit($tarjeton);
        self::assertSelectorTextContains('body', 'No se ha registrado el voto');
        self::assertSame(0, $this->contar(Voto::class));

        $codigo = $this->codigoDe('1001');
        $formulario = $this->cliente->request('GET', '/registrar_estudiantes/nuevo')->selectButton('Inscribir')->form([
            'inscribir_estudiante[nombre]' => 'Ana',
            'inscribir_estudiante[documento]' => '1001',
            'inscribir_estudiante[grupo]' => 'Norte / 11 / 11A',
        ]);
        $this->cliente->submit($formulario);
        $pagina = $this->cliente->followRedirect();
        $this->cliente->click($pagina->selectLink('Imprimir su tarjeta QR')->link());
        self::assertSelectorTextSame('.codigo-votacion', $codigo);
    }

    public function testRetirarExigeElTokenDeLaPagina(): void
    {
        $id = $this->crearEstudiante('1001')->getId();
        $this->ingresarComoAdministrador();

        $this->cliente->request('POST', "/registrar_estudiantes/$id/retirar", ['_token' => 'otro']);

        self::assertSame(1, $this->contar(Estudiante::class));
    }

    public function testDespuesDelCierreConVotosNoSeCorrigeNiSeRetira(): void
    {
        $this->crearEstudiante('1001');
        $candidato = $this->crearCandidato();
        $this->identificarse('1001');
        $this->votarPor($candidato);
        $id = $this->crearEstudiante('1002', 'Luis')->getId();
        $this->ingresarComoAdministrador();
        $pagina = $this->cliente->request('GET', "/registrar_estudiantes/$id");
        $this->fijarHorario('-2 hours', '-1 hour');

        $this->cliente->submit($pagina->selectButton('Retirar a Luis')->form());
        $this->cliente->submit($pagina->selectButton('Guardar cambios')->form(['inscribir_estudiante[nombre]' => 'Otro']));

        self::assertSelectorTextContains('.alert-warning', 'ya cerró');
        self::assertSame('Luis', $this->estudiante($id)->getNombre());
    }

    public function testImprimeSoloLaTarjetaDeUnEstudiante(): void
    {
        $this->crearEstudiante('1001');
        $id = $this->crearEstudiante('1002', 'Luis')->getId();
        $this->ingresarComoAdministrador();

        $pagina = $this->cliente->request('GET', "/qr/estudiante/$id");

        self::assertSame(['1002-'.$this->codigoDe('1002')], $pagina->filter('[data-qr]')->extract(['data-qr']));
        $this->cliente->request('GET', '/qr/estudiante/999999');
        self::assertResponseStatusCodeSame(404);
    }

    #[DataProvider('rutas')]
    public function testSoloEntraElAdministrador(string $ruta): void
    {
        $id = $this->crearEstudiante('1001')->getId();

        $this->cliente->request('GET', sprintf($ruta, $id));

        self::assertResponseRedirects('/login');
    }

    /** @return iterable<array{string}> */
    public static function rutas(): iterable
    {
        yield ['/registrar_estudiantes/buscar'];
        yield ['/registrar_estudiantes/%d'];
        yield ['/qr/estudiante/%d'];
    }

    /** @param array<string, string> $datos */
    private function guardarCambios(array $datos): void
    {
        $formulario = $this->cliente->getCrawler()->selectButton('Guardar cambios')->form();
        // El navegador no envía los campos deshabilitados, pero alguien podría forzarlos.
        $valores = $formulario->getPhpValues();
        $valores['inscribir_estudiante'] = $datos + $valores['inscribir_estudiante'];
        $this->cliente->request('POST', $formulario->getUri(), $valores);
    }

    private function estudiante(int $id): Estudiante
    {
        $this->em()->clear();

        return $this->em()->find(Estudiante::class, $id);
    }
}
