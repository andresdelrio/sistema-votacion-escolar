<?php

namespace App\Controller;

use App\Form\EleccionType;
use App\Service\AbrirVotacionService;
use App\Service\EleccionActual;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class EleccionController extends AbstractController
{
    #[Route('/eleccion', name: 'app_eleccion', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        EleccionActual $actual,
        AbrirVotacionService $votacion,
        EntityManagerInterface $em,
        LoggerInterface $logger,
    ): Response {
        $guardada = $actual->entidad();
        // Se edita una copia: la página también muestra estos datos, y no deben cambiar si hay errores.
        $datos = clone $guardada;
        $form = $this->createForm(EleccionType::class, $datos, [
            'hay_votos' => $votacion->hayVotos(),
            'horario_bloqueado' => $votacion->horarioBloqueado(),
        ]);
        $form->handleRequest($request);

        $enviado = $request->request->all($form->getName());
        if ($form->isSubmitted() && $votacion->hayVotos() && !$votacion->horarioBloqueado() && $datos->getFin()) {
            $ahora = new \DateTimeImmutable('now', new \DateTimeZone('America/Bogota'));
            if ($datos->getFin()->format('Y-m-d H:i:s') <= $ahora->format('Y-m-d H:i:s')) {
                $form->get('fin')->addError(new FormError('Esa hora ya pasó. Con votos registrados, la votación se cerraría y no se podría reabrir. Para cerrar ya, escribe una hora dentro de uno o dos minutos.'));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $guardada
                ->setInstitucion($datos->getInstitucion())
                ->setNombre($datos->getNombre())
                ->setAnio($datos->getAnio())
                ->setInicio($datos->getInicio())
                ->setFin($datos->getFin());
            $em->persist($guardada);
            $em->flush();
            $logger->notice('Configuración de la elección modificada', [
                'usuario' => $this->getUser()?->getUserIdentifier(),
                'inicio' => $datos->getInicio()->format('Y-m-d H:i'),
                'fin' => $datos->getFin()->format('Y-m-d H:i'),
            ]);
            if ($votacion->horarioBloqueado() && isset($enviado['fin'])) {
                $this->addFlash('danger', 'El horario no cambió: la votación ya cerró y tiene votos, así que no se puede reabrir.');
            }
            $this->addFlash('success', 'Se guardaron los datos de la elección.'.($votacion->estaAbierta() ? ' La votación está abierta.' : ''));

            return $this->redirectToRoute('app_eleccion');
        }

        return $this->render('eleccion/index.html.twig', ['form' => $form]);
    }
}
