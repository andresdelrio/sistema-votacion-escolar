<?php

namespace App\Service;

use App\Entity\Cambio;
use App\Entity\Usuario;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Historial de lo que se cambia en el panel: quién, qué y cuándo.
 *
 * Los cambios de la elección, los candidatos y las cuentas los anota solo HistorialListener. No registrar
 * aquí nada sobre quién vota o es habilitado: la hora daría pistas sobre el voto.
 */
class HistorialService
{
    public const POR_PAGINA = 50;

    private bool $enPausa = false;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TokenStorageInterface $sesion,
    ) {
    }

    /**
     * Prepara la anotación. Quien llama guarda, para que el cambio y su anotación queden juntos o no quede ninguno.
     *
     * @param list<array{dato: string, antes: ?string, despues: ?string}> $cambios
     */
    public function registrar(string $tema, string $accion, ?string $sobre = null, array $cambios = []): Cambio
    {
        $usuario = $this->sesion->getToken()?->getUser();
        $cambio = new Cambio(
            $tema,
            $accion,
            $sobre,
            $cambios,
            $usuario instanceof Usuario ? (string) $usuario->getNombre() : 'Consola del servidor',
            $usuario instanceof Usuario ? $usuario->getEmail() : null,
        );
        $this->em->persist($cambio);

        return $cambio;
    }

    /** @return array{dato: string, antes: ?string, despues: ?string} */
    public static function dato(string $dato, ?string $antes = null, ?string $despues = null): array
    {
        return ['dato' => $dato, 'antes' => $antes, 'despues' => $despues];
    }

    /** Para operaciones grandes que dejan una sola anotación propia, y no una por cada dato que tocan. */
    public function sinAnotarCadaDato(callable $operacion): mixed
    {
        $this->enPausa = true;
        try {
            return $operacion();
        } finally {
            $this->enPausa = false;
        }
    }

    public function estaEnPausa(): bool
    {
        return $this->enPausa;
    }

    /** Si se borra la lista de estudiantes, el historial tampoco conserva sus nombres ni sus grupos. */
    public function olvidarEstudiantes(): void
    {
        $this->em->createQuery('UPDATE '.Cambio::class." c SET c.sobre = NULL, c.cambios = :vacio WHERE c.tema = 'estudiantes' AND c.sobre IS NOT NULL")
            ->setParameter('vacio', [], 'json')
            ->execute();
    }

    /** @return array{cambios: list<Cambio>, pagina: int, paginas: int} Del más reciente al más antiguo. */
    public function pagina(int $pagina, ?string $tema = null): array
    {
        $filtro = $tema ? ['tema' => $tema] : [];
        $cambios = $this->em->getRepository(Cambio::class);
        $paginas = max(1, (int) ceil($cambios->count($filtro) / self::POR_PAGINA));
        $pagina = min(max(1, $pagina), $paginas);

        return [
            'cambios' => $cambios->findBy($filtro, ['id' => 'DESC'], self::POR_PAGINA, ($pagina - 1) * self::POR_PAGINA),
            'pagina' => $pagina,
            'paginas' => $paginas,
        ];
    }
}
