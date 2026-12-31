<?php

namespace App\Controller;

use App\Repository\CandidatoRepository;
use App\Service\AbrirVotacionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class TarjetonController extends AbstractController
{
    #[Route('/tarjeton', name: 'app_tarjeton')]
    public function index(Request $request, CandidatoRepository $candidatoRepository, AbrirVotacionService $votacion): Response
    {
        if (!$votacion->estaAbierta()) {
            return $this->redirectToRoute('app_inicio');
        }

        if (!$request->getSession()->get('estudiante')) {
            return $this->render('confirmacion/confirmacion.html.twig', [
                'confirmacion' => 'Para votar debes ingresar con tu código QR, o con tu documento y tu código de votación.',
            ]);
        }

        return $this->render('tarjeton/index.html.twig', [
            'candidatos' => $candidatoRepository->enOrdenDeTarjeton(),
            'ingreso' => $request->getSession()->get('ingreso'),
        ]);
    }
}
