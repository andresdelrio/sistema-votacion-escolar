<?php

namespace App\Controller;

use App\Form\EscudoType;
use App\Service\EscudoService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/eleccion/escudo')]
class EscudoController extends AbstractController
{
    public function __construct(
        private readonly EscudoService $escudo,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('', name: 'app_escudo', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $form = $this->createForm(EscudoType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            return $this->cambiar(
                fn () => $this->escudo->guardar($form->get('imagen')->getData()->getPathname()),
                'El escudo se cambió en todas las pantallas.',
            );
        }

        return $this->render('eleccion/escudo.html.twig', ['form' => $form]);
    }

    #[Route('/quitar', name: 'app_escudo_quitar', methods: ['POST'])]
    public function quitar(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('quitar_escudo', $request->request->getString('_token'))) {
            return $this->redirectToRoute('app_escudo');
        }

        return $this->cambiar($this->escudo->quitar(...), 'Se quitó el escudo.');
    }

    private function cambiar(callable $accion, string $mensaje): Response
    {
        try {
            $accion();
            $this->logger->notice($mensaje, ['usuario' => $this->getUser()?->getUserIdentifier()]);
            $this->addFlash('success', $mensaje);
        } catch (\RuntimeException $e) {
            $this->logger->error('No se pudo cambiar el escudo', ['exception' => $e]);
            $this->addFlash('danger', 'No se pudo cambiar el escudo. Comprueba que el servidor permite escribir en la carpeta public/uploads.');
        }

        return $this->redirectToRoute('app_escudo');
    }
}
