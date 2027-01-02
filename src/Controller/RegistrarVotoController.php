<?php

namespace App\Controller;

use App\Entity\Estudiante;
use App\Entity\Sufragante;
use App\Entity\Voto;
use App\Repository\CandidatoRepository;
use App\Service\AbrirVotacionService;
use App\Service\MesaService;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class RegistrarVotoController extends AbstractController
{
    #[Route('/registrarvoto', name: 'app_registrar_voto', methods: ['POST'])]
    public function index(
        Request $request,
        CandidatoRepository $candidatoRepository,
        EntityManagerInterface $em,
        AbrirVotacionService $votacion,
        MesaService $mesa,
    ): Response {
        $sesion = $request->getSession();

        $ingreso = $request->request->getString('ingreso');

        // Recargar la página o enviar dos veces no debe parecer un voto perdido.
        if ('' !== $ingreso && $sesion->get('voto_registrado') === $ingreso) {
            return $this->confirmar('Tu voto ya quedó registrado. Gracias por participar', registrado: true);
        }

        // El horario se revisa aquí y no solo al ingresar: el tarjetón pudo abrirse antes del cierre.
        if (!$votacion->estaAbierta()) {
            $sesion->remove('estudiante');
            $sesion->remove('ingreso');

            return $this->confirmar('La votación no está abierta. Tu voto no se registró');
        }

        // Este tarjetón es de otro ingreso: el voto quedaría a nombre de quien ingresó después.
        if ('' === $ingreso || $sesion->get('ingreso') !== $ingreso) {
            return $this->confirmar('No se ha registrado el voto, por favor ingresa nuevamente');
        }

        $idEstudiante = $sesion->get('estudiante');
        $estudiante = $idEstudiante ? $em->find(Estudiante::class, $idEstudiante) : null;
        if (!$estudiante || !$this->isCsrfTokenValid('registrar_voto', $request->request->getString('_token'))) {
            return $this->confirmar('No se ha registrado el voto, por favor ingresa nuevamente');
        }

        $eleccion = $request->request->getString('vote');
        $candidato = ctype_digit($eleccion) ? $candidatoRepository->find((int) $eleccion) : null;
        if (!$candidato) {
            return $this->confirmar('No se ha registrado el voto, por favor intenta nuevamente');
        }

        $sesion->remove('estudiante');
        $sesion->remove('ingreso');

        // El jurado pudo anular la habilitación con el tarjetón ya abierto.
        if (!$mesa->puedeVotar($estudiante)) {
            return $this->confirmar('No se ha registrado el voto. Pasa por la mesa de jurados para que te habiliten');
        }

        // El voto y el sufragante se guardan en la misma transacción. Si el estudiante ya votó,
        // el índice único de Sufragante la rechaza completa y no queda ningún voto de más.
        try {
            $em->persist((new Voto())->setCandidato($candidato));
            $em->persist((new Sufragante())->setEstudiante($estudiante));
            $em->flush();
        } catch (UniqueConstraintViolationException) {
            return $this->confirmar('Ya habías votado. Solo cuenta tu primer voto');
        } catch (ForeignKeyConstraintViolationException) {
            // El administrador lo retiró de la lista en este mismo instante.
            return $this->confirmar('No se ha registrado el voto, por favor ingresa nuevamente');
        }

        $sesion->set('voto_registrado', $ingreso);

        return $this->confirmar('Tu voto ha sido registrado. Gracias por participar', registrado: true);
    }

    private function confirmar(string $mensaje, bool $registrado = false): Response
    {
        return $this->render('confirmacion/confirmacion.html.twig', ['confirmacion' => $mensaje, 'registrado' => $registrado]);
    }
}
