<?php

namespace App\Controller;

use App\Entity\Estudiante;
use App\Form\InscribirEstudianteType;
use App\Form\SubirArchivoType;
use App\Repository\EstudianteRepository;
use App\Service\AbrirVotacionService;
use App\Service\ArchivoIlegibleException;
use App\Service\Estudiante\DBEstudianteService;
use App\Service\Estudiante\PrepararDatosEstudianteService;
use App\Service\Estudiante\RegistrarEstudianteService;
use App\Service\MesaService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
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

    #[Route('/registrar_estudiantes/nuevo', name: 'app_inscribir_estudiante', methods: ['GET', 'POST'])]
    public function inscribir(Request $request, DBEstudianteService $estudiantes, EstudianteRepository $repositorio, AbrirVotacionService $votacion): Response
    {
        if ($votacion->horarioBloqueado()) {
            return $this->render('estudiante/inscribir_estudiante.html.twig', ['form' => null]);
        }

        $grupos = $estudiantes->grupos();
        $form = $this->createForm(InscribirEstudianteType::class, null, ['grupos' => array_keys($grupos)]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $datos = $form->getData();
            // A diferencia de la carga por archivo, aquí nunca se modifica a alguien ya inscrito.
            $inscrito = $estudiantes->buscar($datos['documento']);
            if ($inscrito) {
                $form->get('documento')->addError($this->documentoRepetido($inscrito));
            } else {
                $grupo = $grupos[$datos['grupo'] ?? '']
                    ?? $estudiantes->ubicar($datos['sede_nueva'], $datos['grado_nuevo'], $datos['grupo_nuevo']);
                $estudiantes->guardar([$grupo + ['nombre' => $datos['nombre'], 'documento' => $datos['documento']]]);
                $this->addFlash('success', sprintf(
                    '%s quedó en %s / %s / %s.',
                    $datos['nombre'],
                    $grupo['sede'],
                    $grupo['grado'],
                    $grupo['grupo'],
                ));
                $this->addFlash('inscrito', $repositorio->findOneBy(['documento' => $datos['documento']])->getId());

                return $this->redirectToRoute('app_inscribir_estudiante');
            }
        }

        return $this->render('estudiante/inscribir_estudiante.html.twig', [
            'form' => $form,
            'sedes' => array_unique(array_column($grupos, 'sede')),
            'grados' => array_unique(array_column($grupos, 'grado')),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /** La búsqueda va por POST para que los documentos no queden en los registros del servidor ni en el historial. */
    #[Route('/registrar_estudiantes/buscar', name: 'app_buscar_estudiante', methods: ['GET', 'POST'])]
    public function buscar(Request $request, MesaService $mesa): Response
    {
        $buscado = trim($request->request->getString('buscar'));

        return $this->render('estudiante/buscar_estudiante.html.twig', [
            'buscado' => $buscado,
            'resultados' => '' === $buscado ? [] : $mesa->buscar($buscado),
        ]);
    }

    #[Route('/registrar_estudiantes/{id<\d+>}', name: 'app_corregir_estudiante', methods: ['GET', 'POST'])]
    public function corregir(Request $request, #[MapEntity(id: 'id')] Estudiante $estudiante, DBEstudianteService $estudiantes, AbrirVotacionService $votacion): Response
    {
        $actual = $estudiantes->describir($estudiante);
        if ($votacion->horarioBloqueado()) {
            return $this->render('estudiante/corregir_estudiante.html.twig', ['form' => null, 'actual' => $actual]);
        }

        $yaVoto = $estudiantes->yaVoto($estudiante);
        $grupos = $estudiantes->grupos();
        $grupoActual = $actual['sede'].' / '.$actual['grado'].' / '.$actual['grupo'];
        $form = $this->createForm(InscribirEstudianteType::class, [
            'nombre' => $actual['nombre'],
            'documento' => $actual['documento'],
            'grupo' => $grupoActual,
        ], [
            'grupos' => array_keys($grupos),
            'grupo_actual' => $grupoActual,
            // Con otro documento, quien ya votó podría inscribirse y votar otra vez.
            'documento_fijo' => $yaVoto,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $datos = $form->getData();
            $documento = PrepararDatosEstudianteService::normalizarDocumento($datos['documento']);
            $otro = $estudiantes->buscarOtro($estudiante, $documento);
            if ($otro) {
                $form->get('documento')->addError($this->documentoRepetido($otro));
            } else {
                $grupo = '' !== $datos['sede_nueva']
                    ? $estudiantes->ubicar($datos['sede_nueva'], $datos['grado_nuevo'], $datos['grupo_nuevo'])
                    : $grupos[$datos['grupo']];
                $estudiantes->corregir($estudiante, $grupo + ['nombre' => $datos['nombre'], 'documento' => $documento]);
                $this->addFlash('success', 'Los cambios de '.$datos['nombre'].' quedaron guardados.');
                if ($documento !== $actual['documento'] && !$yaVoto) {
                    $this->addFlash('danger', 'Cambió el documento, así que la tarjeta anterior ya no sirve. Imprime la nueva.');
                }

                return $this->redirectToRoute('app_corregir_estudiante', ['id' => $estudiante->getId()]);
            }
        }

        return $this->render('estudiante/corregir_estudiante.html.twig', [
            'form' => $form,
            'actual' => $actual,
            'id' => $estudiante->getId(),
            'ya_voto' => $yaVoto,
            'abierta' => $votacion->estaAbierta(),
            'sedes' => array_unique(array_column($grupos, 'sede')),
            'grados' => array_unique(array_column($grupos, 'grado')),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/registrar_estudiantes/{id<\d+>}/retirar', name: 'app_retirar_estudiante', methods: ['POST'])]
    public function retirar(Request $request, #[MapEntity(id: 'id')] Estudiante $estudiante, DBEstudianteService $estudiantes, AbrirVotacionService $votacion): Response
    {
        $id = $estudiante->getId();
        $nombre = $estudiante->getNombre();

        if ($votacion->horarioBloqueado()) {
            return $this->redirectToRoute('app_corregir_estudiante', ['id' => $id]);
        }
        if (!$this->isCsrfTokenValid('retirar_estudiante_'.$id, $request->request->getString('_token'))) {
            $this->addFlash('danger', 'La página venció. Inténtalo de nuevo.');

            return $this->redirectToRoute('app_corregir_estudiante', ['id' => $id]);
        }
        if (!$estudiantes->retirar($estudiante)) {
            $this->addFlash('danger', sprintf('%s ya votó. No se puede retirar.', $nombre));

            return $this->redirectToRoute('app_corregir_estudiante', ['id' => $id]);
        }

        $this->addFlash('success', sprintf('%s quedó fuera de la lista y su tarjeta ya no sirve.', $nombre));

        return $this->redirectToRoute('app_registrar_estudiantes');
    }

    /** @param array<string, string> $inscrito */
    private function documentoRepetido(array $inscrito): FormError
    {
        return new FormError(sprintf(
            'Ese documento ya está inscrito: %s, %s / %s / %s.',
            $inscrito['nombre'],
            $inscrito['sede'],
            $inscrito['grado'],
            $inscrito['grupo'],
        ));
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
