<?php

namespace App\Controller;

use App\Service\VotacionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ParticipacionController extends AbstractController
{
    #[Route('/participacion', name: 'app_participacion')]
    public function index(VotacionService $votacion): Response
    {
        return $this->render('participacion/participacion.html.twig', $votacion->participacion());
    }
}
