<?php

namespace App\Controller;

use App\Entity\Estudiante;
use App\Entity\Sede;
use App\Service\CodigoVotacionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class QRController extends AbstractController
{
    public function __construct(private readonly CodigoVotacionService $codigos)
    {
    }

    #[Route('/qr', name: 'app_qr')]
    public function index(EntityManagerInterface $em): Response
    {
        return $this->render('qr/index.html.twig', [
            'tarjetas' => $this->tarjetas($em->getRepository(Estudiante::class)->findAll()),
        ]);
    }

    #[Route('/qr/{sede}', name: 'app_qr_sede')]
    public function sede(EntityManagerInterface $em, string $sede): Response
    {
        if (!$em->getRepository(Sede::class)->findOneBy(['nombre' => $sede])) {
            return $this->redirectToRoute('app_qr');
        }

        return $this->render('qr/index.html.twig', [
            'tarjetas' => $this->tarjetas($em->getRepository(Estudiante::class)->findBySede($sede)),
            'sede' => $sede,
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
