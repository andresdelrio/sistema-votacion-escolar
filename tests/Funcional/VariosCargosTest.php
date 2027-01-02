<?php

namespace App\Tests\Funcional;

use App\Entity\Candidato;
use App\Entity\Estudiante;
use App\Entity\Sufragante;
use App\Entity\Usuario;
use App\Entity\Votacion;
use App\Entity\Voto;
use App\Service\ActaService;
use App\Service\EleccionActual;
use App\Service\MesaService;
use PHPUnit\Framework\Attributes\DataProvider;

final class VariosCargosTest extends CasoFuncional
{
    private Candidato $personera;
    private Candidato $contralor;
    private Candidato $blanco;

    private function prepararDosCargos(): void
    {
        $this->personera = $this->crearCandidato('Personera Uno');
        $this->contralor = $this->crearCandidato('Contralor Uno', $this->cargo('Contralor'));
        $this->blanco = $this->crearCandidato('Blanco de contralor', $this->cargo('Contralor'));
        $this->crearEstudiante('1001');
    }

    public function testUnSoloEnvioGuardaUnVotoPorCargoYUnSufragante(): void
    {
        $this->prepararDosCargos();
        $this->identificarse('1001');
        $formulario = $this->cliente->request('GET', '/tarjeton')->filter('form')->form(self::papeleta($this->personera, $this->contralor));
        $this->cliente->submit($formulario);
        self::assertSelectorTextContains('body', 'Tus votos han sido registrados');
        $this->cliente->submit($formulario);
        self::assertSelectorTextContains('body', 'Tus votos ya quedaron registrados');

        self::assertSame(1, $this->contar(Sufragante::class));
        self::assertEqualsCanonicalizing(
            ['Personera Uno', 'Contralor Uno'],
            array_map(static fn (Voto $v) => $v->getCandidato()->getNombre(), $this->em()->getRepository(Voto::class)->findAll()),
        );
    }

    public static function enviosIncompletos(): iterable
    {
        yield 'falta un cargo' => [static fn ($p, $c, $b) => [[$p, $p]]];
        yield 'nada' => [static fn () => []];
        yield 'opción del otro cargo' => [static fn ($p, $c, $b) => [[$p, $c], [$c, $c]]];
        yield 'la misma opción en los dos' => [static fn ($p, $c, $b) => [[$p, $p], [$c, $p]]];
        yield 'dos opciones de un cargo' => [static fn ($p, $c, $b) => [[$p, $p], [$c, [$c, $b]]]];
        yield 'un cargo que no existe' => [static fn ($p, $c, $b) => [[$p, $p], [999, $c]]];
        yield 'un cargo de más' => [static fn ($p, $c, $b) => [[$p, $p], [$c, $c], [999, $b]]];
    }

