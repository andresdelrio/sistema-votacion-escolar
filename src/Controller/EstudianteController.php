<?php

namespace App\Controller;

use App\Form\SubirArchivoType;
use App\Service\AbrirVotacionService;
use App\Service\ArchivoIlegibleException;
use App\Service\Estudiante\PrepararDatosEstudianteService;
use App\Service\Estudiante\RegistrarEstudianteService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class EstudianteController extends AbstractController
{
    /** Datos revisados que esperan la confirmación del administrador. */
    private const PENDIENTES = 'carga_estudiantes';

    #[Route('/registrar_estudiantes', name: 'app_registrar_estudiantes', methods: ['GET', 'POST'])]
    public function registrar_estudiantes(Request $request, RegistrarEstudianteService $registrarService, AbrirVotacionService $votacion): Response
    {
        // Cambiar el censo después del cierre alteraría la participación de una elección terminada.
        if ($votacion->horarioBloqueado()) {
            return $this->render('estudiante/registro_estudiantes.html.twig', ['form' => null]);
        }

        $form = $this->createForm(SubirArchivoType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $revision = $registrarService->revisar($form->get('file')->getData());
                $request->getSession()->set(self::PENDIENTES, $revision['estudiantes']);

                return $this->render('estudiante/revision_estudiantes.html.twig', [
                    'revision' => $revision,
                    'token_id' => $this->tokenId($revision['estudiantes']),
                ]);
            } catch (ArchivoIlegibleException $e) {
                $form->get('file')->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('estudiante/registro_estudiantes.html.twig', [
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/registrar_estudiantes/confirmar', name: 'app_confirmar_estudiantes', methods: ['POST'])]
    public function confirmar(Request $request, RegistrarEstudianteService $registrarService, AbrirVotacionService $votacion): Response
    {
        // La revisión pudo hacerse antes del cierre.
        if ($votacion->horarioBloqueado()) {
            $request->getSession()->remove(self::PENDIENTES);

            return $this->redirectToRoute('app_registrar_estudiantes');
        }

        $estudiantes = $request->getSession()->get(self::PENDIENTES);

        if (!$estudiantes || !$this->isCsrfTokenValid($this->tokenId($estudiantes), $request->request->getString('_token'))) {
            $this->addFlash('danger', 'Esa revisión ya no está vigente. Sube el archivo de nuevo.');

            return $this->redirectToRoute('app_registrar_estudiantes');
        }

        $resultado = $registrarService->guardar($estudiantes);
        $request->getSession()->remove(self::PENDIENTES);
        $this->addFlash('success', sprintf(
            'Carga terminada. Estudiantes nuevos: %d. Estudiantes actualizados: %d.',
            $resultado['nuevos'],
            $resultado['actualizados'],
        ));

        return $this->redirectToRoute('app_registrar_estudiantes');
    }

    /** Ata la confirmación a los datos mostrados: si se subió otro archivo después, no sirve. */
    private function tokenId(array $estudiantes): string
    {
        return 'confirmar_estudiantes_'.hash('sha256', serialize($estudiantes));
    }

    #[Route('/registrar_estudiantes/plantilla', name: 'app_plantilla_estudiantes', methods: ['GET'])]
    public function plantilla(): Response
    {
        // El BOM hace que Excel muestre bien las tildes.
        $contenido = "\xEF\xBB\xBF".implode(';', PrepararDatosEstudianteService::COLUMNAS)."\r\n"
            ."Principal;6;6-A;Nombre de Ejemplo;1000000001\r\n";

        return new Response($contenido, Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="plantilla-estudiantes.csv"',
        ]);
    }
}
