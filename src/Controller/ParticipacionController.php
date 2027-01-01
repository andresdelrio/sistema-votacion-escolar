<?php

namespace App\Controller;

use App\Entity\Grupo;
use App\Service\AbrirVotacionService;
use App\Service\VotacionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ParticipacionController extends AbstractController
{
    #[Route('/participacion', name: 'app_participacion', methods: ['GET'])]
    public function index(VotacionService $votacion, AbrirVotacionService $horario): Response
    {
        return $this->render('participacion/participacion.html.twig', [
            'resumen' => $votacion->participacionPorGrupo(),
            'abierta' => $horario->estaAbierta(),
            'hora' => new \DateTimeImmutable('now', new \DateTimeZone('America/Bogota')),
        ]);
    }

    #[Route('/participacion/lista', name: 'app_participacion_lista', methods: ['GET'])]
    public function lista(VotacionService $votacion): Response
    {
        return $this->render('participacion/lista.html.twig', ['grupo' => null] + $votacion->participacion());
    }

    #[Route('/participacion/grupo/{id}', name: 'app_participacion_grupo', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function grupo(Grupo $grupo, VotacionService $votacion): Response
    {
        return $this->render('participacion/lista.html.twig', ['grupo' => $grupo] + $votacion->participacion($grupo));
    }
}
