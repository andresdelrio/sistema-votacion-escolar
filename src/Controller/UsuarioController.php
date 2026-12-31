<?php

namespace App\Controller;

use App\Entity\Usuario;
use App\Form\UsuarioType;
use App\Repository\UsuarioRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/usuarios')]
class UsuarioController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    #[Route('', name: 'app_usuarios', methods: ['GET'])]
    public function index(UsuarioRepository $usuarios): Response
    {
        return $this->render('usuario/index.html.twig', ['usuarios' => $usuarios->findBy([], ['nombre' => 'ASC'])]);
    }

    #[Route('/nuevo', name: 'app_usuario_nuevo', methods: ['GET', 'POST'])]
    public function nuevo(Request $request): Response
    {
        return $this->editarUsuario($request, (new Usuario())->setEstado(true));
    }

    #[Route('/{id<\d+>}/editar', name: 'app_usuario_editar', methods: ['GET', 'POST'])]
    public function editar(Request $request, #[MapEntity(id: 'id')] Usuario $usuario): Response
    {
        return $this->editarUsuario($request, $usuario);
    }

    private function editarUsuario(Request $request, Usuario $usuario): Response
    {
        $form = $this->createForm(UsuarioType::class, $usuario, [
            'es_nuevo' => null === $usuario->getId(),
            // Nadie se quita a sí mismo el acceso: así siempre queda un administrador.
            'es_propia' => $usuario === $this->getUser(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($contrasena = $form->get('contrasena')->getData()) {
                $usuario->setPassword($this->hasher->hashPassword($usuario, $contrasena));
            }
            $this->em->persist($usuario);
            $this->em->flush();
            $this->addFlash('success', sprintf('Se guardó la cuenta de %s.', $usuario->getNombre()));

            return $this->redirectToRoute('app_usuarios');
        }

        if ($form->isSubmitted() && null !== $usuario->getId()) {
            // El formulario escribió datos inválidos en el usuario; si es la cuenta propia, cerrarían la sesión.
            $this->em->refresh($usuario);
        }

        return $this->render('usuario/formulario.html.twig', ['form' => $form, 'es_nuevo' => null === $usuario->getId()]);
    }
}
