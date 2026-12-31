<?php

namespace App\Tests\Service\Estudiante;

use App\Service\ArchivoIlegibleException;
use App\Service\Estudiante\PrepararDatosEstudianteService;
use App\Service\LeerArchivoService;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class CargaEstudiantesTest extends TestCase
{
    private array $temporales = [];

    protected function tearDown(): void
    {
        array_map('unlink', $this->temporales);
    }

    public function testExcelConEncabezadosEnOtroOrden(): void
    {
        $datos = $this->preparar($this->excel([
            ['Número de Documento', 'Nombres y Apellidos', 'Sede', 'Grado', 'Curso'],
            [1000000001, ' José  Ñáñez ', 'Principal', 6, '6-A'],
            ['1.000.000.002', 'Ana', 'Principal', 6, '6-A'],
        ]));

        self::assertSame([], $datos['errores']);
        self::assertSame([
            ['sede' => 'Principal', 'grado' => '6', 'grupo' => '6-A', 'nombre' => 'José Ñáñez', 'documento' => '1000000001'],
            ['sede' => 'Principal', 'grado' => '6', 'grupo' => '6-A', 'nombre' => 'Ana', 'documento' => '1000000002'],
        ], $datos['estudiantes']);
    }

    public function testEncabezadosDesconocidosNoSeCarganComoEstudiante(): void
    {
        $this->expectException(ArchivoIlegibleException::class);
        $this->expectExceptionMessage('No se reconocen los encabezados');
        $this->preparar($this->excel([
            ['Colegio', 'Nivel', 'Aula', 'Persona', 'Carné'],
            ['Principal', 6, '6-A', 'Ana', 1000000001],
        ]));
    }

    public function testLasFilasConErroresNoImpidenLasDemas(): void
    {
        $fecha = Cell::fromValue(new \DateTimeImmutable('2026-01-06'), (new Style())->setFormat('d-mmm'));
        $datos = $this->preparar($this->excel([
            ['sede', 'grado', 'grupo', 'nombre', 'documento'],
            ['Principal', '6', '6-A', 'Ana', '1'],
            ['Principal', '6', '', 'Eva', '2'],
            ['Principal', '6', '6-A', 'Repetida', '1'],
            new Row([Cell::fromValue('Principal'), Cell::fromValue('6'), $fecha, Cell::fromValue('Luis'), Cell::fromValue('3')]),
        ]));

        self::assertCount(1, $datos['estudiantes']);
        self::assertSame([3, 4, 5], array_column($datos['errores'], 'fila'));
        self::assertStringContainsString('falta «grupo»', strtolower($datos['errores'][0]['mensaje']));
        self::assertStringContainsString('ya está en la fila 2', $datos['errores'][1]['mensaje']);
        self::assertStringContainsString('fecha', $datos['errores'][2]['mensaje']);
    }

    public function testCsvDeExcelEnWindowsSinEncabezados(): void
    {
        $datos = $this->preparar($this->archivo('csv', iconv('UTF-8', 'Windows-1252', "Principal;7;7-A;José Ñáñez;123\r\n\r\n")));

        self::assertSame('José Ñáñez', $datos['estudiantes'][0]['nombre']);
        self::assertCount(1, $datos['estudiantes']);
    }

    public function testCsvConComasYBom(): void
    {
        $datos = $this->preparar($this->archivo('csv', "\xEF\xBB\xBFsede,grado,grupo,nombre,documento\nSur,8,8-1,\"Pérez, Ana\",9\n"));

        self::assertSame('Pérez, Ana', $datos['estudiantes'][0]['nombre']);
    }

    #[DataProvider('archivosIlegibles')]
    public function testArchivosIlegibles(string $extension, string $contenido, string $mensaje): void
    {
        $this->expectException(ArchivoIlegibleException::class);
        $this->expectExceptionMessage($mensaje);
        $this->preparar($this->archivo($extension, $contenido));
    }

    public static function archivosIlegibles(): iterable
    {
        yield 'excel dañado' => ['xlsx', 'basura', 'No se pudo abrir'];
        yield 'excel antiguo' => ['xls', 'x', '.xls'];
        yield 'otro formato' => ['pdf', 'x', 'Sube un archivo'];
        yield 'vacío' => ['csv', '', 'vacío'];
        yield 'falta una columna' => ['csv', "sede;grado;grupo;nombre\nA;1;1;B", 'documento'];
    }

    private function preparar(UploadedFile $archivo): array
    {
        return (new PrepararDatosEstudianteService())->prepararEstudiantes((new LeerArchivoService())->leer($archivo));
    }

    private function archivo(string $extension, string $contenido = ''): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'carga');
        file_put_contents($ruta, $contenido);
        $this->temporales[] = $ruta;

        return new UploadedFile($ruta, 'estudiantes.'.$extension, test: true);
    }

    private function excel(array $filas): UploadedFile
    {
        $archivo = $this->archivo('xlsx');
        $escritor = new Writer();
        $escritor->openToFile($archivo->getPathname());
        foreach ($filas as $fila) {
            $escritor->addRow($fila instanceof Row ? $fila : Row::fromValues($fila));
        }
        $escritor->close();

        return $archivo;
    }
}
