<?php

namespace App\Controller;

use App\Entity\Candidato;
use App\Form\CandidatoType;
use App\Repository\CandidatoRepository;
use App\Repository\VotacionRepository;
use App\Service\AbrirVotacionService;
use App\Service\ReducirImagenService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;

#[Route('/candidatos')]
class CandidatoController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CandidatoRepository $candidatos,
        private readonly VotacionRepository $cargos,
        private readonly AbrirVotacionService $votacion,
        private readonly SluggerInterface $slugger,
        private readonly ReducirImagenService $reducirImagen,
    ) {
    }

    #[Route('', name: 'app_candidatos', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('candidato/index.html.twig', [
            'candidatos' => $this->candidatos->enOrdenDeTarjeton(),
            'hay_blanco' => null !== $this->candidatos->findOneBy(['enBlanco' => true]),
            'bloqueados' => $this->votacion->candidatosBloqueados(),
        ]);
    }

    #[Route('/nuevo', name: 'app_candidato_nuevo', methods: ['GET', 'POST'])]
    public function nuevo(Request $request): Response
    {
        return $this->editarCandidato($request, (new Candidato())->setVotacion($this->cargos->principal()));
    }

    #[Route('/{id<\d+>}/editar', name: 'app_candidato_editar', methods: ['GET', 'POST'])]
    public function editar(Request $request, #[MapEntity(id: 'id')] Candidato $candidato): Response
    {
        if ($candidato->isEnBlanco()) {
            throw $this->createNotFoundException('El voto en blanco no se edita.');
        }

        return $this->editarCandidato($request, $candidato);
    }

    #[Route('/en-blanco', name: 'app_candidato_en_blanco', methods: ['POST'])]
    public function enBlanco(Request $request): Response
    {
        if ($this->puedeCambiar($request, 'en_blanco') && !$this->candidatos->findOneBy(['enBlanco' => true])) {
            $this->em->persist(Candidato::votoEnBlanco($this->cargos->principal()));
            $this->em->flush();
            $this->addFlash('success', 'El tarjetón ya incluye el voto en blanco.');
        }

        return $this->redirectToRoute('app_candidatos');
    }

    #[Route('/{id<\d+>}/eliminar', name: 'app_candidato_eliminar', methods: ['POST'])]
    public function eliminar(Request $request, #[MapEntity(id: 'id')] Candidato $candidato): Response
    {
        if ($this->puedeCambiar($request, 'eliminar_candidato_'.$candidato->getId())) {
            $this->em->remove($candidato);
            $this->em->flush();
            $this->borrarFoto($candidato->getImagen());
            $this->addFlash('success', sprintf('%s ya no está en el tarjetón.', $candidato->getNombre()));
        }

        return $this->redirectToRoute('app_candidatos');
    }

    private function editarCandidato(Request $request, Candidato $candidato): Response
    {
        if ($this->votacion->candidatosBloqueados()) {
            $this->avisarBloqueo();

            return $this->redirectToRoute('app_candidatos');
        }

        $fotoAnterior = $candidato->getImagen();
        $form = $this->createForm(CandidatoType::class, $candidato, ['con_foto' => null !== $fotoAnterior]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $foto = $form->get('imagen')->getData();
            if ($foto) {
                $candidato->setImagen($this->guardarFoto($foto));
            }
            $this->em->persist($candidato);
            $this->em->flush();
            if ($foto) {
                $this->borrarFoto($fotoAnterior);
            }
            $this->addFlash('success', sprintf('Se guardó a %s.', $candidato->getNombre()));

            return $this->redirectToRoute('app_candidatos');
        }

        return $this->render('candidato/formulario.html.twig', ['form' => $form, 'es_nuevo' => null === $candidato->getId()]);
    }

    private function puedeCambiar(Request $request, string $token): bool
    {
        if ($this->votacion->candidatosBloqueados()) {
            $this->avisarBloqueo();

            return false;
        }

        return $this->isCsrfTokenValid($token, $request->request->getString('_token'));
    }

    private function avisarBloqueo(): void
    {
        $this->addFlash('danger', 'Los candidatos no se pueden cambiar con la votación abierta o con votos registrados.');
    }

    private function guardarFoto(UploadedFile $foto): string
    {
        $directorio = $this->getParameter('imagenes_candidatos');
        $nombre = $this->slugger->slug(pathinfo($foto->getClientOriginalName(), \PATHINFO_FILENAME)).'-'.uniqid().'.'.$foto->guessExtension();
        $foto->move($directorio, $nombre);

        return $this->reducirImagen->reducir($directorio, $nombre);
    }

    private function borrarFoto(?string $nombre): void
    {
        $ruta = $this->getParameter('imagenes_candidatos').'/'.$nombre;
        if ($nombre && is_file($ruta)) {
            unlink($ruta);
        }
    }
}
