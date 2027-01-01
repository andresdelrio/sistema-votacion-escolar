<?php

namespace App\Controller;

use App\Repository\CandidatoRepository;
use App\Service\AbrirVotacionService;
use App\Service\EleccionActual;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class PropuestasController extends AbstractController
{
    /** Pública. Sin publicar, solo la ve el administrador, para revisarla. */
    #[Route('/propuestas', name: 'app_propuestas', methods: ['GET'])]
    public function index(CandidatoRepository $candidatos, EleccionActual $eleccion, AbrirVotacionService $votacion): Response
    {
        $publicadas = $eleccion->entidad()->isPropuestasPublicadas();
        $visible = $publicadas || $this->isGranted('ROLE_ADMIN');

        return $this->render('propuestas/index.html.twig', [
            'visible' => $visible,
            'publicadas' => $publicadas,
            'candidatos' => $visible ? $candidatos->enOrdenDeTarjeton() : [],
            'por_iniciar' => !$votacion->haIniciado(),
        ], new Response(status: $visible ? Response::HTTP_OK : Response::HTTP_NOT_FOUND));
    }

    #[Route('/candidatos/propuestas', name: 'app_propuestas_publicar', methods: ['POST'])]
    public function publicar(Request $request, EleccionActual $actual, EntityManagerInterface $em): Response
    {
        if ($this->isCsrfTokenValid('publicar_propuestas', $request->request->getString('_token'))) {
            $publicar = $request->request->getBoolean('publicar');
            $eleccion = $actual->entidad()->setPropuestasPublicadas($publicar);
            $em->persist($eleccion);
            $em->flush();
            $this->addFlash('success', $publicar ? 'La página de propuestas ya es pública.' : 'La página de propuestas ya no es pública.');
        }

        return $this->redirectToRoute('app_candidatos');
    }
}
