<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Comprobación para el monitoreo. Consulta la base de datos porque la portada
 * responde 200 aunque la base esté caída y nadie pueda votar.
 */
#[AsController]
class SaludController
{
    #[Route('/salud', name: 'app_salud', methods: ['GET'])]
    public function __invoke(Connection $conexion, LoggerInterface $logger): JsonResponse
    {
        try {
            $conexion->executeQuery('SELECT 1')->fetchOne();
            $respuesta = new JsonResponse(['estado' => 'ok']);
        } catch (\Throwable $e) {
            $logger->critical('La base de datos no responde.', ['exception' => $e]);
            $respuesta = new JsonResponse(['estado' => 'error'], 503);
        }
        $respuesta->headers->set('Cache-Control', 'no-store');

        return $respuesta;
    }
}
