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
use Symfony\Component\String\Slugger\SluggerInterface;

/**
 * Con varios cargos, «cargo» lleva el id de uno. Con uno solo no hace falta.
 */
class ResultadosController extends AbstractController
{
    public function __construct(
        private readonly ResultadosService $resultados,
        private readonly EleccionActual $eleccion,
        private readonly SluggerInterface $slugger,
    ) {
    }

    #[Route('/resultados', name: 'app_resultados', methods: ['GET'])]
    public function index(AbrirVotacionService $votacion): Response
    {
        // Ver resultados parciales durante la jornada podría influir en quienes faltan por votar.
        if (!$votacion->haTerminado()) {
            return $this->render('resultados/no_disponibles.html.twig');
        }

        return $this->render('resultados/resultados.html.twig', $this->resultados->conteo());
    }

    #[Route('/resultados/excel', name: 'app_resultados_excel', methods: ['GET'])]
    public function excel(Request $request, AbrirVotacionService $votacion): Response
    {
        return $votacion->haTerminado() ? $this->descargar($request, 'app_resultados') : $this->redirectToRoute('app_resultados');
    }

    #[Route('/resultados/publicar', name: 'app_resultados_publicar', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function publicar(Request $request, LoggerInterface $logger): Response
    {
        $cargos = $this->resultados->conteo()['cargos'];
        $elegido = ResultadosService::elegir($cargos, $request->request->getString('cargo'));
        if (!$elegido || !$this->isCsrfTokenValid('publicar_resultados', $request->request->getString('_token'))) {
            $this->addFlash('danger', 'No se hizo el cambio. Inténtalo de nuevo.');

            return $this->redirectToRoute('app_resultados');
        }

        $cargo = $elegido['cargo'];
        $deCargo = \count($cargos) > 1 ? ' de '.$cargo->getNombre() : '';
        $contexto = ['usuario' => $this->getUser()?->getUserIdentifier(), 'cargo' => $cargo->getNombre()];
        if (!$request->request->getBoolean('publicar')) {
            $this->resultados->retirar($cargo);
            $this->addFlash('success', 'Los resultados'.$deCargo.' ya no están publicados.');
            $logger->notice('Publicación de resultados retirada', $contexto);
        } elseif ($this->resultados->sePuedenPublicar($cargo)) {
            $this->resultados->publicar($cargo);
            $this->addFlash('success', 'Los resultados'.$deCargo.' están publicados.');
            $logger->notice('Resultados publicados', $contexto);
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
    public function publicosExcel(Request $request): Response
    {
        return $this->descargar($request, 'app_resultados_publicos', soloPublicados: true);
    }

    private function descargar(Request $request, string $regreso, bool $soloPublicados = false): Response
    {
        $conteo = $this->resultados->conteo();
        $elegido = ResultadosService::elegir($conteo['cargos'], $request->query->getString('cargo'));
        if (!$elegido || ($soloPublicados && !$elegido['publicada'])) {
            return $this->redirectToRoute($regreso);
        }

        $varios = \count($conteo['cargos']) > 1;
        $nombre = sprintf('resultados-%s%d.xlsx', $varios ? $this->slugger->slug($elegido['cargo']->getNombre())->lower().'-' : '', $this->eleccion->anio());
        $respuesta = $this->file($this->resultados->excel($elegido, $conteo['potencial_sufragantes'], $varios), $nombre)->deleteFileAfterSend();
        $respuesta->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        return $respuesta;
    }
}
