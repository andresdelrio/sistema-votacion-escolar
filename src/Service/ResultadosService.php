<?php

namespace App\Service;

use App\Entity\Candidato;
use App\Entity\Estudiante;
use App\Entity\Sufragante;
use App\Entity\Voto;
use App\Repository\CandidatoRepository;
use Doctrine\ORM\EntityManagerInterface;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Conteo de votos y su publicación. Solo se debe mostrar con la votación cerrada.
 */
class ResultadosService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CandidatoRepository $candidatos,
        private readonly AbrirVotacionService $votacion,
        private readonly EleccionActual $eleccion,
    ) {
    }

    /**
     * La regla para empates y triunfo del voto en blanco es del colegio: «primeros» solo dice quién tiene más votos.
     *
     * @return array{candidatos: list<Candidato>, votos: array<int, int>, total_votos: int, sufragantes: int, potencial_sufragantes: int, primeros: list<Candidato>}
     */
    public function conteo(): array
    {
        $filas = $this->em->createQuery('SELECT IDENTITY(v.candidato) AS candidato, COUNT(v.id) AS votos FROM '.Voto::class.' v GROUP BY v.candidato')->getArrayResult();
        $votos = array_map(intval(...), array_column($filas, 'votos', 'candidato'));
        $candidatos = $this->candidatos->enOrdenDeTarjeton();
        $mayor = $votos ? max($votos) : 0;

        return [
            'candidatos' => $candidatos,
            'votos' => $votos,
            'total_votos' => array_sum($votos),
            'sufragantes' => $this->em->getRepository(Sufragante::class)->count([]),
            'potencial_sufragantes' => $this->em->getRepository(Estudiante::class)->count([]),
            'primeros' => array_values(array_filter($candidatos, static fn (Candidato $c) => $mayor && ($votos[$c->getId()] ?? 0) === $mayor)),
        ];
    }

    /** Una publicación anterior al cierre es de otra elección: al cambiar el horario deja de valer. */
    public function estanPublicados(): bool
    {
        $publicada = $this->eleccion->publicada();

        return $publicada && $publicada >= $this->eleccion->fin() && $this->sePuedenPublicar();
    }

    public function sePuedenPublicar(): bool
    {
        return $this->votacion->haTerminado() && $this->votacion->hayVotos();
    }

    public function publicar(): void
    {
        if (!$this->sePuedenPublicar()) {
            throw new \LogicException('Los resultados solo se publican con la votación cerrada y con votos.');
        }

        $this->guardarPublicacion(new \DateTimeImmutable('now', new \DateTimeZone('America/Bogota')));
    }

    public function retirar(): void
    {
        $this->guardarPublicacion(null);
    }

    /** Al preparar otra elección se quita la publicación; quien lanza el evento guarda los cambios. */
    #[AsEventListener(event: 'eleccion.preparar')]
    public function alPrepararOtraEleccion(): void
    {
        $this->eleccion->entidad()->setPublicada(null);
    }

    /** Crea un archivo temporal de Excel y devuelve su ruta. */
    public function excel(): string
    {
        $conteo = $this->conteo();
        $total = $conteo['total_votos'];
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
            $fila('Cierre de la votación', $this->eleccion->fin()->format('d/m/Y H:i')),
            $fila('Potencial sufragantes', $conteo['potencial_sufragantes']),
            $fila('Total votos', $total),
            $fila(''),
            $fila('Número', 'Candidato', 'Votos', 'Porcentaje'),
        ]);
        foreach ($conteo['candidatos'] as $candidato) {
            $votos = $conteo['votos'][$candidato->getId()] ?? 0;
            $libro->addRow($fila($candidato->getNumero() ?? '', $candidato->getNombre(), $votos, $total ? round($votos / $total * 100, 1) : 0));
        }
        $libro->close();

        return $ruta;
    }

    private function guardarPublicacion(?\DateTimeImmutable $momento): void
    {
        $eleccion = $this->eleccion->entidad()->setPublicada($momento);
        $this->em->persist($eleccion);
        $this->em->flush();
    }
}
