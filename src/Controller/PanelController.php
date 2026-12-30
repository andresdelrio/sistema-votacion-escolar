<?php

namespace App\Controller;

use App\Entity\Estudiante;
use App\Entity\Sufragante;
use App\Repository\CandidatoRepository;
use App\Service\AbrirVotacionService;
use App\Service\CodigoVotacionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class PanelController extends AbstractController
{
    #[Route('/panel', name: 'app_panel', methods: ['GET'])]
    public function index(
        EntityManagerInterface $em,
        CandidatoRepository $candidatos,
        AbrirVotacionService $votacion,
        CodigoVotacionService $codigos,
    ): Response {
        $enBlanco = $candidatos->count(['enBlanco' => true]);

        return $this->render('panel/index.html.twig', [
            'estado' => $votacion->haTerminado() ? 'Cerrada' : ($votacion->haIniciado() ? 'Abierta' : 'Sin iniciar'),
            'estudiantes' => $em->getRepository(Estudiante::class)->count([]),
            'votantes' => $em->getRepository(Sufragante::class)->count([]),
            'candidatos' => $candidatos->count([]) - $enBlanco,
            'falta_blanco' => !$enBlanco,
            'falta_clave' => !$codigos->estaConfigurado(),
        ]);
    }
}