    /** Recibe pares [candidato del que se toma el cargo, opción enviada]. */
    #[DataProvider('enviosIncompletos')]
    public function testUnEnvioIncompletoNoGuardaNingunVotoYSePuedeRepetir(\Closure $envio): void
    {
        $this->prepararDosCargos();
        $this->identificarse('1001');
        $tarjeton = $this->cliente->request('GET', '/tarjeton');
        $opcion = static fn ($o) => \is_array($o) ? array_map(static fn ($c) => (string) $c->getId(), $o) : (string) $o->getId();
        $votos = [];
        foreach ($envio($this->personera, $this->contralor, $this->blanco) as [$cargo, $elegido]) {
            $votos[$cargo instanceof Candidato ? $cargo->getVotacion()->getId() : $cargo] = $opcion($elegido);
        }
        $this->cliente->request('POST', '/registrarvoto', [
            '_token' => $tarjeton->filter('[name="_token"]')->attr('value'),
            'ingreso' => $tarjeton->filter('[name="ingreso"]')->attr('value'),
            'votos' => $votos,
        ], [], ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertSelectorTextContains('body', 'No se ha registrado el voto, por favor intenta nuevamente');
        self::assertSame(0, $this->contar(Voto::class));
        self::assertSame(0, $this->contar(Sufragante::class));

        $this->votarPor($this->personera, $this->blanco);
        self::assertSame(2, $this->contar(Voto::class));
    }

    public function testSalirAntesDeConfirmarNoDejaVotosNiImpideVolver(): void
    {
        $this->prepararDosCargos();
        $this->identificarse('1001');
        $this->cliente->request('GET', '/tarjeton');
        $this->cliente->request('GET', '/');
        self::assertSame(0, $this->contar(Sufragante::class));

        $this->identificarse('1001');
        $this->votarPor($this->personera, $this->contralor);
        self::assertSame(2, $this->contar(Voto::class));
    }

    public function testElSegundoEnvioSimultaneoNoDejaNingunVotoDeMas(): void
    {
        $this->prepararDosCargos();
        $this->identificarse('1001');
        $formulario = $this->cliente->request('GET', '/tarjeton')->filter('form')->form(self::papeleta($this->personera, $this->contralor));
        // Otro equipo registra a la misma persona con este tarjetón todavía abierto.
        $em = $this->em();
        $em->persist((new Sufragante())->setEstudiante($em->getRepository(Estudiante::class)->findOneBy([])));
        $em->flush();

        $this->cliente->submit($formulario);

        self::assertSelectorTextContains('body', 'Ya habías votado');
        self::assertSame(0, $this->contar(Voto::class));
    }

    public function testUnCargoSinOpcionesNoSaleNiImpideVotar(): void
    {
        $candidato = $this->crearCandidato('Personera Uno');
        $this->cargo('Contralor');
        $this->crearEstudiante('1001');
        $this->identificarse('1001');
        $tarjeton = $this->cliente->request('GET', '/tarjeton');

        self::assertCount(1, $tarjeton->filter('.candidatos'));
        self::assertStringNotContainsString('Contralor', $tarjeton->text());
        $this->votarPor($candidato);
        self::assertSelectorTextContains('body', 'Tu voto ha sido registrado');
    }

    public function testCadaCargoTieneSuTarjetonYLaRevisionEmpiezaOculta(): void
    {
        $this->prepararDosCargos();
        $this->identificarse('1001');
        $tarjeton = $this->cliente->request('GET', '/tarjeton');

        self::assertSame(['Tarjetón 1 de 2 Personero', 'Tarjetón 2 de 2 Contralor'], $tarjeton->filter('[data-tarjeton] .tarjeton-cargo')->each(static fn ($t) => $t->text()));
        self::assertSame(['Contralor Uno', 'Blanco de contralor'], $tarjeton->filter('[data-tarjeton]')->eq(1)->filter('.candidate-name')->each(static fn ($n) => $n->text()));
        self::assertCount(1, $tarjeton->filter('#revision[hidden]'));
        self::assertCount(0, $tarjeton->filter('button:not([type])'));
    }

    /** Nombre guardado, otros cargos además de personero y título que se espera. */
    public static function titulos(): iterable
    {
        yield 'solo nombra uno' => ['Elección de personero', ['Contralor'], 'Elección de personero y contralor'];
        yield 'con otra forma' => ['ELECCION DE PERSONERÍA', ['Contralor'], 'Elección de personero y contralor'];
        yield 'tres cargos' => ['Elección de personero', ['Contralor', 'Representante estudiantil'], 'Elección de personero, contralor y representante estudiantil'];
        yield 'con artículo' => ['Elección de personero', ['El contralor'], 'Elección de personero y el contralor'];
        yield 'cargos parecidos' => ['Personero y representante de primaria', ['Representante de primaria', 'Representante de bachillerato'], 'Elección de personero, representante de primaria y representante de bachillerato'];
        yield 'ya los nombra a todos' => ['Personería y contraloría', ['Contralor'], 'Personería y contraloría'];
        yield 'no nombra ninguno' => ['Gobierno escolar', ['Contralor'], 'Gobierno escolar'];
        yield 'cargo escrito como elección' => ['Elección de personero', ['Elección de contralor'], 'Elección de personero y contralor'];
        yield 'nombre neutro y cargo escrito como elección' => ['Elecciones escolares', ['Elección de contralor'], 'Elecciones escolares'];
        yield 'solo cambia el número' => ['Personero y representante de 10', ['Representante de 10', 'Representante de 11'], 'Elección de personero, representante de 10 y representante de 11'];
        yield 'solo cambia una letra' => ['Personero y representante de la sede B', ['Representante de la sede A', 'Representante de la sede B'], 'Elección de personero, representante de la sede A y representante de la sede B'];
        yield 'un cargo dentro de otro' => ['Elección de vicepersonero', ['Vicepersonero'], 'Elección de personero y vicepersonero'];
        yield 'un solo cargo' => ['Elección de personero', [], 'Elección de personero'];
    }

    #[DataProvider('titulos')]
    public function testElTituloGeneralEsCiertoParaTodosLosCargos(string $guardado, array $otros, string $titulo): void
    {
        $elegidos = [$this->crearCandidato('Ana')];
        foreach ($otros as $otro) {
            $elegidos[] = $this->crearCandidato('Opción de '.$otro, $this->cargo($otro));
        }
        $this->crearEstudiante('1001');
        $actual = static::getContainer()->get(EleccionActual::class);
        $this->em()->persist($actual->entidad()->setNombre($guardado));
        $this->em()->flush();
        $anio = $actual->anio();

        $this->cliente->request('GET', '/');
        self::assertSelectorTextSame('.ingreso-eleccion', "$titulo $anio");
        $this->identificarse('1001');
        $this->cliente->request('GET', '/tarjeton');
        self::assertSelectorTextSame('.tarjeton-encabezado h2', "$titulo $anio");
        $this->votarPor(...$elegidos);
        self::assertSelectorTextSame('.ingreso-eleccion', "$titulo $anio");
        self::assertStringContainsString("$titulo $anio", static::getContainer()->get(ActaService::class)->html('apertura'));

        // El formulario sigue mostrando lo que escribió el administrador.
        $this->ingresarComoAdministrador();
        $this->cliente->request('GET', '/eleccion');
        self::assertInputValueSame('eleccion[nombre]', $guardado);
        self::assertSame($guardado !== $titulo, $this->cliente->getCrawler()->filter('.alert-info')->count() > 0);
    }

    public function testUnCargoSinOpcionesNoCambiaElTitulo(): void
    {
        $this->crearCandidato('Ana');
        $this->cargo('Contralor');

        self::assertSame('Elección de personero', static::getContainer()->get(EleccionActual::class)->nombre());
    }

    public function testConUnCargoNoHayPasosNiRevision(): void
    {
        $this->crearCandidato('Personera Uno');
        $this->crearEstudiante('1001');
        $this->identificarse('1001');
        $this->cliente->request('GET', '/tarjeton');

        self::assertSelectorNotExists('.tarjeton-cargo, #revision, #btnAnterior');
        self::assertSelectorTextNotContains('main', 'Personero');
    }

    public function testLaMesaHabilitaUnaVezParaTodosLosCargos(): void
    {
        $this->prepararDosCargos();
        static::getContainer()->get(MesaService::class)->exigir(true);
        $this->identificarse('1001');
        self::assertSelectorTextContains('body', 'Primero pasa por la mesa');

        $em = $this->em();
        $jurado = (new Usuario())->setEmail('jurado@example.com')->setNombre('Jurado')->setPassword('sin-uso')->setRoles(['ROLE_JURADO'])->setEstado(true);
        $em->persist($jurado);
        $em->flush();
        static::getContainer()->get(MesaService::class)->habilitar($em->getRepository(Estudiante::class)->findOneBy([]), $jurado);

        $this->identificarse('1001');
        $this->votarPor($this->personera, $this->contralor);
        self::assertSame(2, $this->contar(Voto::class));
        self::assertSame(['estudiantes' => 1, 'votaron' => 1], static::getContainer()->get(MesaService::class)->totales());
    }

    public function testElAdministradorCreaCambiaYEliminaCargos(): void
    {
        $this->fijarHorario('+1 hour', '+2 hours');
        $this->ingresarComoAdministrador();
        $this->cliente->request('GET', '/candidatos');
        self::assertSelectorNotExists('.cargo');

        $this->cliente->clickLink('Agregar otro cargo');
        $this->cliente->submitForm('Guardar', ['cargo[nombre]' => '  ']);
        self::assertSelectorTextContains('form', 'Escribe el nombre del cargo');
        $this->cliente->submitForm('Guardar', ['cargo[nombre]' => 'Personero']);
        self::assertSelectorTextContains('form', 'Ya hay un cargo con ese nombre');
        $this->cliente->submitForm('Guardar', ['cargo[nombre]' => 'Contralor']);
        $pagina = $this->cliente->followRedirect();
        self::assertSame(['Personero', 'Contralor'], $pagina->filter('.cargo h2')->each(static fn ($t) => $t->text()));

        // El voto en blanco queda en el cargo de su botón.
        $contralor = $this->cargo('Contralor')->getId();
        $this->cliente->submit($pagina->filter('.cargo')->eq(1)->selectButton('Agregar voto en blanco a Contralor')->form());
        self::assertSame($contralor, $this->em()->getRepository(Candidato::class)->findOneBy([])->getVotacion()->getId());
        $this->cliente->request('GET', '/candidatos/nuevo?cargo='.$contralor);
        self::assertSelectorTextContains('h1', 'Agregar candidato a Contralor');
        $this->cliente->request('GET', '/candidatos/nuevo?cargo=999');
        self::assertResponseStatusCodeSame(404);

        $this->cliente->request('GET', '/candidatos');
        $this->cliente->submitForm('Sí, eliminar Contralor y sus candidatos');
        self::assertSame(0, $this->contar(Candidato::class));
        self::assertSame(1, $this->contar(Votacion::class));
        $this->cliente->followRedirect();
        self::assertSelectorNotExists('.cargo');
    }

    public function testElNumeroSeRepiteEntreCargosPeroNoDentroDeUno(): void
    {
        $this->crearCandidato('Ana')->setNumero(1);
        $this->em()->flush();
        $validador = static::getContainer()->get('validator');

        self::assertCount(1, $validador->validate((new Candidato())->setVotacion($this->cargo())->setNombre('Beto')->setNumero(1)));
        self::assertCount(0, $validador->validate((new Candidato())->setVotacion($this->cargo('Contralor'))->setNombre('Beto')->setNumero(1)));
    }

    public function testConVotosOLaVotacionAbiertaNoSeTocanLosCargos(): void
    {
        $this->prepararDosCargos();
        $this->ingresarComoAdministrador();
        $contralor = $this->cargo('Contralor')->getId();

        foreach (['/candidatos/cargos/nuevo', '/candidatos/cargos/'.$contralor.'/editar'] as $ruta) {
            $this->cliente->request('GET', $ruta);
            self::assertResponseRedirects('/candidatos');
        }
        $this->cliente->request('POST', '/candidatos/cargos/'.$contralor.'/eliminar');
        self::assertSame(2, $this->contar(Votacion::class));
        $this->cliente->request('GET', '/candidatos');
        self::assertSelectorNotExists('.cargo button, a[href="/candidatos/cargos/nuevo"]');
    }

    public function testElPanelAvisaLoQueFaltaEnCadaCargoYQuienAspiraADos(): void
    {
        $this->crearCandidato('Ana')->setDocumento('1.001');
        $this->cargo('Contralor');
        $this->em()->flush();
        $this->ingresarComoAdministrador();

        $this->cliente->request('GET', '/panel');
        self::assertSelectorTextContains('.admin-contenido', 'Candidatos a Contralor 0');
        self::assertSelectorTextContains('.admin-contenido', 'este cargo no sale en la votación');
        self::assertSelectorNotExists('.alert-warning');

        $this->crearCandidato('Ana', $this->cargo('Contralor'))->setDocumento('1001');
        $this->em()->flush();
        foreach (['/panel', '/candidatos'] as $ruta) {
            $this->cliente->request('GET', $ruta);
            self::assertSelectorTextContains('.alert-warning', 'Ana: aspira a más de un cargo');
        }
    }
}
