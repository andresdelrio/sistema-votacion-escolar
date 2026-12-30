<?php

namespace App\Controller;

use App\Service\AbrirVotacionService;
use App\Service\CodigoVotacionService;
use App\Repository\SufraganteRepository;
use App\Repository\EstudianteRepository;
use App\Form\IngresoParaVotarType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class InicioController extends AbstractController
{
    #[Route('/', name: 'app_inicio')]
    public function index(Request $request, AbrirVotacionService $abrirVotacion, 
                            SufraganteRepository $sufraganteRepository,
                            EstudianteRepository $estudianteRepository,
                            CodigoVotacionService $codigos): Response
    {
        $fecha_inicio = new \DateTime($_ENV['INICIO_VOTACION'], new \DateTimeZone('America/Bogota'));
        $fecha_fin = new \DateTime($_ENV['FIN_VOTACION'], new \DateTimeZone('America/Bogota'));
     
 
         if(!($abrirVotacion->revisar_fecha(new \DateTime('NOW', new \DateTimeZone('America/Bogota')))))
         {
             return $this->render('confirmacion/abrir_voto.html.twig', [
                 'mensaje' => 'Las votaciones digitales inician el '. $fecha_inicio->format('d-m-y') .' a las ' . $fecha_inicio->format('H:i'),
                 'fecha_cierre' =>$fecha_inicio->format('M d, Y H:i:s'),
             ]);
         }
 
         if(($abrirVotacion->votacion_cerrada(new \DateTime('NOW', new \DateTimeZone('America/Bogota')))))
         {
             return $this->render('confirmacion/votacion_cerrada.html.twig', [
                 'mensaje' => 'La votación terminó el '. $fecha_fin->format('d-m-y').' a las ' . $fecha_fin->format('H:i')
             ]);
         }
 
        // Solo se borran los datos del votante anterior, para no cerrar la sesión de un administrador.
        $sesion = $request->getSession();
        $sesion->remove('estudiante');

        $form = $this->createForm(IngresoParaVotarType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $estudiante = $estudianteRepository->findOneBy(['documento' => trim($form->get('documento')->getData())]);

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

            $sesion->migrate(true);
            $sesion->set('estudiante', $estudiante->getId());

            return $this->redirectToRoute('app_tarjeton');
        }

         return $this->render('inicio/inicio.html.twig', [
             'form' => $form->createView()
         ]);
    }
}
