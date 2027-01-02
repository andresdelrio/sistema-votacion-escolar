<?php

namespace App\Service;

use App\Entity\Candidato;
use App\Entity\Estudiante;
use App\Entity\Simulacro;
use App\Entity\SufraganteSimulacro;
use App\Entity\VotoSimulacro;
use App\Service\Estudiante\PrepararDatosEstudianteService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Simulacro de la votación, con tablas y candidatos propios.
 *
 * Aquí no se usan Voto, Sufragante ni los candidatos reales: la práctica no puede alterar la elección.
 * De la jornada solo se copian los cargos, al iniciar.
 */
class SimulacroService
{
    private const DURACION = '+8 hours';
    private const TARJETAS = 10;

    /** Opciones de cada tarjetón. No se puede cambiar con votos guardados: de aquí sale el cargo de cada uno. */
    private const OPCIONES = 4;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AbrirVotacionService $votacion,
        private readonly EleccionActual $eleccion,
        private readonly CodigoVotacionService $codigos,
        private readonly TarjetonService $tarjeton,
    ) {
    }

    public function actual(): ?Simulacro
    {
        return $this->em->getRepository(Simulacro::class)->findOneBy([]);
    }

    /** Nunca coincide con la jornada real: al iniciar la votación, el simulacro queda cerrado. */
    public function estaActivo(): bool
    {
        return !$this->votacion->haIniciado() && $this->actual()?->getFin() > new \DateTimeImmutable();
    }

    /** Razón por la que no se puede iniciar, o null si se puede. */
    public function impedimento(): ?string
    {
        return match (true) {
            $this->votacion->haIniciado() => 'El simulacro solo se puede hacer antes de la jornada. Revisa la fecha de inicio en Elección.',
            !$this->codigos->estaConfigurado() => 'Falta definir CLAVE_CODIGOS_VOTO en el servidor.',
            default => null,
        };
    }

    /** Borra la práctica anterior y empieza en cero, con los cargos que hay en este momento. */
    public function iniciar(): Simulacro
    {
        $this->borrar();
        $cargos = array_map(static fn (array $tarjeton) => ['id' => $tarjeton['id'], 'nombre' => $tarjeton['nombre']], $this->tarjeton->tarjetones());
        $simulacro = new Simulacro(min(new \DateTimeImmutable(self::DURACION), $this->eleccion->inicio()), $cargos ?: Simulacro::CARGO_UNICO);
        $this->em->persist($simulacro);
        $this->em->flush();

        return $simulacro;
    }

    public function terminar(): void
    {
        if ($this->estaActivo()) {
            $this->actual()->terminar(new \DateTimeImmutable());
            $this->em->flush();
        }
    }

    public function borrar(): void
    {
        $this->em->wrapInTransaction($this->vaciar(...));
        $this->em->clear();
    }

    /** También se vacía al preparar otra elección, dentro de la transacción de quien lanza el evento. */
    #[AsEventListener(event: 'eleccion.preparar')]
    public function vaciar(): void
    {
        foreach ([VotoSimulacro::class, SufraganteSimulacro::class, Simulacro::class] as $entidad) {
            $this->em->createQuery('DELETE FROM '.$entidad.' e')->execute();
        }
    }

    /**
     * Uno por cargo, según los que había al iniciar. Los candidatos son ficticios a propósito:
     * con los reales, el simulacro sería una encuesta antes de la elección.
     *
     * @return list<array{id: int, nombre: string, candidatos: list<CandidatoDePractica>}>
     */
    public function tarjetones(): array
    {
        $tarjetones = [];
        foreach ($this->actual()?->getCargos() ?? [] as $posicion => $cargo) {
            $base = $posicion * self::OPCIONES;
            $tarjetones[] = $cargo + ['candidatos' => [
                new CandidatoDePractica($base + 1, 'Candidato de práctica 1', 1),
                new CandidatoDePractica($base + 2, 'Candidato de práctica 2', 2),
                new CandidatoDePractica($base + 3, 'Candidato de práctica 3', 3),
                new CandidatoDePractica($base + 4, 'Voto en blanco'),
            ]];
        }

        return $tarjetones;
    }

    /** @return list<array{documento: string, codigo: string, contenido: string}> */
    public function tarjetasDePrueba(): array
    {
        return array_map(function (int $numero): array {
            $persona = $this->personaDePrueba('PRUEBA'.$numero);

            return [
                'documento' => $persona->getDocumento(),
                'codigo' => $this->codigos->codigo($persona),
                'contenido' => $this->codigos->contenidoQr($persona),
            ];
        }, range(1, self::TARJETAS));
    }

    /** Acepta las tarjetas de prueba y las de los estudiantes. Devuelve el documento, o null si no es válida. */
    public function identificar(string $documento, string $codigo): ?string
    {
        $documento = PrepararDatosEstudianteService::normalizarDocumento($documento);
        $persona = $this->personaDePrueba($documento)
            ?? $this->em->getRepository(Estudiante::class)->findOneBy(['documento' => $documento]);

        return $persona && $this->codigos->esValido($persona, $codigo) ? $persona->getDocumento() : null;
    }

    public function yaVoto(string $documento): bool
    {
        return null !== $this->em->getRepository(SufraganteSimulacro::class)->findOneBy(['documento' => $documento]);
    }

    /**
     * Guarda un voto por cargo y la tarjeta en una sola transacción. Devuelve false, sin guardar nada, si ya había votado.
     *
     * @param array<int, Candidato> $elegidos La opción de cada cargo, como la da TarjetonService::leer()
     */
    public function votar(string $documento, array $elegidos): bool
    {
        try {
            foreach ($elegidos as $candidato) {
                $this->em->persist(new VotoSimulacro($candidato->getId()));
            }
            $this->em->persist(new SufraganteSimulacro($documento));
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /** Tarjetas que ya votaron. Cada cargo debe tener esa misma cantidad de votos. */
    public function participantes(): int
    {
        return $this->em->getRepository(SufraganteSimulacro::class)->count([]);
    }

    /** @return array<int, int> votos por opción */
    public function conteo(): array
    {
        $filas = $this->em->createQuery('SELECT v.opcion AS opcion, COUNT(v.id) AS votos FROM '.VotoSimulacro::class.' v GROUP BY v.opcion')->getArrayResult();

        return array_column($filas, 'votos', 'opcion');
    }

    private function personaDePrueba(string $documento): ?Estudiante
    {
        return preg_match('/^PRUEBA(\d{1,2})$/i', $documento, $partes) && $partes[1] >= 1 && $partes[1] <= self::TARJETAS
            ? (new Estudiante())->setNombre('Persona de prueba')->setDocumento('PRUEBA'.(int) $partes[1])
            : null;
    }
}
