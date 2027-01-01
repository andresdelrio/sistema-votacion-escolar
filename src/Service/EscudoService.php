<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Attribute\AsTwigFunction;

/**
 * Escudo de la institución. Vive en public/uploads, que se copia en cada actualización y en los respaldos.
 */
class EscudoService
{
    /** El mismo nombre que se usaba al subirlo a mano, para que ese archivo siga sirviendo. */
    private const ARCHIVO = 'Escudo.png';
    private const LADO_MAXIMO = 600;

    public function __construct(
        private readonly ReducirImagenService $reducirImagen,
        #[Autowire(param: 'directorio_escudo')] private readonly string $directorio,
    ) {
    }

    /** Ruta para asset(), o null si no hay escudo. Cambia con cada escudo para que el navegador no muestre el anterior. */
    #[AsTwigFunction('escudo')]
    public function ruta(): ?string
    {
        $modificado = @filemtime($this->archivo());

        return $modificado ? 'uploads/'.self::ARCHIVO.'?v='.$modificado : null;
    }

    /** La imagen dentro de la propia página: las actas en PDF no abren archivos ni direcciones. */
    #[AsTwigFunction('escudo_incrustado')]
    public function incrustado(): ?string
    {
        $imagen = @file_get_contents($this->archivo());

        return $imagen ? 'data:image/png;base64,'.base64_encode($imagen) : null;
    }

    /**
     * La imagen se vuelve a generar como PNG: conserva la transparencia y descarta cualquier otro contenido del archivo.
     *
     * @throws \RuntimeException si no se pudo guardar; el escudo anterior se conserva
     */
    public function guardar(string $origen): void
    {
        $imagen = $this->reducirImagen->preparar($origen, self::LADO_MAXIMO)
            ?? throw new \RuntimeException('No se pudo leer la imagen.');

        if (!is_dir($this->directorio) && !@mkdir($this->directorio, 0755, true) && !is_dir($this->directorio)) {
            throw new \RuntimeException('No se pudo crear la carpeta '.$this->directorio);
        }

        // Se reemplaza de una vez: nadie recibe un escudo a medio escribir.
        $temporal = $this->archivo().'.'.bin2hex(random_bytes(4)).'.tmp';
        if (!@imagepng($imagen, $temporal) || !@rename($temporal, $this->archivo())) {
            @unlink($temporal);
            throw new \RuntimeException('No se pudo escribir en la carpeta '.$this->directorio);
        }
    }

    /** @throws \RuntimeException si no se pudo borrar */
    public function quitar(): void
    {
        if (is_file($this->archivo()) && !@unlink($this->archivo())) {
            throw new \RuntimeException('No se pudo borrar '.$this->archivo());
        }
    }

    private function archivo(): string
    {
        return $this->directorio.'/'.self::ARCHIVO;
    }
}
