<?php

namespace App\Service;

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
 * Aquí no se usan Voto, Sufragante ni Candidato: la práctica no puede alterar la elección real.
 */
class SimulacroService
{
    private const DURACION = '+8 hours';
    private const TARJETAS = 10;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AbrirVotacionService $votacion,
        private readonly EleccionActual $eleccion,
        private readonly CodigoVotacionService $codigos,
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

    /** Borra la práctica anterior y empieza en cero. */
    public function iniciar(): Simulacro
    {
        $this->borrar();
        $simulacro = new Simulacro(min(new \DateTimeImmutable(self::DURACION), $this->eleccion->inicio()));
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
     * Ficticios a propósito: con los reales, el simulacro sería una encuesta antes de la elección.
     *
     * @return list<CandidatoDePractica>
     */
    public function candidatos(): array
    {
        return [
            new CandidatoDePractica(1, 'Candidato de práctica 1'),
            new CandidatoDePractica(2, 'Candidato de práctica 2'),
            new CandidatoDePractica(3, 'Candidato de práctica 3'),
            new CandidatoDePractica(4, 'Voto en blanco', true),
        ];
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

    /** Devuelve false si esa tarjeta ya había votado. */
    public function votar(string $documento, int $opcion): bool
    {
        try {
            $this->em->persist(new VotoSimulacro($opcion));
            $this->em->persist(new SufraganteSimulacro($documento));
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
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
