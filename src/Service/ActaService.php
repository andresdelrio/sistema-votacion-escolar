<?php

namespace App\Service;

use App\Entity\Votacion;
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
        private readonly ResultadosService $resultados,
        private readonly EleccionActual $eleccion,
        private readonly Environment $twig,
        #[Autowire('%kernel.cache_dir%')] private readonly string $cache,
    ) {
    }

    /** Una sola para todos los cargos, porque certifica la urna completa. */
    public function apertura(): string
    {
        return $this->pdf('apertura');
    }

    /** Lleva los resultados de un cargo: solo se debe pedir con la votación cerrada. */
    public function cierre(Votacion $cargo): string
    {
        return $this->pdf('cierre', $cargo);
    }

    /** Página que se convierte en PDF; el tipo es «apertura» o «cierre», y el de cierre lleva el cargo si hay varios. */
    public function html(string $tipo, ?Votacion $cargo = null): string
    {
        // Dentro de una transacción para que votos y sufragantes sean del mismo instante aunque se esté votando.
        $conteo = $this->em->wrapInTransaction($this->resultados->conteo(...));

        return $this->twig->render('acta/'.$tipo.'.html.twig', $conteo + [
            'elegido' => ResultadosService::elegir($conteo['cargos'], (string) $cargo?->getId()),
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

    private function pdf(string $tipo, ?Votacion $cargo = null): string
    {
        $nombre = $cargo && \count($this->resultados->conteo()['cargos']) > 1 ? $cargo->getNombre() : null;
        // DejaVu Sans viene con Dompdf y cubre letras que las fuentes básicas del PDF no tienen.
        $pdf = new Dompdf(['defaultFont' => 'DejaVu Sans', 'fontCache' => $this->cache, 'defaultPaperSize' => 'letter']);
        $pdf->loadHtml($this->html($tipo, $cargo), 'UTF-8');
        $pdf->render();
        $fuente = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        // Un nombre largo no cabría en el renglón con la fecha y la página.
        $deCargo = $nombre ? ' · '.(mb_strlen($nombre) > 30 ? mb_substr($nombre, 0, 29).'…' : $nombre) : '';
        $pdf->getCanvas()->page_text(57, 752, 'Acta de '.$tipo.$deCargo.' · Generada el '.$this->ahora()->format('d/m/Y H:i').' (hora de Colombia) · Página {PAGE_NUM} de {PAGE_COUNT}', $fuente, 7.5, [0.3, 0.3, 0.3]);

        return $pdf->output();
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
