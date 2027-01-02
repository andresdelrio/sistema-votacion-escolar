<?php

namespace App\Tests\Funcional;

final class TarjetonTest extends CasoFuncional
{
    public function testCadaOpcionSePuedeEscucharSinElegirlaNiEnviarElVoto(): void
    {
        $this->crearCandidato('Candidata <Uno>');
        $this->crearEstudiante('1001');
        $this->identificarse('1001');
        $tarjeton = $this->cliente->request('GET', '/tarjeton');

        $escuchar = $tarjeton->filter('.card button[data-escuchar]');
        self::assertSame('Escuchar: Candidata <Uno>', $escuchar->text());
        // Un botón dentro de la etiqueta elegiría al candidato, y uno de tipo submit enviaría el voto.
        self::assertSame('button', $escuchar->attr('type'));
        self::assertCount(0, $tarjeton->filter('label button'));
        self::assertCount(0, $tarjeton->filter('button:not([type])'));
    }

    public function testLosControlesDeAccesibilidadEmpiezanOcultosYApagados(): void
    {
        $this->crearCandidato();
        $this->crearEstudiante('1001');
        $this->identificarse('1001');
        $ayudas = $this->cliente->request('GET', '/tarjeton')->filter('#accesibilidad, #controlesAccesibilidad[hidden] button');

        self::assertSame(['', 'Escuchar todo', 'Letra grande', 'Alto contraste'], $ayudas->each(static fn ($b) => $b->text()));
        // El botón solo muestra un ícono: el nombre es para el lector de pantalla.
        self::assertSame('Accesibilidad', $ayudas->attr('aria-label'));
        self::assertSame('false', $ayudas->attr('aria-expanded'));
        self::assertSame('controlesAccesibilidad', $ayudas->attr('aria-controls'));
        self::assertCount(0, $ayudas->filter('[aria-pressed="true"]'));
    }
}
