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

    public function testLasAyudasEmpiezanApagadasYOcultasSinJavascript(): void
    {
        $this->crearCandidato();
        $this->crearEstudiante('1001');
        $this->identificarse('1001');
        $ayudas = $this->cliente->request('GET', '/tarjeton')->filter('.ayudas button');

        self::assertSame(['Escuchar todo', 'Letra grande', 'Alto contraste'], $ayudas->each(static fn ($b) => $b->text()));
        self::assertCount(3, $ayudas->filter('[hidden]'));
        self::assertCount(0, $ayudas->filter('[aria-pressed="true"]'));
    }
}
