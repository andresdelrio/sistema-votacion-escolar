<?php

namespace App\Controller;

use App\Form\IngresoParaVotarType;
use App\Service\HistorialService;
use App\Service\SimulacroService;
use App\Service\TarjetonService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Recorrido de práctica. Usa las pantallas de la votación real, pero con rutas, sesión y tablas propias.
 */
class SimulacroController extends AbstractController
{
    public function __construct(private readonly SimulacroService $simulacro)
    {
    }

    #[Route('/panel/simulacro', name: 'app_panel_simulacro', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function panel(): Response
    {
        $activo = $this->simulacro->estaActivo();

        return $this->render('simulacro/panel.html.twig', [
            'activo' => $activo,
            'simulacro' => $this->simulacro->actual(),
            'impedimento' => $this->simulacro->impedimento(),
            'tarjetones' => $this->simulacro->tarjetones(),
            'participantes' => $this->simulacro->participantes(),
            'votos' => $this->simulacro->conteo(),
            'tarjetas' => $activo ? $this->simulacro->tarjetasDePrueba() : [],
        ]);
    }

    #[Route('/panel/simulacro/{accion<iniciar|terminar|borrar>}', name: 'app_panel_simulacro_accion', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function accion(Request $request, string $accion, LoggerInterface $logger, HistorialService $historial, EntityManagerInterface $em): Response
    {
        $respuesta = $this->redirectToRoute('app_panel_simulacro');
        if (!$this->isCsrfTokenValid('simulacro', $request->request->getString('_token'))) {
            $this->addFlash('danger', 'La página caducó. Intenta de nuevo.');

            return $respuesta;
        }

        if ('iniciar' === $accion) {
            if ($impedimento = $this->simulacro->impedimento()) {
                $this->addFlash('danger', $impedimento);

                return $respuesta;
            }
            // Un doble toque no debe borrar la práctica que acaba de empezar.
            if ($this->simulacro->estaActivo()) {
                return $respuesta;
            }
        } elseif ('terminar' === $accion && !$this->simulacro->estaActivo()) {
            return $respuesta;
        }

        $usuario = $this->getUser()?->getUserIdentifier();
        $this->simulacro->{$accion}();
        $historial->registrar('simulacro', match ($accion) {
            'iniciar' => 'Inició el simulacro',
            'terminar' => 'Terminó el simulacro',
            'borrar' => 'Borró los datos del simulacro',
        });
        $em->flush();
        $logger->notice('Simulacro: '.$accion, ['usuario' => $usuario]);
        $this->addFlash('success', match ($accion) {
            'iniciar' => 'El simulacro empezó, con todo en cero.',
            'terminar' => 'El simulacro terminó.',
            'borrar' => 'Se borraron los datos del simulacro.',
        });

        return $respuesta;
    }

    #[Route('/simulacro', name: 'app_simulacro', methods: ['GET', 'POST'])]
    public function ingreso(Request $request): Response
    {
        if (!$this->simulacro->estaActivo()) {
            return $this->redirectToRoute('app_inicio');
        }

        $sesion = $request->getSession();
        $sesion->remove('simulacro');
        $sesion->remove('simulacro_registrado');

        $form = $this->createForm(IngresoParaVotarType::class);
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->render('simulacro/inicio.html.twig', ['form' => $form->createView()]);
        }

        $documento = $this->simulacro->identificar((string) $form->get('documento')->getData(), (string) $form->get('codigo')->getData());
        if (null === $documento) {
            return $this->confirmar('El documento o el código no son correctos, por favor repórtalo con tu profesor');
        }
        if ($this->simulacro->yaVoto($documento)) {
            return $this->confirmar('Ya has votado en el simulacro');
        }

        $sesion->migrate(true);
        $sesion->set('simulacro', ['documento' => $documento, 'ingreso' => bin2hex(random_bytes(16))]);

        return $this->redirectToRoute('app_simulacro_tarjeton');
    }

    #[Route('/simulacro/tarjeton', name: 'app_simulacro_tarjeton', methods: ['GET'])]
    public function tarjeton(Request $request): Response
    {
        $votante = $request->getSession()->get('simulacro');
        if (!$votante || !$this->simulacro->estaActivo()) {
            return $this->redirectToRoute('app_simulacro');
        }

        return $this->render('simulacro/tarjeton.html.twig', [
            'tarjetones' => $this->simulacro->tarjetones(),
            'ingreso' => $votante['ingreso'],
            'destino' => 'app_simulacro_votar',
        ]);
    }

    #[Route('/simulacro/votar', name: 'app_simulacro_votar', methods: ['POST'])]
    public function votar(Request $request, TarjetonService $tarjeton): Response
    {
        $sesion = $request->getSession();
        $ingreso = $request->request->getString('ingreso');
        $registrado = $sesion->get('simulacro_registrado');
        if (\is_string($registrado)) {
            // Sesión anterior a los varios cargos.
            $registrado = ['ingreso' => $registrado, 'varios' => false];
        }
        if ('' !== $ingreso && $registrado && $registrado['ingreso'] === $ingreso) {
            return $this->confirmar($registrado['varios'] ? 'Tus votos de práctica ya quedaron registrados' : 'Tu voto de práctica ya quedó registrado', registrado: true);
        }

        if (!$this->simulacro->estaActivo()) {
            $sesion->remove('simulacro');

            return $this->confirmar('El simulacro terminó. Este voto no se registró');
        }

        $votante = $sesion->get('simulacro');
        $votos = $request->request->all()['votos'] ?? null;
        $elegidos = $tarjeton->leer($this->simulacro->tarjetones(), \is_array($votos) ? $votos : []);
        if (!$votante || $votante['ingreso'] !== $ingreso
            || !$elegidos
            || !$this->isCsrfTokenValid('registrar_voto', $request->request->getString('_token'))) {
            return $this->confirmar('No se ha registrado el voto de práctica, por favor ingresa nuevamente');
        }

        $sesion->remove('simulacro');
        if (!$this->simulacro->votar($votante['documento'], $elegidos)) {
            return $this->confirmar('Ya habías votado en el simulacro. Solo cuenta el primer voto de práctica');
        }
        // Se anota si eran varios porque, al reenviar, el simulacro puede haberse borrado.
        $varios = \count($elegidos) > 1;
        $sesion->set('simulacro_registrado', ['ingreso' => $ingreso, 'varios' => $varios]);

        return $this->confirmar($varios ? 'Tus votos de práctica han sido registrados' : 'Tu voto de práctica ha sido registrado', registrado: true);
    }

    private function confirmar(string $mensaje, bool $registrado = false): Response
    {
        return $this->render('simulacro/confirmacion.html.twig', ['confirmacion' => $mensaje, 'registrado' => $registrado]);
    }
}
