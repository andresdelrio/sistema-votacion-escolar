<?php

namespace App\Controller;

use App\Entity\Cambio;
use App\Service\HistorialService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HistorialController extends AbstractController
{
    #[Route('/historial', name: 'app_historial', methods: ['GET'])]
    public function index(Request $request, HistorialService $historial): Response
    {
        $tema = (string) $request->query->get('tema');
        $tema = isset(Cambio::TEMAS[$tema]) ? $tema : null;

        return $this->render('historial/index.html.twig', $historial->pagina((int) $request->query->get('pagina', '1'), $tema) + [
            'tema' => $tema,
            'temas' => Cambio::TEMAS,
        ]);
    }
}
