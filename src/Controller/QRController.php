<?php

namespace App\Controller;

use App\Entity\Estudiante;
use App\Entity\Sede;
use App\Service\CodigoVotacionService;
use App\Service\Pagina;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class QRController extends AbstractController
{
    public function __construct(private readonly CodigoVotacionService $codigos)
    {
    }

    #[Route('/qr', name: 'app_qr')]
    public function index(Request $request, EntityManagerInterface $em): Response
    {
        return $this->lista($request, $em);
    }

    /** Va antes que la ruta por sede, que también aceptaría esta dirección. */
    #[Route('/qr/estudiante/{id<\d+>}', name: 'app_qr_estudiante', methods: ['GET'])]
    public function estudiante(#[MapEntity(id: 'id')] Estudiante $estudiante): Response
    {
        return $this->render('qr/index.html.twig', [
            'sedes' => [],
            'tarjetas' => $this->tarjetas([$estudiante]),
            'estudiante' => $estudiante,
        ]);
    }

    #[Route('/qr/{sede<.+>}', name: 'app_qr_sede')]
    public function sede(Request $request, EntityManagerInterface $em, string $sede): Response
    {
        if (!$em->getRepository(Sede::class)->findOneBy(['nombre' => $sede])) {
            return $this->redirectToRoute('app_qr');
        }

        return $this->lista($request, $em, $sede);
    }

    private function lista(Request $request, EntityManagerInterface $em, ?string $sede = null): Response
    {
        $estudiantes = $em->getRepository(Estudiante::class);
        $pagina = Pagina::pedida($request, $estudiantes->contarPorSede($sede));

        return $this->render('qr/index.html.twig', [
            'sedes' => array_unique(array_map(static fn (Sede $s) => $s->getNombre(), $em->getRepository(Sede::class)->findBy([], ['nombre' => 'ASC']))),
            'tarjetas' => $this->tarjetas($estudiantes->paraImprimir($sede, $pagina)),
            'sede' => $sede,
            'pagina' => $pagina,
        ]);
    }

    /**
     * @param Estudiante[] $estudiantes
     */
    private function tarjetas(array $estudiantes): array
    {
        return array_map(fn (Estudiante $estudiante) => [
            'estudiante' => $estudiante,
            'codigo' => $this->codigos->codigo($estudiante),
            'contenido' => $this->codigos->contenidoQr($estudiante),
        ], $estudiantes);
    }
}
