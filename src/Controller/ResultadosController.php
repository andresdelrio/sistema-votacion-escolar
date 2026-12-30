<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Doctrine\ORM\EntityManagerInterface;
use App\Service\AbrirVotacionService;
use App\Entity\Candidato;
use App\Entity\Estudiante;


class ResultadosController extends AbstractController
{
    #[Route('/resultados', name: 'app_resultados')]
    public function index(EntityManagerInterface $em, AbrirVotacionService $votacion): Response
    {
        // Ver resultados parciales durante la jornada podría influir en quienes faltan por votar.
        if ($votacion->estaAbierta()) {
            return $this->render('resultados/no_disponibles.html.twig');
        }

        return $this->render('resultados/resultados.html.twig', [
            'candidatos_votos' => $em->getRepository(Candidato::class)->enOrdenDeTarjeton(),
            'potencial_sufragantes' => $em->getRepository(Estudiante::class)->count([])
        ]);
    }
}
