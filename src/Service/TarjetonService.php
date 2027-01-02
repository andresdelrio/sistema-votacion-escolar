<?php

namespace App\Service;

use App\Entity\Candidato;
use App\Entity\Estudiante;
use App\Entity\Sufragante;
use App\Entity\Voto;
use App\Repository\CandidatoRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Tarjetones de la jornada, uno por cargo, y el registro de todos los votos de una persona a la vez.
 *
 * Las elecciones parciales nunca llegan al servidor: unirían al estudiante ingresado con sus votos.
 *
 * @phpstan-type Tarjeton array{id: int, nombre: string, candidatos: list<Candidato>}
 */
class TarjetonService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CandidatoRepository $candidatos,
    ) {
    }

    /**
     * Un cargo sin opciones no sale: nadie podría completar su voto.
     *
     * @return list<Tarjeton>
     */
    public function tarjetones(): array
    {
        $tarjetones = [];
        foreach ($this->candidatos->enOrdenDeTarjeton() as $candidato) {
            $cargo = $candidato->getVotacion();
            $tarjetones[$cargo->getId()] ??= ['id' => $cargo->getId(), 'nombre' => $cargo->getNombre(), 'candidatos' => []];
            $tarjetones[$cargo->getId()]['candidatos'][] = $candidato;
        }

        return array_values($tarjetones);
    }

    /**
     * Lee el campo «votos[id del cargo]». Exige una opción válida en cada tarjetón, ni más ni menos.
     *
     * @param list<Tarjeton>   $tarjetones
     * @param array<mixed>     $votos
     *
     * @return array<int, Candidato>|null La opción elegida por cargo, o null si el envío no está completo
     */
    public function leer(array $tarjetones, array $votos): ?array
    {
        if (!$tarjetones || \count($votos) !== \count($tarjetones)) {
            return null;
        }

        $elegidos = [];
        foreach ($tarjetones as $tarjeton) {
            $voto = $votos[$tarjeton['id']] ?? null;
            foreach ($tarjeton['candidatos'] as $candidato) {
                if ((string) $candidato->getId() === $voto) {
                    $elegidos[$tarjeton['id']] = $candidato;
                }
            }
            if (!isset($elegidos[$tarjeton['id']])) {
                return null;
            }
        }

        return $elegidos;
    }

    /**
     * Guarda todos los votos y al sufragante en una sola transacción. Si el estudiante ya votó,
     * el índice único de Sufragante la rechaza completa y no queda ningún voto de más.
     *
     * @param array<int, Candidato> $elegidos
     *
     * @throws \Doctrine\DBAL\Exception\UniqueConstraintViolationException     si ya había votado
     * @throws \Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException si lo retiraron de la lista
     */
    public function registrar(Estudiante $estudiante, array $elegidos): void
    {
        foreach ($elegidos as $candidato) {
            $this->em->persist((new Voto())->setCandidato($candidato));
        }
        $this->em->persist((new Sufragante())->setEstudiante($estudiante));
        $this->em->flush();
    }
}
