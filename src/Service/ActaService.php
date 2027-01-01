<?php

namespace App\Service;

use App\Entity\Estudiante;
use App\Entity\Sufragante;
use App\Entity\Voto;
use App\Repository\CandidatoRepository;
use Doctrine\ORM\EntityManagerInterface;
use Dompdf\Dompdf;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Environment;

/**
 * Genera en PDF las actas de apertura y de cierre, con los datos del momento en que se piden.
 */
class ActaService
{
    private const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CandidatoRepository $candidatos,
        private readonly EleccionActual $eleccion,
        private readonly Environment $twig,
        #[Autowire('%kernel.cache_dir%')] private readonly string $cache,
    ) {
    }

    public function apertura(): string
    {
        return $this->pdf('apertura');
    }

    /** Lleva los resultados: solo se debe pedir con la votación cerrada. */
    public function cierre(): string
    {
        return $this->pdf('cierre');
    }

    /** Página que se convierte en PDF; el tipo es «apertura» o «cierre». */
    public function html(string $tipo): string
    {
        return $this->twig->render('acta/'.$tipo.'.html.twig', $this->datos() + [
            'titulo' => 'Acta de '.$tipo,
            'ahora' => $this->enLetras($this->ahora()),
            'inicio' => $this->enLetras($this->eleccion->inicio()),
            'fin' => $this->enLetras($this->eleccion->fin()),
        ]);
    }

    private function ahora(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('America/Bogota'));
    }

    private function pdf(string $tipo): string
    {
        // DejaVu Sans viene con Dompdf y cubre letras que las fuentes básicas del PDF no tienen.
        $pdf = new Dompdf(['defaultFont' => 'DejaVu Sans', 'fontCache' => $this->cache, 'defaultPaperSize' => 'letter']);
        $pdf->loadHtml($this->html($tipo), 'UTF-8');
        $pdf->render();
        $fuente = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $pdf->getCanvas()->page_text(57, 752, 'Acta de '.$tipo.' · Generada el '.$this->ahora()->format('d/m/Y H:i').' (hora de Colombia) · Página {PAGE_NUM} de {PAGE_COUNT}', $fuente, 7.5, [0.3, 0.3, 0.3]);

        return $pdf->output();
    }

    /** @return array<string, mixed> */
    private function datos(): array
    {
        // Dentro de una transacción para que votos y sufragantes sean del mismo instante aunque se esté votando.
        return $this->em->wrapInTransaction(function (): array {
            $conteo = $this->em->createQuery('SELECT IDENTITY(v.candidato) AS candidato, COUNT(v.id) AS votos FROM '.Voto::class.' v GROUP BY v.candidato')->getArrayResult();
            $votos = array_column($conteo, 'votos', 'candidato');

            return [
                'candidatos' => $this->candidatos->enOrdenDeTarjeton(),
                'votos' => $votos,
                'total_votos' => array_sum($votos),
                'sufragantes' => $this->em->getRepository(Sufragante::class)->count([]),
                'estudiantes' => $this->em->getRepository(Estudiante::class)->count([]),
            ];
        });
    }

    /** No usa la extensión intl, que puede faltar en el servidor. */
    private function enLetras(\DateTimeImmutable $fecha): string
    {
        return sprintf(
            '%d de %s de %d %s %s %s',
            $fecha->format('j'),
            self::MESES[$fecha->format('n') - 1],
            $fecha->format('Y'),
            '1' === $fecha->format('g') ? 'a la' : 'a las',
            $fecha->format('g:i'),
            'am' === $fecha->format('a') ? "a.\u{A0}m." : "p.\u{A0}m.",
        );
    }
}
