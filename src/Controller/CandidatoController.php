<?php

namespace App\Controller;

use App\Entity\Candidato;
use App\Entity\Votacion;
use App\Form\CandidatoType;
use App\Form\CargoType;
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
            'cargos' => $this->candidatos->porCargo(),
            'repetidos' => $this->candidatos->enVariosCargos(),
            'bloqueados' => $this->votacion->candidatosBloqueados(),
        ]);
    }

    #[Route('/nuevo', name: 'app_candidato_nuevo', methods: ['GET', 'POST'])]
    public function nuevo(Request $request): Response
    {
        return $this->editarCandidato($request, (new Candidato())->setVotacion($this->cargo($request->query->getString('cargo'))));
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
        $cargo = $this->cargo($request->request->getString('cargo'));
        if ($this->puedeCambiar($request, 'en_blanco') && !$this->candidatos->findOneBy(['votacion' => $cargo, 'enBlanco' => true])) {
            $this->em->persist(Candidato::votoEnBlanco($cargo));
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

    #[Route('/cargos/nuevo', name: 'app_cargo_nuevo', methods: ['GET', 'POST'])]
    public function nuevoCargo(Request $request): Response
    {
        return $this->editarCargo($request, new Votacion());
    }

    #[Route('/cargos/{id<\d+>}/editar', name: 'app_cargo_editar', methods: ['GET', 'POST'])]
    public function cambiarCargo(Request $request, #[MapEntity(id: 'id')] Votacion $cargo): Response
    {
        return $this->editarCargo($request, $cargo);
    }

    /** Borra también a sus candidatos. Siempre queda un cargo. */
    #[Route('/cargos/{id<\d+>}/eliminar', name: 'app_cargo_eliminar', methods: ['POST'])]
    public function eliminarCargo(Request $request, #[MapEntity(id: 'id')] Votacion $cargo): Response
    {
        if ($this->puedeCambiar($request, 'eliminar_cargo_'.$cargo->getId())) {
            if ($this->cargos->count([]) < 2) {
                $this->addFlash('danger', 'Debe quedar al menos un cargo.');

                return $this->redirectToRoute('app_candidatos');
            }
            $candidatos = $this->candidatos->findBy(['votacion' => $cargo]);
            array_walk($candidatos, $this->em->remove(...));
            $this->em->remove($cargo);
            $this->em->flush();
            foreach ($candidatos as $candidato) {
                $this->borrarFoto($candidato->getImagen());
            }
            $this->addFlash('success', sprintf('Se eliminó el cargo %s.', $cargo->getNombre()));
        }

        return $this->redirectToRoute('app_candidatos');
    }

    private function editarCargo(Request $request, Votacion $cargo): Response
    {
        if ($this->votacion->candidatosBloqueados()) {
            $this->avisarBloqueo();

            return $this->redirectToRoute('app_candidatos');
        }

        $form = $this->createForm(CargoType::class, $cargo);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($cargo);
            $this->em->flush();
            $this->addFlash('success', sprintf('Se guardó el cargo %s.', $cargo->getNombre()));

            return $this->redirectToRoute('app_candidatos');
        }

        return $this->render('candidato/cargo.html.twig', ['form' => $form, 'es_nuevo' => null === $cargo->getId()]);
    }

    /** Con un solo cargo no hace falta indicarlo. */
    private function cargo(string $id): Votacion
    {
        if ('' === $id) {
            return $this->cargos->principal();
        }

        return (ctype_digit($id) ? $this->cargos->find((int) $id) : null) ?? throw $this->createNotFoundException('Ese cargo no existe.');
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

        return $this->render('candidato/formulario.html.twig', [
            'form' => $form,
            'es_nuevo' => null === $candidato->getId(),
            'cargo' => $this->cargos->count([]) > 1 ? $candidato->getVotacion() : null,
        ]);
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
