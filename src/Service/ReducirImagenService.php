<?php

namespace App\Service;

/**
 * Reduce las fotos de los candidatos y el escudo para que las páginas carguen rápido.
 */
class ReducirImagenService
{
    private const LADO_MAXIMO = 400;
    private const CALIDAD = 80;

    /**
     * Guarda la foto en WebP y borra la original. Devuelve el nombre del archivo final.
     * Si el servidor no puede convertirla, conserva la original.
     */
    public function reducir(string $directorio, string $archivo): string
    {
        $origen = $directorio.'/'.$archivo;
        if (!function_exists('imagewebp')) {
            return $archivo;
        }

        $reducida = $this->preparar($origen, self::LADO_MAXIMO);
        if (!$reducida) {
            return $archivo;
        }

        $nombre = pathinfo($archivo, PATHINFO_FILENAME).'.webp';
        $temporal = $origen.'.tmp';
        if (!imagewebp($reducida, $temporal, self::CALIDAD)) {
            @unlink($temporal);

            return $archivo;
        }
        unlink($origen);
        rename($temporal, $directorio.'/'.$nombre);

        return $nombre;
    }

    /** Lee una imagen, la reduce sin deformarla y la endereza. Devuelve null si no se puede leer. */
    public function preparar(string $origen, int $ladoMaximo): ?\GdImage
    {
        $imagen = @imagecreatefromstring((string) file_get_contents($origen));
        if (!$imagen) {
            return null;
        }
        imagepalettetotruecolor($imagen);

        $escala = min(1, $ladoMaximo / max(imagesx($imagen), imagesy($imagen)));
        $ancho = max(1, (int) round(imagesx($imagen) * $escala));
        $alto = max(1, (int) round(imagesy($imagen) * $escala));

        $reducida = imagecreatetruecolor($ancho, $alto);
        imagealphablending($reducida, false);
        imagesavealpha($reducida, true);
        imagecopyresampled($reducida, $imagen, 0, 0, 0, 0, $ancho, $alto, imagesx($imagen), imagesy($imagen));
        unset($imagen);

        // Los celulares guardan el giro y el espejo de la foto en los datos EXIF, que WebP no conserva.
        $orientacion = function_exists('exif_read_data') ? (@exif_read_data($origen)['Orientation'] ?? 1) : 1;
        if (in_array($orientacion, [2, 4, 5, 7])) {
            imageflip($reducida, IMG_FLIP_HORIZONTAL);
        }
        $grados = [3 => 180, 4 => 180, 5 => 90, 6 => 270, 7 => 270, 8 => 90][$orientacion] ?? 0;
        if ($grados) {
            $reducida = imagerotate($reducida, $grados, 0);
        }

        return $reducida;
    }
}
