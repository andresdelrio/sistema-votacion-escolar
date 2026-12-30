<?php

namespace App\Service\Estudiante;

use App\Service\LeerArchivoService;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class RegistrarEstudianteService
{
    public function __construct(
        private LeerArchivoService $leerArchivoService,
        private PrepararDatosEstudianteService $prepararDatosService,
        private DBEstudianteService $dbService,
    ) {
    }

    /**
     * Lee el archivo y dice qué pasaría al guardarlo. No modifica la base.
     *
     * @throws \App\Service\ArchivoIlegibleException
     */
    public function revisar(UploadedFile $file): array
    {
        $datos = $this->prepararDatosService->prepararEstudiantes($this->leerArchivoService->leer($file));

        return $datos + $this->dbService->comparar($datos['estudiantes']);
    }

    /** @return array{nuevos: int, actualizados: int} */
    public function guardar(array $estudiantes): array
    {
        return $this->dbService->guardar($estudiantes);
    }
}
