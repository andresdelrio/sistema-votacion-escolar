<?php

namespace App\Service;

use App\Entity\Estudiante;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Calcula el código personal que cada estudiante necesita, además de su documento, para votar.
 *
 * El código no se guarda: se deriva del documento con una clave secreta, así que ni la base de
 * datos ni quien conozca el documento permiten obtenerlo. Cambiar la clave o el año de la
 * elección invalida todos los códigos ya impresos.
 */
class CodigoVotacionService
{
    // Sin I, L, O ni U para que no se confundan al escribir el código a mano.
    private const ALFABETO = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    private const LONGITUD = 8;
    private const CLAVE_MINIMA = 32;

    public function __construct(
        #[\SensitiveParameter]
        #[Autowire('%env(CLAVE_CODIGOS_VOTO)%')]
        private readonly string $clave,
        #[Autowire('%env(ANIO_ELECCION)%')]
        private readonly string $anioEleccion,
    ) {
    }

    public function estaConfigurado(): bool
    {
        return \strlen($this->clave) >= self::CLAVE_MINIMA;
    }

    public function codigo(Estudiante $estudiante): string
    {
        if (!$this->estaConfigurado()) {
            throw new \LogicException('Define CLAVE_CODIGOS_VOTO con al menos 32 caracteres, por ejemplo con "openssl rand -hex 32".');
        }

        $hash = hash_hmac('sha256', $this->anioEleccion.'|'.$estudiante->getDocumento(), $this->clave, true);
        $codigo = '';
        for ($i = 0; $i < self::LONGITUD; ++$i) {
            $codigo .= self::ALFABETO[\ord($hash[$i]) % 32];
        }

        return $codigo;
    }

    public function esValido(Estudiante $estudiante, string $codigo): bool
    {
        $codigo = strtr(strtoupper(trim($codigo)), ['I' => '1', 'L' => '1', 'O' => '0']);

        return hash_equals($this->codigo($estudiante), $codigo);
    }

    /**
     * Texto que debe llevar el QR del estudiante: DOCUMENTO-CODIGO.
     */
    public function contenidoQr(Estudiante $estudiante): string
    {
        return $estudiante->getDocumento().'-'.$this->codigo($estudiante);
    }
}
