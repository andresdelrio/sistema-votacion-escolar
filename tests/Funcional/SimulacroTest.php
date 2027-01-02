<?php

namespace App\Tests\Funcional;

use App\Entity\Candidato;
use App\Entity\Simulacro;
use App\Entity\Sufragante;
use App\Entity\SufraganteSimulacro;
use App\Entity\Voto;
use App\Entity\VotoSimulacro;
use App\Service\ActaService;
use App\Service\SimulacroService;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Form;
use Symfony\Contracts\EventDispatcher\Event;

final class SimulacroTest extends CasoFuncional
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->fijarHorario('+1 day', '+2 days');
        $this->ingresarComoAdministrador();
    }

    public function testLaPracticaNoCuentaEnLaEleccionReal(): void
    {
        $candidato = $this->crearCandidato('Candidata Real');
        $this->crearEstudiante('1001');
        $this->iniciar();

        $this->votarEnPractica('1001');
        self::assertSelectorTextContains('.aviso-simulacro', 'no cuenta');
        self::assertSelectorTextContains('h1', 'Tu voto de práctica ha sido registrado');
        $this->comprobar(votos: 0, practica: 1);

        $this->cliente->request('GET', '/participacion');
        self::assertSelectorTextContains('body', 'Han votado 0 de');
        $this->cliente->request('GET', '/panel');
        self::assertSelectorTextContains('main', 'Han votado 0');

        self::assertStringContainsString('La urna electrónica está en cero', $this->acta('apertura'));

        // La misma persona vota de verdad en la jornada, y solo cuenta ese voto.
        $this->fijarHorario('-1 hour', '+1 hour');
        $this->identificarse('1001');
        self::assertResponseRedirects('/tarjeton');
        $this->votarPor($candidato);
        $this->comprobar(votos: 1, practica: 1);

        $this->fijarHorario('-2 hours', '-1 hour');
        $acta = $this->acta('cierre');
        self::assertStringContainsString('Estudiantes que votaron 1 100,0 %', $acta);
        self::assertStringContainsString('Candidata Real 1 100,0 %', $acta);
        self::assertStringNotContainsString('práctica', $acta);
        $this->cliente->request('GET', '/resultados');
        self::assertSelectorTextContains('main', 'Total sufragantes: 1');
        self::assertSelectorTextNotContains('main', 'práctica');
    }

    public function testElTarjetonDePracticaUsaCandidatosFicticios(): void
    {
        $this->crearCandidato('Candidata Real');
        $this->iniciar();
        $this->tarjeton('PRUEBA1');

        self::assertSelectorCount(4, '.candidate-name');
        self::assertSelectorTextNotContains('body', 'Candidata Real');
        self::assertSelectorExists('.aviso-simulacro');
    }

    public function testCadaTarjetaVotaUnaVezYElDobleEnvioSeReconoce(): void
    {
        $this->iniciar();
        $formulario = $this->votarEnPractica('PRUEBA1');
        $this->cliente->submit($formulario);
        self::assertSelectorTextContains('h1', 'ya quedó registrado');

        $this->ingresarEnPractica('PRUEBA1');
        self::assertSelectorTextContains('h1', 'Ya has votado');
        $this->comprobar(votos: 0, practica: 1);
    }

    public function testDosEquiposConLaMismaTarjetaDejanUnSoloVoto(): void
    {
        $this->iniciar();
        $formulario = $this->tarjeton('PRUEBA1');
        $this->em()->persist(new SufraganteSimulacro('PRUEBA1'));
        $this->em()->flush();

        $this->cliente->submit($formulario);
        self::assertSelectorTextContains('h1', 'Ya habías votado');
        self::assertSame(0, $this->contar(VotoSimulacro::class));
    }

    public function testAlIniciarLaJornadaLaPracticaSeCierraSola(): void
    {
        $this->iniciar();
        $formulario = $this->tarjeton('PRUEBA1');

        $this->fijarHorario('-1 minute', '+1 hour');
        $this->cliente->submit($formulario);
        self::assertSelectorTextContains('h1', 'El simulacro terminó');
        $this->comprobar(votos: 0, practica: 0);

        $this->cliente->request('GET', '/simulacro');
        self::assertResponseRedirects('/');
        $this->cliente->request('GET', '/');
        self::assertSelectorNotExists('.aviso-simulacro');
        self::assertSelectorExists('form[name="ingreso_para_votar"]');
        $this->cliente->request('POST', '/panel/simulacro/iniciar');
        self::assertResponseRedirects('/panel/simulacro');
        $this->cliente->request('GET', '/panel/simulacro');
        self::assertSelectorTextContains('main', 'solo se puede hacer antes de la jornada');
        self::assertSelectorNotExists('form[action$="/iniciar"]');
    }

    public function testElIngresoDePracticaNoSirveParaVotarDeVerdad(): void
    {
        $candidato = $this->crearCandidato();
        $this->crearEstudiante('1001');
        $this->iniciar();
        $this->tarjeton('1001');
        $sesion = $this->cliente->getRequest()->getSession()->get('simulacro');

        $this->fijarHorario('-1 minute', '+1 hour');
        $this->cliente->request('GET', '/tarjeton');
        self::assertSelectorNotExists('form');
        $this->cliente->request('POST', '/registrarvoto', ['votos' => [$candidato->getVotacion()->getId() => $candidato->getId()], 'ingreso' => $sesion['ingreso']]);
        self::assertSelectorTextContains('h1', 'No se ha registrado el voto');

        // Las tarjetas de prueba tampoco abren la votación real.
        $this->identificarse('PRUEBA1');
        self::assertSelectorTextContains('h1', 'no son correctos');
        $this->comprobar(votos: 0, practica: 0);
    }

    public function testUnSimulacroOlvidadoTerminaSolo(): void
    {
        $this->iniciar();
        $fin = $this->em()->getRepository(Simulacro::class)->findOneBy([])->getFin();
        self::assertEqualsWithDelta((new \DateTimeImmutable('+8 hours'))->getTimestamp(), $fin->getTimestamp(), 60);

        // Si la jornada empieza antes, se cierra con ella y no revive al aplazarla.
        static::getContainer()->get(SimulacroService::class)->borrar();
        $this->fijarHorario('+2 seconds', '+1 day');
        $this->iniciar();
        sleep(3);
        $this->fijarHorario('+1 day', '+2 days');
        $this->cliente->request('GET', '/');
        self::assertSelectorNotExists('.aviso-simulacro');
        self::assertSelectorTextContains('body', 'Tiempo para iniciar a votar');
    }

    public function testTerminarBorrarYEmpezarEnCero(): void
    {
        $this->iniciar();
        $this->votarEnPractica('PRUEBA1');
        $this->cliente->request('GET', '/panel/simulacro');
        $this->cliente->submitForm('Terminar simulacro');
        $this->cliente->request('GET', '/');
        self::assertSelectorTextContains('body', 'Tiempo para iniciar a votar');

        $this->cliente->request('GET', '/panel/simulacro');
        self::assertSelectorTextContains('main', 'Votos de práctica: 1');
        $this->cliente->submitForm('Borrar los datos del simulacro');
        $this->comprobar(votos: 0, practica: 0);
        self::assertSame(0, $this->contar(Simulacro::class));

        // Iniciar otro sin borrar también empieza en cero; repetir el envío no borra el que ya está en curso.
        $this->iniciar();
        $this->votarEnPractica('PRUEBA1');
        $this->cliente->request('GET', '/panel/simulacro');
        $this->cliente->submitForm('Terminar simulacro');
        $iniciar = $this->cliente->request('GET', '/panel/simulacro')->selectButton('Iniciar simulacro')->form();
        $this->cliente->submit($iniciar);
        $this->comprobar(votos: 0, practica: 0);
        $this->votarEnPractica('PRUEBA1');
        $this->cliente->submit($iniciar);
        $this->comprobar(votos: 0, practica: 1);
    }

    public function testAlPrepararOtraEleccionSeBorraLaPractica(): void
    {
        $this->iniciar();
        $this->votarEnPractica('PRUEBA1');

        static::getContainer()->get('event_dispatcher')->dispatch(new Event(), 'eleccion.preparar');
        $this->comprobar(votos: 0, practica: 0);
        self::assertSame(0, $this->contar(Simulacro::class));
    }

    public function testSinTokenNoSeBorraNadaYElCodigoEsObligatorio(): void
    {
        $this->iniciar();
        $this->votarEnPractica('PRUEBA1');
        $this->cliente->request('POST', '/panel/simulacro/borrar');
        $this->comprobar(votos: 0, practica: 1);

        $this->ingresarEnPractica('PRUEBA2', 'ZZZZZZZZ');
        self::assertSelectorTextContains('h1', 'no son correctos');
        $this->ingresarEnPractica('PRUEBA11');
        self::assertSelectorTextContains('h1', 'no son correctos');
    }

    public function testSoloLaAdministracionManejaElSimulacro(): void
    {
        $this->cliente->getCookieJar()->clear();
        $this->cliente->request('GET', '/panel/simulacro');
        self::assertResponseRedirects('/login');

        $jurado = (new \App\Entity\Usuario())->setEmail('jurado@example.com')->setNombre('Jurado')
            ->setPassword('sin-uso')->setRoles(['ROLE_JURADO'])->setEstado(true);
        $this->em()->persist($jurado);
        $this->em()->flush();
        $this->cliente->loginUser($jurado);
        $this->cliente->request('GET', '/panel/simulacro');
        self::assertResponseStatusCodeSame(403);
        $this->cliente->request('POST', '/panel/simulacro/iniciar');
        self::assertResponseStatusCodeSame(403);
    }

    public function testCadaCargoTieneSuTarjetonFicticio(): void
    {
        $contralor = $this->prepararDosCargos();
        $this->iniciar();
        $this->tarjeton('PRUEBA1', []);

        $pagina = $this->cliente->getCrawler();
        self::assertSame(['1', '2', '3', '4'], $this->opciones(1));
        self::assertSame(['5', '6', '7', '8'], $this->opciones($contralor));
        $nombres = ['Candidato de práctica 1', 'Candidato de práctica 2', 'Candidato de práctica 3', 'Voto en blanco'];
        self::assertSame([...$nombres, ...$nombres], $pagina->filter('.candidate-name')->each(static fn ($n) => $n->text()));
        $ids = $pagina->filter('[id]')->extract(['id']);
        self::assertSame(array_unique($ids), $ids);
        self::assertSelectorTextContains('body', 'Personero');
        self::assertSelectorTextContains('body', 'Contralor');
        self::assertStringNotContainsString('Real', $this->cliente->getResponse()->getContent());
    }

    public function testUnEnvioGuardaUnVotoDePracticaPorCargoYUnParticipante(): void
    {
        $contralor = $this->prepararDosCargos();
        $this->crearEstudiante('1001');
        $this->iniciar();

        $formulario = $this->votarEnPractica('1001', ['votos[1]' => '2', "votos[$contralor]" => '8']);
        self::assertSelectorTextContains('h1', 'Tus votos de práctica han sido registrados');
        $this->comprobar(votos: 0, practica: 2, participantes: 1);
        $votos = $this->em()->getRepository(VotoSimulacro::class)->findAll();
        self::assertEqualsCanonicalizing([2, 8], array_map(static fn (VotoSimulacro $v) => $v->getOpcion(), $votos));

        $this->cliente->submit($formulario);
        self::assertSelectorTextContains('h1', 'Tus votos de práctica ya quedaron registrados');
        $this->ingresarEnPractica('1001');
        self::assertSelectorTextContains('h1', 'Ya has votado');
        $this->comprobar(votos: 0, practica: 2, participantes: 1);
    }

    public function testElPanelSeparaLosVotosDeCadaCargo(): void
    {
        $contralor = $this->prepararDosCargos();
        $this->iniciar();
        $this->votarEnPractica('PRUEBA1', ['votos[1]' => '2', "votos[$contralor]" => '8']);
        $this->votarEnPractica('PRUEBA2', ['votos[1]' => '2', "votos[$contralor]" => '5']);

        $panel = $this->cliente->request('GET', '/panel/simulacro');
        self::assertSelectorTextContains('main', 'Participantes: 2');
        self::assertSame(['Personero', 'Contralor'], $panel->filter('main h3')->each(static fn ($n) => $n->text()));
        self::assertSame([['0', '2', '0', '0'], ['1', '0', '0', '1']], $this->resultados());
        self::assertSame(2, substr_count($panel->filter('main')->text(), 'Votos de práctica: 2'));
        self::assertSelectorNotExists('main .alert-danger');
    }

    public static function descuadres(): iterable
    {
        yield 'falta un voto' => [8, null, 'Contralor'];
        yield 'sobra un voto' => [null, 1, 'Personero'];
        // El total sigue siendo de dos votos: el descuadre solo se ve al contar cada cargo.
        yield 'falta uno y sobra otro' => [8, 1, 'Personero y Contralor'];
    }

    #[DataProvider('descuadres')]
    public function testElPanelAvisaSiUnCargoNoTieneTantosVotosComoParticipantes(?int $quitar, ?int $agregar, string $cargos): void
    {
        $contralor = $this->prepararDosCargos();
        $this->iniciar();
        $this->votarEnPractica('PRUEBA1', ['votos[1]' => '2', "votos[$contralor]" => '8']);

        $em = $this->em();
        if ($quitar) {
            $em->remove($em->getRepository(VotoSimulacro::class)->findOneBy(['opcion' => $quitar]));
        }
        if ($agregar) {
            $em->persist(new VotoSimulacro($agregar));
        }
        $em->flush();

        $this->cliente->request('GET', '/panel/simulacro');
        self::assertSelectorTextContains('main .alert-danger', "participantes en: $cargos.");
    }

    public function testSiFallaElGuardadoLaTarjetaNoQuedaGastada(): void
    {
        $contralor = $this->prepararDosCargos();
        $this->iniciar();
        $formulario = $this->tarjeton('PRUEBA1', ['votos[1]' => '2', "votos[$contralor]" => '8']);
        $this->em()->getConnection()->executeStatement('DROP TABLE voto_simulacro');

        $this->cliente->submit($formulario);
        self::assertResponseStatusCodeSame(500);
        self::assertSame(0, $this->contar(SufraganteSimulacro::class));
    }

    public function testReenviarConUnaSesionAnteriorReconoceElVoto(): void
    {
        $this->iniciar();
        $formulario = $this->votarEnPractica('PRUEBA1');
        $sesion = $this->cliente->getRequest()->getSession();
        $sesion->set('simulacro_registrado', $sesion->get('simulacro_registrado')['ingreso']);
        $sesion->save();

        $this->cliente->submit($formulario);
        self::assertSelectorTextContains('h1', 'Tu voto de práctica ya quedó registrado');
    }

    public static function enviosNoValidos(): iterable
    {
        yield 'nada' => [[]];
        yield 'falta un cargo' => [[1 => '2']];
        yield 'un cargo de más' => [[1 => '2', 3 => '8', 999 => '1']];
        yield 'un cargo que no está en la práctica' => [[1 => '2', 2 => '8']];
        yield 'opción de otro cargo' => [[1 => '2', 3 => '2']];
        yield 'opciones cruzadas' => [[1 => '8', 3 => '2']];
        yield 'opción que no existe' => [[1 => '2', 3 => '9']];
        yield 'dos opciones de un cargo' => [[1 => '2', 3 => ['7', '8']]];
        yield 'votos no es un arreglo' => ['2'];
    }

    #[DataProvider('enviosNoValidos')]
    public function testUnEnvioNoValidoNoGuardaNadaYSePuedeRepetir(array|string $votos): void
    {
        $contralor = $this->prepararDosCargos();
        self::assertSame(3, $contralor);
        $this->iniciar();
        $formulario = $this->tarjeton('PRUEBA1', []);
        $this->cliente->request('POST', $formulario->getUri(), [
            '_token' => $formulario['_token']->getValue(),
            'ingreso' => $formulario['ingreso']->getValue(),
            'votos' => $votos,
        ], [], ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertSelectorTextContains('h1', 'No se ha registrado');
        $this->comprobar(votos: 0, practica: 0);

        $this->votarEnPractica('PRUEBA1', ['votos[1]' => '2', 'votos[3]' => '8']);
        $this->comprobar(votos: 0, practica: 2, participantes: 1);
    }

    public function testLaMismaTarjetaEnOtroEquipoNoDejaVotosSueltos(): void
    {
        $contralor = $this->prepararDosCargos();
        $this->iniciar();
        $formulario = $this->tarjeton('PRUEBA1', ['votos[1]' => '2', "votos[$contralor]" => '8']);
        $this->em()->persist(new SufraganteSimulacro('PRUEBA1'));
        $this->em()->flush();

        $this->cliente->submit($formulario);
        self::assertSelectorTextContains('h1', 'Ya habías votado');
        $this->comprobar(votos: 0, practica: 0, participantes: 1);
    }

    public function testCambiarLosCargosRealesNoAlteraLaPracticaEnCurso(): void
    {
        $contralor = $this->prepararDosCargos();
        $this->iniciar();
        $votos = ['votos[1]' => '2', "votos[$contralor]" => '8'];
        $formulario = $this->tarjeton('PRUEBA1', $votos);

        $this->cambiarCargos();
        $this->cliente->submit($formulario);
        self::assertSelectorTextContains('h1', 'Tus votos de práctica han sido registrados');
        $this->votarEnPractica('PRUEBA2', $votos);
        $this->comprobar(votos: 0, practica: 4, participantes: 2);

        $panel = $this->cliente->request('GET', '/panel/simulacro');
        self::assertSame(['Personero', 'Contralor'], $panel->filter('main h3')->each(static fn ($n) => $n->text()));
        self::assertSame([['0', '2', '0', '0'], ['0', '0', '0', '2']], $this->resultados());
    }

    public function testEmpezarOtroTomaLosCargosNuevos(): void
    {
        $contralor = $this->prepararDosCargos();
        $this->iniciar();
        $this->votarEnPractica('PRUEBA1', ['votos[1]' => '2', "votos[$contralor]" => '8']);
        $cabildante = $this->cambiarCargos();
        $this->cliente->request('GET', '/panel/simulacro');
        $this->cliente->submitForm('Terminar simulacro');
        $this->iniciar();
        $this->comprobar(votos: 0, practica: 0);

        self::assertEquals(
            [['id' => $cabildante, 'nombre' => 'Cabildante'], ['id' => $contralor, 'nombre' => 'Contraloría']],
            $this->em()->getRepository(Simulacro::class)->findOneBy([])->getCargos(),
        );
        $this->votarEnPractica('PRUEBA1', ["votos[$cabildante]" => '1', "votos[$contralor]" => '5']);
        $this->comprobar(votos: 0, practica: 2, participantes: 1);
    }

    public function testConUnSoloCargoConOpcionesSeMuestraComoSiempre(): void
    {
        $this->crearCandidato('Personera Real');
        $this->cargo('Contralor');
        $this->iniciar();

        $this->votarEnPractica('PRUEBA1');
        self::assertSelectorTextContains('h1', 'Tu voto de práctica ha sido registrado');
        $this->cliente->request('GET', '/panel/simulacro');
        self::assertSelectorTextContains('main', 'Votos de práctica: 1');
        self::assertSelectorTextNotContains('main', 'Contralor');
        self::assertSelectorNotExists('main h3');
        self::assertSame([['0', '1', '0', '0']], $this->resultados());
    }

    public function testElNombreDelCargoSaleEscapado(): void
    {
        $nombre = '<b id="colado">Contralor</b>';
        $this->crearCandidato('Personera Real');
        $this->crearCandidato('Contralor Real', $this->cargo($nombre));
        $this->iniciar();

        $this->tarjeton('PRUEBA1', []);
        self::assertSelectorNotExists('#colado');
        self::assertSelectorTextContains('body', $nombre);
        $this->cliente->request('GET', '/panel/simulacro');
        self::assertSelectorNotExists('#colado');
        self::assertSelectorTextContains('main', $nombre);
    }

    public function testUnSimulacroAnteriorSinCargosSigueFuncionando(): void
    {
        $this->prepararDosCargos();
        $this->iniciar();
        $this->em()->getConnection()->executeStatement('UPDATE simulacro SET cargos = NULL');
        $this->em()->clear();

        $this->votarEnPractica('PRUEBA1');
        self::assertSelectorTextContains('h1', 'Tu voto de práctica ha sido registrado');
        $this->comprobar(votos: 0, practica: 1);
        self::assertSame(
            [['id' => 1, 'nombre' => 'Práctica']],
            $this->em()->getRepository(Simulacro::class)->findOneBy([])->getCargos(),
        );
        $this->cliente->request('GET', '/panel/simulacro');
        self::assertSelectorTextContains('main', 'Votos de práctica: 1');
        self::assertSame([['0', '1', '0', '0']], $this->resultados());
    }

    /**
     * Personero y Contralor, con un cargo vacío entre los dos para que la posición no coincida con el id.
     *
     * @return int El id de Contralor
     */
    private function prepararDosCargos(): int
    {
        $this->crearCandidato('Personera Real');
        $this->cargo('Cabildante');
        $this->crearCandidato('Contralor Real', $this->cargo('Contralor'));

        return $this->cargo('Contralor')->getId();
    }

    /**
     * Da opciones a Cabildante, renombra Contralor y deja Personero sin opciones.
     *
     * @return int El id de Cabildante
     */
    private function cambiarCargos(): int
    {
        $cabildante = $this->cargo('Cabildante');
        $this->crearCandidato('Cabildante Real', $cabildante);
        $this->cargo('Contralor')->setNombre('Contraloría');
        $em = $this->em();
        $em->remove($em->getRepository(Candidato::class)->findOneBy(['nombre' => 'Personera Real']));
        $em->flush();

        return $cabildante->getId();
    }

    /** @return list<string> Valores que ofrece un cargo en la página actual */
    private function opciones(int $cargo): array
    {
        return $this->cliente->getCrawler()->filter("input[name=\"votos[$cargo]\"]")->extract(['value']);
    }

    /** @return list<list<string>> Votos por opción de cada tabla del panel */
    private function resultados(): array
    {
        return $this->cliente->getCrawler()->filter('main table')->each(
            static fn ($tabla) => $tabla->filter('tbody tr td:last-child')->each(static fn ($celda) => $celda->text()),
        );
    }

    private function acta(string $tipo): string
    {
        $html = static::getContainer()->get(ActaService::class)->html($tipo);

        return trim(preg_replace('/\s+/u', ' ', strip_tags(str_replace('<', ' <', $html))));
    }

    private function iniciar(): void
    {
        $this->cliente->request('GET', '/panel/simulacro');
        $this->cliente->submitForm('Iniciar simulacro');
        self::assertResponseRedirects('/panel/simulacro');
    }

    private function ingresarEnPractica(string $documento, ?string $codigo = null): void
    {
        $codigo ??= $this->codigoDe($documento);
        $this->cliente->request('GET', '/');
        self::assertResponseRedirects('/simulacro');
        $portada = $this->cliente->followRedirect();
        $this->cliente->submit($portada->filter('form')->form([
            'ingreso_para_votar[documento]' => $documento,
            'ingreso_para_votar[codigo]' => $codigo,
        ]));
    }

    /** @param array<string, string> $opciones */
    private function tarjeton(string $documento, array $opciones = ['votos[1]' => '2']): Form
    {
        $this->ingresarEnPractica($documento);
        self::assertResponseRedirects('/simulacro/tarjeton');

        return $this->cliente->followRedirect()->filter('form')->form($opciones);
    }

    /** @param array<string, string> $opciones */
    private function votarEnPractica(string $documento, array $opciones = ['votos[1]' => '2']): Form
    {
        $formulario = $this->tarjeton($documento, $opciones);
        $this->cliente->submit($formulario);

        return $formulario;
    }

    private function comprobar(int $votos, int $practica, ?int $participantes = null): void
    {
        self::assertSame([$votos, $votos, $practica, $participantes ?? $practica], array_map($this->contar(...), [
            Voto::class, Sufragante::class, VotoSimulacro::class, SufraganteSimulacro::class,
        ]));
    }
}
