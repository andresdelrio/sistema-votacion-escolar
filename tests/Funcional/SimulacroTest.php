<?php

namespace App\Tests\Funcional;

use App\Entity\Simulacro;
use App\Entity\Sufragante;
use App\Entity\SufraganteSimulacro;
use App\Entity\Voto;
use App\Entity\VotoSimulacro;
use App\Service\ActaService;
use App\Service\SimulacroService;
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

    private function tarjeton(string $documento): Form
    {
        $this->ingresarEnPractica($documento);
        self::assertResponseRedirects('/simulacro/tarjeton');

        return $this->cliente->followRedirect()->filter('form')->form(['votos[1]' => '2']);
    }

    private function votarEnPractica(string $documento): Form
    {
        $formulario = $this->tarjeton($documento);
        $this->cliente->submit($formulario);

        return $formulario;
    }

    private function comprobar(int $votos, int $practica): void
    {
        self::assertSame([$votos, $votos, $practica, $practica], array_map($this->contar(...), [
            Voto::class, Sufragante::class, VotoSimulacro::class, SufraganteSimulacro::class,
        ]));
    }
}
