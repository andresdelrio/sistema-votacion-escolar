<?php

namespace App\Controller;

use App\Entity\Candidato;
use App\Entity\Eleccion;
use App\Entity\EleccionAnterior;
use App\Entity\Estudiante;
use App\Entity\Votacion;
use App\Entity\Voto;
use App\Form\PrepararEleccionType;
use App\Repository\VotacionRepository;
use App\Service\AbrirVotacionService;
use App\Service\EleccionActual;
use App\Service\PrepararEleccionService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class PrepararEleccionController extends AbstractController
{
    #[Route('/eleccion/nueva', name: 'app_eleccion_nueva', methods: ['GET', 'POST'])]
    public function nueva(
        Request $request,
        EleccionActual $actual,
        AbrirVotacionService $votacion,
        PrepararEleccionService $preparar,
        EntityManagerInterface $em,
        VotacionRepository $cargos,
        LoggerInterface $logger,
    ): Response {
        if ($votacion->estaAbierta()) {
            $this->addFlash('danger', 'La votación está abierta. Podrás preparar otra elección cuando cierre.');

            return $this->redirectToRoute('app_eleccion');
        }

        $nueva = (new Eleccion())
            ->setInstitucion($actual->institucion())
            ->setNombre($actual->entidad()->getNombre())
            ->setAnio((int) (new \DateTimeImmutable('now', new \DateTimeZone('America/Bogota')))->format('Y'));
        $form = $this->createForm(PrepararEleccionType::class, $nueva, ['frase' => 'BORRAR '.$actual->anio()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $anterior = $actual->nombre().' '.$actual->anio();
            $candidatos = $form->get('candidatos')->getData();
            $estudiantes = $form->get('estudiantes')->getData();
            $votos = $preparar->preparar($nueva, $candidatos, $estudiantes);

            $logger->notice('Se preparó otra elección', [
                'usuario' => $this->getUser()?->getUserIdentifier(),
                'anterior' => $anterior,
                'nueva' => $nueva->getNombre().' '.$nueva->getAnio(),
                'votos_borrados' => $votos,
                'candidatos_borrados' => $candidatos,
                'estudiantes_borrados' => $estudiantes,
            ]);
            $this->addFlash('success', 'La nueva elección está lista para configurar.'.($votos ? ' Los totales de la anterior quedaron en Elecciones anteriores.' : ''));

            return $this->redirectToRoute('app_panel');
        }

        return $this->render('eleccion/nueva.html.twig', [
            'form' => $form,
            'cargos' => array_map(static fn (Votacion $c) => $c->getNombre(), $cargos->enOrden()),
            'votos' => $em->getRepository(Voto::class)->count([]),
            'candidatos' => $em->getRepository(Candidato::class)->count(['enBlanco' => false]),
            'estudiantes' => $em->getRepository(Estudiante::class)->count([]),
        ]);
    }

    #[Route('/eleccion/anteriores', name: 'app_elecciones_anteriores', methods: ['GET'])]
    public function anteriores(EntityManagerInterface $em): Response
    {
        return $this->render('eleccion/anteriores.html.twig', [
            'elecciones' => $em->getRepository(EleccionAnterior::class)->findBy([], ['id' => 'DESC']),
        ]);
    }
}
