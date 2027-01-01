<?php

namespace App\Controller;

use App\Service\AbrirVotacionService;
use App\Service\ActaService;
use App\Service\EleccionActual;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ActaController extends AbstractController
{
    public function __construct(
        private readonly ActaService $actas,
        private readonly AbrirVotacionService $votacion,
        private readonly EleccionActual $eleccion,
    ) {
    }

    #[Route('/actas', name: 'app_actas', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('acta/index.html.twig', [
            'hay_votos' => $this->votacion->hayVotos(),
            'cerrada' => $this->votacion->haTerminado(),
        ]);
    }

    #[Route('/actas/apertura', name: 'app_acta_apertura', methods: ['GET'])]
    public function apertura(): Response
    {
        return $this->descargar($this->actas->apertura(), 'apertura');
    }

    #[Route('/actas/cierre', name: 'app_acta_cierre', methods: ['GET'])]
    public function cierre(): Response
    {
        // Lleva los resultados, que no se muestran mientras falte gente por votar.
        if (!$this->votacion->haTerminado()) {
            $this->addFlash('danger', 'El acta de cierre estará disponible cuando cierre la votación.');

            return $this->redirectToRoute('app_actas');
        }

        return $this->descargar($this->actas->cierre(), 'cierre');
    }

    private function descargar(string $pdf, string $tipo): Response
    {
        $nombre = sprintf('acta-de-%s-%d.pdf', $tipo, $this->eleccion->anio());

        return new Response($pdf, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $nombre),
        ]);
    }
}
