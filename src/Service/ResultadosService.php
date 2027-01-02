<?php

namespace App\Service;

use App\Entity\Candidato;
use App\Entity\Estudiante;
use App\Entity\Sufragante;
use App\Entity\Votacion;
use App\Entity\Voto;
use App\Repository\CandidatoRepository;
use App\Repository\VotacionRepository;
use Doctrine\ORM\EntityManagerInterface;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Conteo de votos de cada cargo y su publicación. Solo se debe mostrar con la votación cerrada.
 *
 * @phpstan-type ResultadosDeCargo array{cargo: Votacion, candidatos: list<Candidato>, votos: array<int, int>, total_votos: int, primeros: list<Candidato>, publicada: ?\DateTimeImmutable}
 */
class ResultadosService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CandidatoRepository $candidatos,
        private readonly VotacionRepository $cargos,
        private readonly AbrirVotacionService $votacion,
        private readonly EleccionActual $eleccion,
    ) {
    }

    /**
     * Un cargo sin opciones no sale en el tarjetón ni aquí. Siempre hay al menos un elemento.
     *
     * La regla para empates y triunfo del voto en blanco es del colegio: «primeros» solo dice quién tiene más votos.
     *
     * @return array{cargos: non-empty-list<ResultadosDeCargo>, sufragantes: int, potencial_sufragantes: int}
     */
    public function conteo(): array
    {
        $filas = $this->em->createQuery('SELECT IDENTITY(v.candidato) AS candidato, COUNT(v.id) AS votos FROM '.Voto::class.' v GROUP BY v.candidato')->getArrayResult();
        $conteo = array_map(intval(...), array_column($filas, 'votos', 'candidato'));

        $porCargo = [];
        foreach ($this->candidatos->enOrdenDeTarjeton() as $candidato) {
            $porCargo[$candidato->getVotacion()->getId()][] = $candidato;
        }

        $cargos = [];
        foreach ($porCargo ?: [[]] as $candidatos) {
            $votos = [];
            foreach ($candidatos as $candidato) {
                $votos[$candidato->getId()] = $conteo[$candidato->getId()] ?? 0;
            }
            $mayor = $votos ? max($votos) : 0;
            $total = array_sum($votos);
            $cargo = $candidatos ? $candidatos[0]->getVotacion() : $this->cargos->principal();
            $cargos[] = [
                'cargo' => $cargo,
                'candidatos' => $candidatos,
                'votos' => $votos,
                'total_votos' => $total,
                'primeros' => array_values(array_filter($candidatos, static fn (Candidato $c) => $mayor && $votos[$c->getId()] === $mayor)),
                'publicada' => $total ? $this->publicacion($cargo) : null,
            ];
        }

        return [
            'cargos' => $cargos,
            'sufragantes' => $this->em->getRepository(Sufragante::class)->count([]),
            'potencial_sufragantes' => $this->em->getRepository(Estudiante::class)->count([]),
        ];
    }

    /**
     * @param list<ResultadosDeCargo> $cargos Los de conteo()
     * @param string                  $id     Puede ir vacío si solo hay un cargo
     *
     * @return ResultadosDeCargo|null
     */
    public static function elegir(array $cargos, string $id): ?array
    {
        if ('' === $id && 1 === \count($cargos)) {
            return $cargos[0];
        }
        foreach ($cargos as $resultados) {
            if ((string) $resultados['cargo']->getId() === $id) {
                return $resultados;
            }
        }

        return null;
    }

    /** Si ya se pueden ver los resultados de algún cargo. */
    public function estanPublicados(): bool
    {
        foreach ($this->cargos->enOrden() as $cargo) {
            if ($this->publicacion($cargo) && $this->hayVotosPara($cargo)) {
                return true;
            }
        }

        return false;
    }

    public function sePuedenPublicar(Votacion $cargo): bool
    {
        return $this->votacion->haTerminado() && $this->hayVotosPara($cargo);
    }

    public function publicar(Votacion $cargo): void
    {
        if (!$this->sePuedenPublicar($cargo)) {
            throw new \LogicException('Los resultados solo se publican con la votación cerrada y con votos.');
        }

        $cargo->setPublicada(new \DateTimeImmutable('now', new \DateTimeZone('America/Bogota')));
        $this->em->flush();
    }

    public function retirar(Votacion $cargo): void
    {
        $cargo->setPublicada(null);
        $this->em->flush();
    }

    /** Al preparar otra elección se quita la publicación; quien lanza el evento guarda los cambios. */
    #[AsEventListener(event: 'eleccion.preparar')]
    public function alPrepararOtraEleccion(): void
    {
        foreach ($this->cargos->enOrden() as $cargo) {
            $cargo->setPublicada(null);
        }
    }

    /** Una publicación anterior al cierre es de otra elección: al cambiar el horario deja de valer. */
    private function publicacion(Votacion $cargo): ?\DateTimeImmutable
    {
        $publicada = $cargo->getPublicada();
        if (!$publicada || !$this->votacion->haTerminado()) {
            return null;
        }
        $publicada = $this->eleccion->enColombia($publicada);

        return $publicada >= $this->eleccion->fin() ? $publicada : null;
    }

    private function hayVotosPara(Votacion $cargo): bool
    {
        return (bool) $this->em->createQuery('SELECT COUNT(v.id) FROM '.Voto::class.' v JOIN v.candidato c WHERE c.votacion = :cargo')
            ->setParameter('cargo', $cargo)
            ->getSingleScalarResult();
    }

    /**
     * Crea un archivo temporal de Excel y devuelve su ruta.
     *
     * @param ResultadosDeCargo $resultados Uno de los cargos de conteo()
     */
    public function excel(array $resultados, int $potencial, bool $conNombreDelCargo): string
    {
        $total = $resultados['total_votos'];
        // StringCell evita que un nombre que empiece por «=» se guarde como fórmula.
        $fila = static fn (string|int|float ...$valores) => new Row(array_map(
            static fn ($valor) => \is_string($valor) ? new StringCell($valor, null) : new NumericCell($valor, null),
            $valores,
        ));

        $ruta = tempnam(sys_get_temp_dir(), 'resultados');
        $libro = new Writer();
        $libro->openToFile($ruta);
        $libro->getCurrentSheet()->setName('Resultados');
        $libro->addRows([
            $fila($this->eleccion->institucion()),
            $fila($this->eleccion->nombre().' '.$this->eleccion->anio()),
            ...($conNombreDelCargo ? [$fila('Cargo', $resultados['cargo']->getNombre())] : []),
            $fila('Cierre de la votación', $this->eleccion->fin()->format('d/m/Y H:i')),
            $fila('Potencial sufragantes', $potencial),
            $fila('Total votos', $total),
            $fila(''),
            $fila('Número', 'Candidato', 'Votos', 'Porcentaje'),
        ]);
        foreach ($resultados['candidatos'] as $candidato) {
            $votos = $resultados['votos'][$candidato->getId()];
            $libro->addRow($fila($candidato->getNumero() ?? '', $candidato->getNombre(), $votos, $total ? round($votos / $total * 100, 1) : 0));
        }
        $libro->close();

        return $ruta;
    }
}
