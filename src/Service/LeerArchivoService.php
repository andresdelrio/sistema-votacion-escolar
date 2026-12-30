<?php

namespace App\Service;

use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Lee la primera hoja de un .xlsx o un .csv y devuelve sus filas.
 * Las claves del arreglo son los números de fila que se ven en el archivo.
 */
class LeerArchivoService
{
    /**
     * @return array<int, list<string|\DateTimeInterface>>
     *
     * @throws ArchivoIlegibleException
     */
    public function leer(UploadedFile $file): array
    {
        return match (strtolower($file->getClientOriginalExtension())) {
            'csv', 'txt' => $this->leerCSV($file->getPathname()),
            'xlsx' => $this->leerXLSX($file->getPathname()),
            'xls' => throw new ArchivoIlegibleException('El formato .xls es antiguo y no se puede leer. En Excel usa «Guardar como» y elige «Libro de Excel (.xlsx)».'),
            default => throw new ArchivoIlegibleException('Sube un archivo de Excel (.xlsx) o CSV.'),
        };
    }

    /** @return array<int, list<string>> */
    private function leerCSV(string $ruta): array
    {
        $contenido = (string) file_get_contents($ruta);
        if (str_starts_with($contenido, "\xEF\xBB\xBF")) {
            $contenido = substr($contenido, 3);
        }
        // Excel en Windows guarda los CSV en Windows-1252 y dañaría tildes y eñes.
        if (!preg_match('//u', $contenido)) {
            $contenido = (string) iconv('Windows-1252', 'UTF-8//IGNORE', $contenido);
        }

        $primeraLinea = (string) strtok($contenido, "\r\n");
        $separador = ';';
        foreach ([',', "\t"] as $candidato) {
            if (substr_count($primeraLinea, $candidato) > substr_count($primeraLinea, $separador)) {
                $separador = $candidato;
            }
        }

        $gestor = fopen('php://temp', 'r+');
        fwrite($gestor, str_replace(["\r\n", "\r"], "\n", $contenido));
        rewind($gestor);

        $filas = [];
        $numero = 0;
        while (($datos = fgetcsv($gestor, null, $separador, '"', '')) !== false) {
            ++$numero;
            $filas[$numero] = array_map(static fn ($valor) => trim((string) $valor), $datos);
        }
        fclose($gestor);

        return $filas;
    }

    /** @return array<int, list<string|\DateTimeInterface>> */
    private function leerXLSX(string $ruta): array
    {
        $opciones = new Options();
        $opciones->SHOULD_PRESERVE_EMPTY_ROWS = true; // Para que los números de fila coincidan con Excel.
        $lector = new XlsxReader($opciones);
        $filas = [];

        try {
            $lector->open($ruta);
            foreach ($lector->getSheetIterator() as $hoja) {
                foreach ($hoja->getRowIterator() as $numero => $fila) {
                    $valores = [];
                    foreach ($fila->getCells() as $celda) {
                        $valores[] = $this->normalizar(
                            $celda instanceof FormulaCell ? $celda->getComputedValue() : $celda->getValue()
                        );
                    }
                    $filas[$numero] = $valores;
                }
                break; // Solo la primera hoja.
            }
        } catch (\Throwable $e) {
            throw new ArchivoIlegibleException('No se pudo abrir el archivo de Excel. Puede estar dañado o protegido con contraseña.', 0, $e);
        } finally {
            $lector->close();
        }

        return $filas;
    }

    private function normalizar(mixed $valor): string|\DateTimeInterface
    {
        return match (true) {
            $valor instanceof \DateTimeInterface => $valor,
            // Un documento largo puede llegar como 1.0E+9.
            is_float($valor) && floor($valor) === $valor => number_format($valor, 0, '', ''),
            is_scalar($valor) => trim((string) $valor),
            default => '',
        };
    }
}
