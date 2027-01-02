<?php

namespace App\Tests\Funcional;

use App\Entity\Cambio;
use App\Entity\Candidato;
use App\Entity\Eleccion;
use App\Entity\EleccionAnterior;
use App\Entity\Sufragante;
use App\Entity\Votacion;
use App\Entity\Voto;
use App\Service\ActaService;
use App\Service\HistorialService;
use App\Service\PrepararEleccionService;
use Symfony\Component\DomCrawler\Crawler;

/** Dos votantes. Personero: Ana 2. Contralor: Luis 1, en blanco 1. */
final class ResultadosPorCargoTest extends CasoFuncional
{
    private Votacion $contralor;

    public function testCadaCargoTieneSuConteoSobreSusPropiosVotos(): void
    {
        $this->terminarJornada();
        $pagina = $this->cliente->request('GET', '/resultados');

        self::assertSelectorTextContains('.row', 'Total sufragantes: 2');
        self::assertSelectorTextContains('.row', '100,0 %');
        $secciones = $pagina->filter('.resultados-cargo');
        self::assertCount(2, $secciones);
        self::assertStringContainsString('Personero · 2 votos', $secciones->eq(0)->text());
        self::assertSame(['Ana2100,0 %'], $this->filas($secciones->eq(0)));
        self::assertSame(['Luis150,0 %', 'Voto en blanco150,0 %'], $this->filas($secciones->eq(1)));
        self::assertStringContainsString('Hay empate en el primer lugar: Luis y Voto en blanco', $secciones->eq(1)->text());
        self::assertStringNotContainsString('empate', $secciones->eq(0)->text());
        self::assertSelectorNotExists('.alert-danger');
    }

    public function testAvisaSoloEnElCargoQueNoCuadra(): void
    {
        $this->terminarJornada();
        $this->em()->remove($this->em()->getRepository(Voto::class)->findOneBy(['candidato' => $this->candidato('Luis')]));
        $this->em()->flush();

        $pagina = $this->cliente->request('GET', '/resultados');
        self::assertCount(1, $pagina->filter('.alert-danger'));
        self::assertSelectorTextContains('.alert-danger', 'Hay 1 votos para Contralor y 2 sufragantes');
        self::assertStringContainsString('para Contralor (1) no coinciden con los estudiantes que votaron (2)', $this->acta('cierre', $this->contralor));
        self::assertStringContainsString('para Personero (2) coinciden', $this->acta('cierre', $this->cargo()));
    }

    public function testSePublicaUnCargoSinMostrarElOtro(): void
    {
        $this->terminarJornada();
        $pagina = $this->cliente->request('GET', '/resultados');
        $this->cliente->submit($pagina->filter('.resultados-cargo')->eq(1)->selectButton('Sí, publicar')->form());
        $this->cliente->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Los resultados de Contralor están publicados');
        $anotado = $this->em()->getRepository(Cambio::class)->findOneBy([], ['id' => 'DESC']);
        self::assertSame(['eleccion', 'Contralor', ['Resultados publicados']], [$anotado->getTema(), $anotado->getSobre(), array_column($anotado->getCambios(), 'dato')]);

        $this->cliente->request('GET', '/logout');
        $this->cliente->request('GET', '/escrutinio');
        self::assertSelectorTextContains('main', 'Luis');
        self::assertSelectorTextNotContains('main', 'Ana');
        self::assertSelectorTextContains('.escrutinio-cargo', 'todavía no están publicados');
        self::assertSelectorTextContains('dl', 'Votaron2');

        $personero = $this->cargo()->getId();
        foreach (['', '?cargo='.$personero, '?cargo=999', '?cargo[]=1'] as $consulta) {
            $this->cliente->request('GET', '/escrutinio/excel'.$consulta);
            self::assertNotSame(200, $this->cliente->getResponse()->getStatusCode(), $consulta);
        }
        $this->cliente->request('GET', '/escrutinio');
        $this->cliente->clickLink('Descargar Contralor en Excel');
        self::assertResponseIsSuccessful();
    }

