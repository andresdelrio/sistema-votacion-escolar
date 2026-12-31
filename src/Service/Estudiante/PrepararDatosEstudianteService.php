<?php

namespace App\Service\Estudiante;

use App\Service\ArchivoIlegibleException;

/**
 * Convierte las filas de un archivo en datos de estudiantes y separa las que tienen errores.
 */
class PrepararDatosEstudianteService
{
    /** Orden de las columnas cuando el archivo no trae encabezados. */
    public const COLUMNAS = ['sede', 'grado', 'grupo', 'nombre', 'documento'];

    private const ALIAS = [
        'sede' => 'sede',
        'grado' => 'grado',
        'grupo' => 'grupo',
        'curso' => 'grupo',
        'salon' => 'grupo',
        'nombre' => 'nombre',
        'nombres' => 'nombre',
        'nombre completo' => 'nombre',
        'nombres y apellidos' => 'nombre',
        'apellidos y nombres' => 'nombre',
        'estudiante' => 'nombre',
        'alumno' => 'nombre',
        'documento' => 'documento',
        'documento de identidad' => 'documento',
        'numero de documento' => 'documento',
        'identificacion' => 'documento',
        'n.º documento' => 'documento',
        'tarjeta de identidad' => 'documento',
        'cedula' => 'documento',
        'id' => 'documento',
    ];

    private const LONGITUD_MAXIMA = ['documento' => 50];

    /**
     * @param array<int, list<string|\DateTimeInterface>> $filas
     *
     * @return array{estudiantes: list<array<string, string>>, errores: list<array{fila: int, mensaje: string}>}
     */
    public function prepararEstudiantes(array $filas): array
    {
        $filas = array_filter($filas, static fn (array $fila) => [] !== array_filter($fila, static fn ($v) => '' !== $v));
        if (!$filas) {
            throw new ArchivoIlegibleException('El archivo está vacío.');
        }

        $posiciones = $this->leerEncabezado($filas[array_key_first($filas)]);
        if (null !== $posiciones) {
            unset($filas[array_key_first($filas)]);
        } else {
            $posiciones = array_flip(self::COLUMNAS);
            $documento = $filas[array_key_first($filas)][$posiciones['documento']] ?? '';
            if (is_string($documento) && '' !== $documento && !preg_match('/\d/', $documento)) {
                throw new ArchivoIlegibleException(sprintf('No se reconocen los encabezados. Usa estos nombres: %s.', implode(', ', self::COLUMNAS)));
            }
        }

        $estudiantes = $errores = $vistos = [];
        foreach ($filas as $numero => $fila) {
            $dato = [];
            $problemas = [];
            foreach (self::COLUMNAS as $columna) {
                $valor = $fila[$posiciones[$columna]] ?? '';
                if ($valor instanceof \DateTimeInterface) {
                    $problemas[] = sprintf('Excel convirtió «%s» en una fecha; da formato de texto a esa columna', $columna);
                    continue;
                }
                $valor = trim((string) preg_replace('/\s+/u', ' ', $valor));
                if ('documento' === $columna) {
                    $valor = self::normalizarDocumento($valor);
                }
                if ('' === $valor) {
                    $problemas[] = sprintf('falta «%s»', $columna);
                } elseif ('documento' === $columna && !preg_match('/^[A-Z0-9]+$/', $valor)) {
                    $problemas[] = 'el documento solo puede tener números y letras';
                } elseif (iconv_strlen($valor, 'UTF-8') > (self::LONGITUD_MAXIMA[$columna] ?? 255)) {
                    $problemas[] = sprintf('«%s» es demasiado largo', $columna);
                }
                $dato[$columna] = $valor;
            }

            if (!$problemas && isset($vistos[$dato['documento']])) {
                $problemas[] = sprintf('el documento %s ya está en la fila %d', $dato['documento'], $vistos[$dato['documento']]);
            }

            if ($problemas) {
                $errores[] = ['fila' => $numero, 'mensaje' => ucfirst(implode('; ', $problemas))];
                continue;
            }

            $vistos[$dato['documento']] = $numero;
            $estudiantes[] = $dato;
        }

        return ['estudiantes' => $estudiantes, 'errores' => $errores];
    }

    public static function normalizarDocumento(string $documento): string
    {
        return strtoupper(str_replace(['.', ',', ' ', '-'], '', $documento));
    }

    /** @return array<string, int>|null Posición de cada columna, o null si la fila no es un encabezado. */
    private function leerEncabezado(array $fila): ?array
    {
        $posiciones = [];
        foreach ($fila as $i => $valor) {
            if (!is_string($valor)) {
                continue;
            }
            $clave = strtolower(strtr($valor, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u']));
            $columna = self::ALIAS[trim($clave)] ?? null;
            if (null !== $columna) {
                $posiciones[$columna] ??= $i;
            }
        }

        if (count($posiciones) < 2) {
            return null;
        }

        $faltan = array_diff(self::COLUMNAS, array_keys($posiciones));
        if ($faltan) {
            throw new ArchivoIlegibleException(sprintf('En los encabezados faltan estas columnas: %s.', implode(', ', $faltan)));
        }

        return $posiciones;
    }
}
