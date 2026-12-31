<?php

namespace App\Controller;

use App\Entity\Candidato;
use App\Entity\Estudiante;
use App\Entity\Voto;
use App\Service\AbrirVotacionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ResultadosController extends AbstractController
{
    #[Route('/resultados', name: 'app_resultados')]
    public function index(EntityManagerInterface $em, AbrirVotacionService $votacion): Response
    {
        // Ver resultados parciales durante la jornada podría influir en quienes faltan por votar.
        if (!$votacion->haTerminado()) {
            return $this->render('resultados/no_disponibles.html.twig');
        }

        $conteo = $em->createQuery('SELECT IDENTITY(v.candidato) AS candidato, COUNT(v.id) AS votos FROM '.Voto::class.' v GROUP BY v.candidato')->getArrayResult();

        return $this->render('resultados/resultados.html.twig', [
            'candidatos' => $em->getRepository(Candidato::class)->enOrdenDeTarjeton(),
            'votos' => array_column($conteo, 'votos', 'candidato'),
            'potencial_sufragantes' => $em->getRepository(Estudiante::class)->count([]),
        ]);
    }
}