    public function testElExcelYElActaSonDeUnSoloCargo(): void
    {
        $this->terminarJornada();
        $this->cliente->request('GET', '/resultados');
        $this->cliente->clickLink('Descargar Contralor en Excel');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('resultados-contralor-', $this->cliente->getResponse()->headers->get('Content-Disposition'));
        $hoja = $this->hojaDeExcel();
        self::assertStringContainsString('Contralor', $hoja);
        self::assertStringContainsString('Luis', $hoja);
        self::assertStringNotContainsString('Ana', $hoja);

        $this->cliente->request('GET', '/actas/cierre');
        self::assertResponseRedirects('/actas');
        $this->cliente->request('GET', '/actas');
        $this->cliente->clickLink('Descargar acta de cierre de Contralor');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('acta-de-cierre-contralor-', $this->cliente->getResponse()->headers->get('Content-Disposition'));

        $acta = $this->acta('cierre', $this->contralor);
        self::assertStringContainsString('Cargo: Contralor', $acta);
        self::assertStringContainsString('Luis 1 50,0 %', $acta);
        self::assertStringContainsString('Total de votos 2', $acta);
        self::assertStringContainsString('Jurado 1', $acta);
        self::assertStringNotContainsString('Ana', $acta);

        $apertura = $this->acta('apertura');
        self::assertStringContainsString('Opciones del tarjetón de Personero', $apertura);
        self::assertStringContainsString('Opciones del tarjetón de Contralor', $apertura);
    }

    public function testUnCargoSinOpcionesNoCuentaYTodoSeVeComoConUnoSolo(): void
    {
        $this->cargo('Contralor');
        $this->crearCandidato('Ana');
        $this->crearEstudiante('1001');
        $this->identificarse('1001');
        $this->votarPor($this->candidato('Ana'));
        $this->fijarHorario('-2 hours', '-1 hour');
        $this->ingresarComoAdministrador();

        $this->cliente->request('GET', '/resultados');
        self::assertSelectorTextNotContains('main', 'Contralor');
        self::assertSelectorNotExists('.alert-danger');
        $this->cliente->submitForm('Sí, publicar');
        $this->cliente->request('GET', '/escrutinio');
        self::assertSelectorTextContains('h2', 'Votos por candidato');
        $this->cliente->clickLink('Descargar en Excel');
        self::assertStringContainsString('resultados-20', $this->cliente->getResponse()->headers->get('Content-Disposition'));
        self::assertStringNotContainsString('Cargo', $this->hojaDeExcel().$this->acta('cierre'));
        $this->cliente->request('GET', '/actas');
        $this->cliente->clickLink('Descargar acta de cierre');
        self::assertResponseIsSuccessful();
    }

    public function testPrepararOtraEleccionGuardaLosTotalesPorCargoYConservaLosCargos(): void
    {
        $this->terminarJornada();
        // Cada petición lee el horario de nuevo.
        $this->cliente->request('GET', '/resultados');
        $this->cargo('Contralor')->setPublicada(new \DateTimeImmutable());
        $this->em()->flush();
        $nueva = (new Eleccion())->setInstitucion('Colegio')->setNombre('Otra')->setAnio(2050)
            ->setInicio(new \DateTimeImmutable('2050-03-01 07:00'))->setFin(new \DateTimeImmutable('2050-03-01 15:00'));
        self::assertSame(4, static::getContainer()->get(PrepararEleccionService::class)->preparar($nueva, true, true));

        self::assertSame([0, 0, 2, 1], array_map($this->contar(...), [Voto::class, Sufragante::class, Votacion::class, EleccionAnterior::class]));
        self::assertNull($this->cargo('Contralor')->getPublicada());
        $pagina = $this->cliente->request('GET', '/eleccion/anteriores');
        self::assertSame(['Personero', 'Contralor'], $pagina->filter('h3')->each(static fn ($n) => $n->text()));
        self::assertSelectorTextContains('main', 'Votaron 2 de 2 estudiantes');
        self::assertSame('1Luis1', str_replace(' ', '', $pagina->filter('table')->eq(1)->filter('tbody tr')->eq(0)->text()));
    }

