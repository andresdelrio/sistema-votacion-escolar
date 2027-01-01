<?php

namespace App\Controller;

use App\Service\AbrirVotacionService;
use App\Service\EleccionActual;
use App\Service\ResultadosService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class ResultadosController extends AbstractController
{
    public function __construct(
        private readonly ResultadosService $resultados,
        private readonly EleccionActual $eleccion,
    ) {
    }

    #[Route('/resultados', name: 'app_resultados', methods: ['GET'])]
    public function index(AbrirVotacionService $votacion): Response
    {
        // Ver resultados parciales durante la jornada podría influir en quienes faltan por votar.
        if (!$votacion->haTerminado()) {
            return $this->render('resultados/no_disponibles.html.twig');
        }

        return $this->render('resultados/resultados.html.twig', $this->resultados->conteo() + [
            'publicados' => $this->resultados->estanPublicados(),
        ]);
    }

    #[Route('/resultados/excel', name: 'app_resultados_excel', methods: ['GET'])]
    public function excel(AbrirVotacionService $votacion): Response
    {
        return $votacion->haTerminado() ? $this->descargar() : $this->redirectToRoute('app_resultados');
    }

    #[Route('/resultados/publicar', name: 'app_resultados_publicar', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function publicar(Request $request, LoggerInterface $logger): Response
    {
        if (!$this->isCsrfTokenValid('publicar_resultados', $request->request->getString('_token'))) {
            $this->addFlash('danger', 'No se hizo el cambio. Inténtalo de nuevo.');

            return $this->redirectToRoute('app_resultados');
        }

        if (!$request->request->getBoolean('publicar')) {
            $this->resultados->retirar();
            $this->addFlash('success', 'Los resultados ya no están publicados.');
            $logger->notice('Publicación de resultados retirada', ['usuario' => $this->getUser()?->getUserIdentifier()]);
        } elseif ($this->resultados->sePuedenPublicar()) {
            $this->resultados->publicar();
            $this->addFlash('success', 'Los resultados están publicados.');
            $logger->notice('Resultados publicados', ['usuario' => $this->getUser()?->getUserIdentifier()]);
        } else {
            $this->addFlash('danger', 'Los resultados solo se publican con la votación cerrada y con votos.');
        }

        return $this->redirectToRoute('app_resultados');
    }

    /** Página sin contraseña. Su dirección no empieza por /resultados, que es privada en security.yaml. */
    #[Route('/escrutinio', name: 'app_resultados_publicos', methods: ['GET'])]
    public function publicos(): Response
    {
        $publicados = $this->resultados->estanPublicados();
        $respuesta = $this->render('resultados/publicos.html.twig', ['publicados' => $publicados] + ($publicados ? $this->resultados->conteo() : []));
        // Lleva nombres y fotos de menores de edad: que no aparezca en buscadores.
        $respuesta->headers->set('X-Robots-Tag', 'noindex, noimageindex');

        return $respuesta;
    }

    #[Route('/escrutinio/excel', name: 'app_resultados_publicos_excel', methods: ['GET'])]
    public function publicosExcel(): Response
    {
        return $this->resultados->estanPublicados() ? $this->descargar() : $this->redirectToRoute('app_resultados_publicos');
    }

    private function descargar(): Response
    {
        $respuesta = $this->file($this->resultados->excel(), sprintf('resultados-%d.xlsx', $this->eleccion->anio()))->deleteFileAfterSend();
        $respuesta->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        return $respuesta;
    }
}
