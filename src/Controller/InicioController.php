<?php

namespace App\Controller;

use App\Service\AbrirVotacionService;
use App\Service\CodigoVotacionService;
use App\Service\EleccionActual;
use App\Service\MesaService;
use App\Service\ResultadosService;
use App\Service\Estudiante\PrepararDatosEstudianteService;
use App\Repository\SufraganteRepository;
use App\Repository\EstudianteRepository;
use App\Form\IngresoParaVotarType;
use App\Service\SimulacroService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class InicioController extends AbstractController
{
    public function __construct(private readonly SimulacroService $simulacro)
    {
    }

    #[Route('/', name: 'app_inicio')]
    public function index(Request $request, AbrirVotacionService $abrirVotacion, 
                            SufraganteRepository $sufraganteRepository,
                            EstudianteRepository $estudianteRepository,
                            CodigoVotacionService $codigos,
                            EleccionActual $eleccion,
                            MesaService $mesa,
                            ResultadosService $resultados): Response
    {
        if (!$abrirVotacion->haIniciado()) {
            if ($this->simulacro->estaActivo()) {
                return $this->redirectToRoute('app_simulacro');
            }

            $inicio = $eleccion->inicio();

            return $this->render('confirmacion/abrir_voto.html.twig', [
                'mensaje' => 'Las votaciones digitales inician el '.$inicio->format('d-m-Y').' a las '.$inicio->format('H:i'),
                'inicio' => $inicio,
            ]);
        }

        if ($abrirVotacion->haTerminado()) {
            $fin = $eleccion->fin();

            return $this->render('confirmacion/votacion_cerrada.html.twig', [
                'mensaje' => 'La votación terminó el '.$fin->format('d-m-Y').' a las '.$fin->format('H:i'),
                'publicados' => $resultados->estanPublicados(),
            ]);
        }

        // Solo se borran los datos del votante anterior, para no cerrar la sesión de un administrador.
        $sesion = $request->getSession();
        $sesion->remove('estudiante');
        $sesion->remove('ingreso');
        $sesion->remove('voto_registrado');

        $form = $this->createForm(IngresoParaVotarType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $estudiante = $estudianteRepository->findOneBy(['documento' => PrepararDatosEstudianteService::normalizarDocumento($form->get('documento')->getData())]);

            // El mismo mensaje para documento y código, para no revelar qué documentos existen.
            if (!$estudiante || !$codigos->esValido($estudiante, $form->get('codigo')->getData())) {
                return $this->render('confirmacion/confirmacion.html.twig', [
                    'confirmacion' => 'El documento o el código no son correctos, por favor repórtalo con tu profesor',
                ]);
            }

            if ($sufraganteRepository->findOneBy(['estudiante' => $estudiante])) {
                $sesion->set('confirmacion', 'Ya has votado');

                return $this->redirectToRoute('app_confirmacion');
            }

            if (!$mesa->puedeVotar($estudiante)) {
                return $this->render('confirmacion/confirmacion.html.twig', [
                    'confirmacion' => 'Primero pasa por la mesa de jurados para que te habiliten',
                ]);
            }

            $sesion->migrate(true);
            $sesion->set('estudiante', $estudiante->getId());
            // Ata el tarjetón a este ingreso: en otra pestaña del mismo equipo puede haber otro estudiante.
            $sesion->set('ingreso', bin2hex(random_bytes(16)));

            return $this->redirectToRoute('app_tarjeton');
        }

         return $this->render('inicio/inicio.html.twig', [
             'form' => $form->createView()
         ]);
    }
}
