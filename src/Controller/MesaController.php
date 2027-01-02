<?php

namespace App\Controller;

use App\Entity\Estudiante;
use App\Entity\Usuario;
use App\Service\AbrirVotacionService;
use App\Service\EleccionActual;
use App\Service\MesaService;
use App\Service\Pagina;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/mesa')]
class MesaController extends AbstractController
{
    public function __construct(
        private readonly MesaService $mesa,
        private readonly AbrirVotacionService $votacion,
    ) {
    }

    /** La búsqueda va por POST para que los documentos no queden en los registros del servidor ni en el historial. */
    #[Route('', name: 'app_mesa', methods: ['GET', 'POST'])]
    public function index(Request $request, EleccionActual $eleccion): Response
    {
        $buscado = trim($request->request->getString('buscar'));
        $pagina = Pagina::pedida($request, $this->mesa->contarPendientes());

        return $this->render('mesa/index.html.twig', [
            'buscado' => $buscado,
            'resultados' => '' === $buscado ? [] : $this->mesa->buscar($buscado),
            'pendientes' => $this->mesa->pendientes($pagina),
            'pagina' => $pagina,
            'totales' => $this->mesa->totales(),
            'abierta' => $this->votacion->estaAbierta(),
            'terminada' => $this->votacion->haTerminado(),
            'exige' => $eleccion->entidad()->isExigeMesa(),
        ]);
    }

    #[Route('/{id<\d+>}/habilitar', name: 'app_mesa_habilitar', methods: ['POST'])]
    public function habilitar(Request $request, #[MapEntity(id: 'id')] Estudiante $estudiante, #[CurrentUser] Usuario $jurado): Response
    {
        if ($this->sePuedeCambiar($request)) {
            $nombre = $estudiante->getNombre();
            if ($this->mesa->habilitar($estudiante, $jurado)) {
                $this->addFlash('success', sprintf('%s ya puede votar. Puede pasar al equipo de votación.', $nombre));
            } else {
                $this->addFlash('danger', sprintf('%s ya votó. No puede votar otra vez.', $nombre));
            }
        }

        return $this->redirectToRoute('app_mesa');
    }

    #[Route('/{id<\d+>}/anular', name: 'app_mesa_anular', methods: ['POST'])]
    public function anular(Request $request, #[MapEntity(id: 'id')] Estudiante $estudiante): Response
    {
        if ($this->sePuedeCambiar($request)) {
            if ($this->mesa->anular($estudiante)) {
                $this->addFlash('success', sprintf('Se anuló la habilitación de %s.', $estudiante->getNombre()));
            } else {
                $this->addFlash('danger', sprintf('%s ya votó. La habilitación no se puede anular.', $estudiante->getNombre()));
            }
        }

        return $this->redirectToRoute('app_mesa');
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/exigir', name: 'app_mesa_exigir', methods: ['POST'])]
    public function exigir(Request $request, LoggerInterface $logger): Response
    {
        if ($this->tokenValido($request)) {
            $exige = $request->request->getBoolean('exigir');
            $this->mesa->exigir($exige);
            $logger->notice('Cambió la exigencia de la mesa de jurados', [
                'usuario' => $this->getUser()?->getUserIdentifier(),
                'exige' => $exige,
            ]);
            $this->addFlash('success', $exige
                ? 'Desde ahora solo votan los estudiantes que habilite un jurado.'
                : 'Desde ahora los estudiantes votan sin pasar por la mesa.');
        }

        return $this->redirectToRoute('app_mesa');
    }

    private function sePuedeCambiar(Request $request): bool
    {
        if (!$this->tokenValido($request)) {
            return false;
        }
        if (!$this->votacion->estaAbierta()) {
            $this->addFlash('danger', 'La votación no está abierta. No se hizo ningún cambio.');

            return false;
        }

        return true;
    }

    private function tokenValido(Request $request): bool
    {
        if ($this->isCsrfTokenValid('mesa', $request->request->getString('_token'))) {
            return true;
        }
        $this->addFlash('danger', 'La página estaba vencida. Inténtalo de nuevo.');

        return false;
    }
}
