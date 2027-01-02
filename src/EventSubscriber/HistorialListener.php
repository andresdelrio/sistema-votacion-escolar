<?php

namespace App\EventSubscriber;

use App\Entity\Cambio;
use App\Entity\Candidato;
use App\Entity\Eleccion;
use App\Entity\Usuario;
use App\Entity\Votacion;
use App\Service\HistorialService;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\DependencyInjection\Attribute\Lazy;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Anota en el historial todo cambio de la elección, los cargos, los candidatos y las cuentas, en la misma transacción.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class HistorialListener
{
    /** Nombre visible de cada dato. Uno que no esté aquí no se anota. */
    private const DATOS = [
        Eleccion::class => [
            'institucion' => 'Institución',
            'nombre' => 'Nombre',
            'anio' => 'Año',
            'inicio' => 'Inicio de la votación',
            'fin' => 'Cierre de la votación',
            'propuestasPublicadas' => 'Página de propuestas publicada',
            'exigeMesa' => 'Mesa de jurados obligatoria',
        ],
        Votacion::class => [
            'nombre' => 'Nombre',
            'publicada' => 'Resultados publicados',
        ],
        Candidato::class => [
            'nombre' => 'Nombre',
            'votacion' => 'Cargo',
            'numero' => 'Número',
            'documento' => 'Documento',
            'eslogan' => 'Eslogan',
            'imagen' => 'Foto',
            'propuestas' => 'Propuestas',
        ],
        Usuario::class => [
            'nombre' => 'Nombre',
            'email' => 'Correo',
            'roles' => 'Rol',
            'estado' => 'Cuenta activa',
            'password' => 'Contraseña',
        ],
    ];

    /** De estos solo consta que cambiaron, nunca su valor. */
    private const RESERVADOS = ['documento', 'imagen', 'password'];

    private const LARGO_MAXIMO = 300;

    public function __construct(
        #[Lazy] private readonly HistorialService $historial,
        private readonly RequestStack $peticiones,
    ) {
    }

    public function onFlush(OnFlushEventArgs $evento): void
    {
        if ($this->historial->estaEnPausa()) {
            return;
        }

        $em = $evento->getObjectManager();
        $uow = $em->getUnitOfWork();
        $anotaciones = [];
        $variosCargos = $this->hayVariosCargos($em);
        foreach ($uow->getScheduledEntityInsertions() as $entidad) {
            $anotaciones[] = match (true) {
                $entidad instanceof Eleccion => ['eleccion', 'Guardó los datos de la elección', null, $this->cambios($entidad, $uow->getEntityChangeSet($entidad))],
                $entidad instanceof Candidato => ['candidatos', 'Agregó un candidato', $entidad->getNombre(), $this->cambios($entidad, $uow->getEntityChangeSet($entidad), true, $variosCargos)],
                // El primero lo crea la instalación.
                $entidad instanceof Votacion && $variosCargos => ['candidatos', 'Creó un cargo', $entidad->getNombre(), []],
                $entidad instanceof Usuario => ['cuentas', 'Creó una cuenta', $entidad->getNombre(), $this->cambios($entidad, $uow->getEntityChangeSet($entidad), true)],
                default => null,
            };
        }
        foreach ($uow->getScheduledEntityUpdates() as $entidad) {
            if (!$entidad instanceof Eleccion && !$entidad instanceof Votacion && !$entidad instanceof Candidato && !$entidad instanceof Usuario) {
                continue;
            }
            $cambios = $this->cambios($entidad, $uow->getEntityChangeSet($entidad), variosCargos: $variosCargos);
            if (!$cambios || $this->esRenovacionDeClave($cambios)) {
                continue;
            }
            $anotaciones[] = match (true) {
                $entidad instanceof Eleccion => ['eleccion', 'Cambió los datos de la elección', null, $cambios],
                // La publicación va con los datos de la elección; el nombre, con los candidatos.
                $entidad instanceof Votacion && isset($uow->getEntityChangeSet($entidad)['publicada']) => ['eleccion', 'Cambió los datos de la elección', $variosCargos ? $entidad->getNombre() : null, $cambios],
                $entidad instanceof Votacion => ['candidatos', 'Cambió un cargo', $entidad->getNombre(), $cambios],
                $entidad instanceof Candidato => ['candidatos', 'Cambió un candidato', $entidad->getNombre(), $cambios],
                $entidad instanceof Usuario => ['cuentas', 'Cambió una cuenta', $entidad->getNombre(), $cambios],
            };
        }
        foreach ($uow->getScheduledEntityDeletions() as $entidad) {
            if ($entidad instanceof Candidato) {
                $anotaciones[] = ['candidatos', 'Eliminó un candidato', $entidad->getNombre(), $variosCargos ? [HistorialService::dato('Cargo', $entidad->getVotacion()->getNombre())] : []];
            } elseif ($entidad instanceof Votacion) {
                $anotaciones[] = ['candidatos', 'Eliminó un cargo', $entidad->getNombre(), []];
            }
        }

        foreach (array_filter($anotaciones) as $anotacion) {
            $uow->computeChangeSet($em->getClassMetadata(Cambio::class), $this->historial->registrar(...$anotacion));
        }
    }

    /** Con uno solo, su nombre no aporta nada a la anotación. */
    private function hayVariosCargos(EntityManagerInterface $em): bool
    {
        $nuevos = array_filter($em->getUnitOfWork()->getScheduledEntityInsertions(), static fn (object $e) => $e instanceof Votacion);

        return \count($nuevos) + $em->getRepository(Votacion::class)->count([]) > 1;
    }

    /**
     * @param array<string, array{mixed, mixed}> $conjunto
     *
     * @return list<array{dato: string, antes: ?string, despues: ?string}>
     */
    private function cambios(object $entidad, array $conjunto, bool $esNuevo = false, bool $variosCargos = false): array
    {
        $cambios = [];
        foreach (self::DATOS[$entidad::class] ?? [] as $campo => $nombre) {
            // El nombre de una cuenta o un candidato nuevo ya va en el título de la anotación.
            if (!isset($conjunto[$campo]) || ($esNuevo && 'nombre' === $campo) || ('votacion' === $campo && !$variosCargos)) {
                continue;
            }
            if (\in_array($campo, self::RESERVADOS, true)) {
                // En una cuenta o un candidato nuevo no hay nada que avisar.
                if (!$esNuevo) {
                    $cambios[] = HistorialService::dato($nombre);
                }
                continue;
            }
            [$antes, $despues] = array_map($this->texto(...), $conjunto[$campo]);
            // Un formulario crea otra fecha u otro texto vacío aunque el dato sea el mismo.
            if ($antes !== $despues && !(null === $antes && 'No' === $despues)) {
                $cambios[] = HistorialService::dato($nombre, $antes, $despues);
            }
        }

        return $cambios;
    }

    private function texto(mixed $valor): ?string
    {
        $texto = match (true) {
            null === $valor, '' === $valor => null,
            \is_bool($valor) => $valor ? 'Sí' : 'No',
            $valor instanceof Votacion => $valor->getNombre(),
            // Las fechas de la elección ya están en hora de Colombia.
            $valor instanceof \DateTimeInterface => $valor->format('d/m/Y H:i'),
            \is_array($valor) => implode(', ', array_map(static fn (string $rol) => array_search($rol, Usuario::ROLES, true) ?: $rol, $valor)) ?: null,
            default => (string) $valor,
        };

        return null !== $texto && mb_strlen($texto) > self::LARGO_MAXIMO ? mb_substr($texto, 0, self::LARGO_MAXIMO - 1).'…' : $texto;
    }

    /** Al ingresar, Symfony puede volver a cifrar la misma contraseña con un método más nuevo. Nadie la cambió. */
    private function esRenovacionDeClave(array $cambios): bool
    {
        return 'app_login' === $this->peticiones->getCurrentRequest()?->attributes->get('_route')
            && ['Contraseña'] === array_column($cambios, 'dato');
    }
}
