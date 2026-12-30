<?php

namespace App\Tests\Funcional;

use App\Entity\Estudiante;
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
        yield ['/subir_candidato'];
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
        $this->crearCandidato();
        $this->crearEstudiante('1001');
        $this->ingresarComoAdministrador();

        $this->cliente->request('GET', $ruta);

        self::assertResponseIsSuccessful();
    }

    public function testImportarOmiteLosDocumentosRepetidos(): void
    {
        $this->ingresarComoAdministrador();
        $csv = tempnam(sys_get_temp_dir(), 'estudiantes').'.csv';
        file_put_contents($csv, "Norte;11;11A;Ana;1001\nNorte;11;11A;Luis;1002\nNorte;11;11B;Ana;1001\n");

        try {
            $pagina = $this->cliente->request('GET', '/registrar_estudiantes');
            $formulario = $pagina->filter('form')->form();
            $formulario['subir_archivo[file]']->upload($csv);
            $this->cliente->submit($formulario);
        } finally {
            unlink($csv);
        }

        self::assertResponseIsSuccessful();
        self::assertSame(2, $this->contar(Estudiante::class));
    }
}
