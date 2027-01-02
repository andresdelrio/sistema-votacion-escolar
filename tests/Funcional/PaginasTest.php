<?php

namespace App\Tests\Funcional;

use App\Entity\Estudiante;
use App\Entity\Habilitacion;
use App\Entity\Sufragante;
use App\Entity\Usuario;
use PHPUnit\Framework\Attributes\DataProvider;

final class PaginasTest extends CasoFuncional
{
    public function testLaParticipacionMuestraACadaEstudianteUnaSolaVez(): void
    {
        $this->crearLista(125, 5);
        $this->ingresarComoAdministrador();

        $pagina = $this->cliente->request('GET', '/participacion/lista');
        self::assertSelectorTextContains('h2', 'Estudiantes que ya votaron: 5');
        self::assertSelectorNotExists('.paginas');

        $pagina = $this->cliente->click($pagina->selectLink('No han votado: 120')->link());
        $numeros = [];
        for ($i = 1; $i <= 3; ++$i) {
            self::assertSelectorTextContains('main', "Página $i de 3");
            array_push($numeros, ...$pagina->filter('.celda-numero')->each(static fn ($c) => (int) $c->text()));
            if ($i < 3) {
                $pagina = $this->cliente->click($pagina->filter('.paginas [rel=next]')->link());
            }
        }
        self::assertSame(range(1, 120), $numeros);
        self::assertSelectorNotExists('.paginas [rel=next]');
    }

    /** Con nombres iguales el orden debe seguir siendo único, o alguien quedaría sin tarjeta a la vista. */
    public function testLasTarjetasRepetidasDeNombreNoSePierdenEntrePaginas(): void
    {
        $this->crearLista(125);
        $this->ingresarComoAdministrador();

        foreach (['/qr', '/qr/Norte'] as $ruta) {
            $vistas = [];
            foreach ([50, 50, 25] as $i => $cuantas) {
                $pagina = $this->cliente->request('GET', $ruta.'?pagina='.($i + 1));
                $tarjetas = $pagina->filter('[data-qr]')->extract(['data-qr']);
                self::assertCount($cuantas, $tarjetas);
                array_push($vistas, ...$tarjetas);
            }
            self::assertCount(125, array_unique($vistas));

            // Desde una sola página no se ofrece imprimir, para que nadie se quede sin tarjeta.
            self::assertSelectorNotExists('button');
            $todas = $this->cliente->click($pagina->selectLink('Ver las 125 tarjetas para imprimir')->link());
            self::assertSame($vistas, $todas->filter('[data-qr]')->extract(['data-qr']));
            self::assertSelectorTextContains('button', 'Imprimir');
        }
    }

    public function testUnaListaCortaNoMuestraPaginas(): void
    {
        $this->crearLista(3);
        $this->ingresarComoAdministrador();
        $this->cliente->request('GET', '/qr');
        self::assertSelectorCount(3, '[data-qr]');
        self::assertSelectorNotExists('.paginas');
        self::assertSelectorTextContains('button', 'Imprimir');
    }

    public function testLosHabilitadosDeLaMesaVanPorPaginas(): void
    {
        $this->crearLista(55, 2);
        $this->ingresarComoAdministrador();
        $jurado = $this->em()->getRepository(Usuario::class)->findOneBy([]);
        foreach ($this->em()->getRepository(Estudiante::class)->findAll() as $estudiante) {
            $this->em()->persist(new Habilitacion($estudiante, $jurado));
        }
        $this->em()->flush();

        $this->cliente->request('GET', '/mesa');
        self::assertSelectorTextContains('#tituloPendientes', 'faltan por votar: 53');
        self::assertSelectorCount(50, '#estadoMesa .mesa-estudiante');
        $this->cliente->request('GET', '/mesa?pagina=2');
        self::assertSelectorCount(3, '#estadoMesa .mesa-estudiante');
    }

    public function testSePuedeElegirCuantosMostrar(): void
    {
        $this->crearLista(120);
        $this->ingresarComoAdministrador();
        foreach (['/participacion/lista?estado=faltan&' => '.celda-numero', '/qr?' => '[data-qr]', '/qr/Norte?' => '[data-qr]'] as $ruta => $fila) {
            $pagina = $this->cliente->request('GET', $ruta.'pagina=3');
            // No se ofrecen tamaños mayores que la lista.
            self::assertSame(['50', '100', 'Todos'], $pagina->filter('[aria-label^=Cuántos] a')->each(static fn ($a) => $a->text()));

            // Del 101 en adelante se sigue viendo lo mismo al pasar de 50 a 100 por página.
            $primero = $pagina->filter($fila)->first()->outerHtml();
            $pagina = $this->cliente->click($pagina->selectLink('100')->link());
            self::assertCount(20, $pagina->filter($fila));
            self::assertSame($primero, $pagina->filter($fila)->first()->outerHtml());

            $pagina = $this->cliente->click($pagina->filter('.paginas [rel=prev]')->link());
            self::assertCount(100, $pagina->filter($fila));

            $pagina = $this->cliente->click($pagina->selectLink('Todos')->link());
            self::assertCount(120, $pagina->filter($fila));
            self::assertSelectorTextSame('[aria-label^=Cuántos] [aria-current]', 'Todos');
            self::assertSelectorNotExists('.paginas [rel=next]');
        }

        foreach (['7', '-50', 'abc'] as $invalido) {
            $this->cliente->request('GET', '/qr?mostrar='.$invalido);
            self::assertSelectorCount(50, '[data-qr]');
        }
    }

    #[DataProvider('fueraDeRango')]
    public function testUnaPaginaQueNoExisteLlevaALaMasCercana(string $pedida, string $mostrada): void
    {
        $this->crearLista(70);
        $this->ingresarComoAdministrador();
        foreach (['/participacion/lista?estado=faltan&pagina=', '/qr?pagina='] as $ruta) {
            $this->cliente->request('GET', $ruta.$pedida);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextSame('.paginas [aria-current=page]', 'Página '.$mostrada);
        }
    }

    public static function fueraDeRango(): iterable
    {
        yield ['0', '1'];
        yield ['-4', '1'];
        yield ['abc', '1'];
        yield ['999', '2'];
    }

    /** Todos se llaman igual, a propósito. */
    private function crearLista(int $cuantos, int $votaron = 0): void
    {
        $grupo = $this->crearEstudiante('1000')->getGrupo();
        for ($i = 1; $i < $cuantos; ++$i) {
            $this->em()->persist((new Estudiante())->setNombre('Ana')->setDocumento((string) (1000 + $i))->setGrupo($grupo));
        }
        $this->em()->flush();
        foreach ($this->em()->getRepository(Estudiante::class)->findBy([], null, $votaron) as $estudiante) {
            $this->em()->persist((new Sufragante())->setEstudiante($estudiante));
        }
        $this->em()->flush();
    }
}