    public function testLasPropuestasSeAgrupanPorCargo(): void
    {
        $this->crearJornada();
        $this->ingresarComoAdministrador();
        $pagina = $this->cliente->request('GET', '/propuestas');
        self::assertSame(['Personero', 'Contralor'], $pagina->filter('h2.propuestas-cargo')->each(static fn ($n) => $n->text()));
        self::assertSame(['Ana', 'Luis'], $pagina->filter('h3')->each(static fn ($n) => $n->text()));
    }

    public function testElHistorialAnotaLosCargosSoloCuandoHayVarios(): void
    {
        $ana = $this->crearCandidato('Ana');
        self::assertSame([['Agregó un candidato', 'Ana', []]], $this->historial());

        $contralor = $this->cargo('Contralor');
        $this->em()->persist(Candidato::votoEnBlanco($contralor));
        $this->em()->flush();
        $ana->setVotacion($contralor);
        $this->em()->flush();
        $contralor->setNombre('Contralora');
        $this->em()->flush();
        $this->em()->remove($ana);
        $this->em()->flush();
        $this->em()->remove($this->cargo());
        $this->em()->flush();

        self::assertEquals([
            ['Creó un cargo', 'Contralor', []],
            ['Agregó un candidato', 'Voto en blanco', [HistorialService::dato('Cargo', null, 'Contralor')]],
            ['Cambió un candidato', 'Ana', [HistorialService::dato('Cargo', 'Personero', 'Contralor')]],
            ['Cambió un cargo', 'Contralora', [HistorialService::dato('Nombre', 'Contralor', 'Contralora')]],
            ['Eliminó un candidato', 'Ana', [HistorialService::dato('Cargo', 'Contralora')]],
            ['Eliminó un cargo', 'Personero', []],
        ], \array_slice($this->historial(), 1));
    }

    private function crearJornada(): void
    {
        $this->crearCandidato('Ana');
        $this->contralor = $this->cargo('Contralor');
        $this->crearCandidato('Luis', $this->contralor)->setNumero(1);
        $this->em()->persist(Candidato::votoEnBlanco($this->contralor));
        $this->em()->flush();
    }

    private function terminarJornada(): void
    {
        $this->crearJornada();
        foreach (['1001' => 'Luis', '1002' => 'Voto en blanco'] as $documento => $contralor) {
            $this->crearEstudiante((string) $documento);
            $this->identificarse((string) $documento);
            $this->votarPor($this->candidato('Ana'), $this->candidato($contralor));
        }
        self::assertSame(4, $this->contar(Voto::class));
        $this->fijarHorario('-2 hours', '-1 hour');
        $this->ingresarComoAdministrador();
        $this->contralor = $this->cargo('Contralor');
    }

    private function candidato(string $nombre): Candidato
    {
        return $this->em()->getRepository(Candidato::class)->findOneBy(['nombre' => $nombre]);
    }

    /** @return list<array{string, ?string, array<mixed>}> */
    private function historial(): array
    {
        return array_map(static fn (Cambio $c) => [$c->getAccion(), $c->getSobre(), $c->getCambios()], $this->em()->getRepository(Cambio::class)->findBy([], ['id' => 'ASC']));
    }

    /** @return list<string> */
    private function filas(Crawler $seccion): array
    {
        return $seccion->filter('tbody tr')->each(static fn ($n) => preg_replace('/\s+(?=\d)/u', '', trim($n->text())));
    }

    private function acta(string $tipo, ?Votacion $cargo = null): string
    {
        $html = static::getContainer()->get(ActaService::class)->html($tipo, $cargo);

        return trim(preg_replace('/\s+/u', ' ', strip_tags(str_replace('<', ' <', $html))));
    }

    private function hojaDeExcel(): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'prueba');
        file_put_contents($ruta, $this->cliente->getInternalResponse()->getContent());
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($ruta));
        $hoja = $zip->getFromName('xl/worksheets/sheet1.xml').$zip->getFromName('xl/sharedStrings.xml');
        $zip->close();
        unlink($ruta);

        return $hoja;
    }
}
