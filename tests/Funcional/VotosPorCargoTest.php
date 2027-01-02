<?php

namespace App\Tests\Funcional;

use App\Entity\Candidato;
use App\Entity\Estudiante;
use App\Entity\Sufragante;
use App\Entity\Usuario;
use App\Entity\Votacion;
use App\Entity\Voto;
use App\Service\MesaService;
use App\Service\TarjetonService;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Lo que no puede fallar con varios cargos: todos los votos o ninguno, el secreto y los permisos.
 */
final class VotosPorCargoTest extends CasoFuncional
{
    private Candidato $personera;
    private Candidato $contralor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->personera = $this->crearCandidato('Personera Uno');
        $this->contralor = $this->crearCandidato('Contralor Uno', $this->cargo('Contralor'));
        $this->crearEstudiante('1001');
    }

    public function testSiFallaElGuardadoNoQuedaNingunVoto(): void
    {
        $tarjeton = $this->abrirTarjeton('1001');
        $conexion = $this->em()->getConnection();
        $conexion->executeStatement('ALTER TABLE sufragante RENAME TO sufragante_aparte');

        $this->cliente->submit($tarjeton->filter('form')->form(self::papeleta($this->personera, $this->contralor)));

        self::assertResponseStatusCodeSame(500);
        $this->em()->getConnection()->executeStatement('ALTER TABLE sufragante_aparte RENAME TO sufragante');
        $this->comprobarVotos(0, 0);
    }

    public function testUnEstudianteRetiradoAlConfirmarNoDejaVotos(): void
    {
        $em = $this->em();
        if ($em->getConnection()->getDatabasePlatform() instanceof SqlitePlatform) {
            $em->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        }
        $estudiante = $em->getRepository(Estudiante::class)->findOneBy([]);
        $elegidos = [$em->find(Candidato::class, $this->personera->getId()), $em->find(Candidato::class, $this->contralor->getId())];
        $em->getConnection()->executeStatement('DELETE FROM estudiante');

        try {
            static::getContainer()->get(TarjetonService::class)->registrar($estudiante, $elegidos);
            self::fail('Debe rechazarse.');
        } catch (ForeignKeyConstraintViolationException) {
        }
        self::assertSame([0, 0], [(int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM voto'), (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM sufragante')]);
    }

    public function testElCierreAMitadDelTarjetonNoGuardaNingunCargo(): void
    {
        $formulario = $this->abrirTarjeton('1001')->filter('form')->form(self::papeleta($this->personera, $this->contralor));
        $this->fijarHorario('-2 hours', '-1 hour');
        $this->cliente->submit($formulario);

        self::assertSelectorTextContains('body', 'La votación no está abierta');
        $this->comprobarVotos(0, 0);
    }

    public function testLaMesaPuedeAnularAntesDeConfirmar(): void
    {
        $formulario = $this->abrirTarjeton('1001')->filter('form')->form(self::papeleta($this->personera, $this->contralor));
        static::getContainer()->get(MesaService::class)->exigir(true);
        $this->cliente->submit($formulario);

        self::assertSelectorTextContains('body', 'Pasa por la mesa de jurados');
        $this->comprobarVotos(0, 0);
    }

    public function testElTarjetonDeOtroIngresoNoVotaEnNingunCargo(): void
    {
        $this->crearEstudiante('1002', 'Beto');
        $deLaPrimera = $this->abrirTarjeton('1001')->filter('form')->form(self::papeleta($this->personera, $this->contralor));
        $this->abrirTarjeton('1002');
        $this->cliente->submit($deLaPrimera);

        self::assertSelectorTextContains('body', 'No se ha registrado el voto');
        $this->comprobarVotos(0, 0);
    }

    public function testReenviarNoCuentaDosVecesNingunCargo(): void
    {
        $formulario = $this->abrirTarjeton('1001')->filter('form')->form(self::papeleta($this->personera, $this->contralor));
        $this->cliente->submit($formulario);
        $this->cliente->submit($formulario);

        self::assertSelectorTextContains('body', 'registrado');
        self::assertSelectorTextNotContains('body', 'No se ha registrado');
        $this->comprobarVotos(1, 1);

        // Con otro ingreso tampoco.
        $this->identificarse('1001');
        self::assertResponseRedirects('/confirmacion');
        $this->comprobarVotos(1, 1);
    }

    /** @return iterable<string, array{mixed}> */
    public static function formasInesperadas(): iterable
    {
        yield 'texto en vez de lista' => ['1'];
        yield 'lista sin cargos' => [static fn (string $p, string $c) => [$p, $c]];
        yield 'cargo repetido con otra escritura' => [static fn (string $p, string $c, int $vp, int $vc) => [$vp => $p, '0'.$vp => $p]];
        yield 'opción con ceros' => [static fn (string $p, string $c, int $vp, int $vc) => [$vp => $p, $vc => '0'.$c]];
        yield 'opción con espacios' => [static fn (string $p, string $c, int $vp, int $vc) => [$vp => $p, $vc => $c.' ']];
        yield 'opción vacía' => [static fn (string $p, string $c, int $vp, int $vc) => [$vp => $p, $vc => '']];
        yield 'listas anidadas' => [static fn (string $p, string $c, int $vp, int $vc) => [$vp => ['a' => ['b' => $p]], $vc => $c]];
    }

    #[DataProvider('formasInesperadas')]
    public function testUnEnvioConOtraFormaNoGuardaNadaNiDaError(mixed $votos): void
    {
        $tarjeton = $this->abrirTarjeton('1001');
        if ($votos instanceof \Closure) {
            $votos = $votos((string) $this->personera->getId(), (string) $this->contralor->getId(), $this->personera->getVotacion()->getId(), $this->contralor->getVotacion()->getId());
        }
        $this->cliente->request('POST', '/registrarvoto', [
            '_token' => $tarjeton->filter('[name="_token"]')->attr('value'),
            'ingreso' => $tarjeton->filter('[name="ingreso"]')->attr('value'),
            'votos' => $votos,
        ], [], ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'No se ha registrado el voto');
        $this->comprobarVotos(0, 0);
    }

    public function testLoElegidoNoQuedaEnLaSesionNiSeUneEnLaBase(): void
    {
        $tarjeton = $this->abrirTarjeton('1001');
        $permitidos = ['estudiante', 'ingreso', 'voto_registrado', 'confirmacion'];
        // Un envío rechazado tampoco debe dejar rastro de lo que se eligió.
        $this->cliente->request('POST', '/registrarvoto', [
            '_token' => $tarjeton->filter('[name="_token"]')->attr('value'),
            'ingreso' => $tarjeton->filter('[name="ingreso"]')->attr('value'),
            'votos' => [$this->personera->getVotacion()->getId() => (string) $this->personera->getId()],
        ], [], ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertSame([], array_diff($this->datosDeLaSesion(), $permitidos));

        $this->votarPor($this->personera, $this->contralor);
        $this->comprobarVotos(1, 1);
        self::assertSame(['voto_registrado'], array_values($this->datosDeLaSesion()));

        $esquema = $this->em()->getConnection()->createSchemaManager();
        self::assertEqualsCanonicalizing(['id', 'candidato_id'], array_keys($esquema->listTableColumns('voto')));
        self::assertEqualsCanonicalizing(['id', 'estudiante_id'], array_keys($esquema->listTableColumns('sufragante')));
    }

    public function testLaParticipacionCuentaPersonasYNoVotos(): void
    {
        $this->crearEstudiante('1002', 'Beto');
        $this->abrirTarjeton('1001');
        $this->votarPor($this->personera, $this->contralor);
        $this->ingresarComoAdministrador();

        foreach (['/panel' => 'Han votado 1 (50,0 %)', '/participacion' => 'Han votado 1 de 2', '/mesa' => '1 de 2'] as $ruta => $texto) {
            $this->cliente->request('GET', $ruta);
            self::assertSelectorTextContains('main', $texto);
        }
    }

    public function testAntesDelCierreNingunCargoMuestraResultadosAunqueFigurePublicado(): void
    {
        $this->abrirTarjeton('1001');
        $this->votarPor($this->personera, $this->contralor);
        $this->cargo('Contralor')->setPublicada(new \DateTimeImmutable('+1 day'));
        $this->em()->flush();
        $this->ingresarComoAdministrador();
        $consulta = '?cargo='.$this->contralor->getVotacion()->getId();

        foreach (['/resultados/excel' => '/resultados', '/actas/cierre' => '/actas', '/escrutinio/excel' => '/escrutinio'] as $ruta => $regreso) {
            $this->cliente->request('GET', $ruta.$consulta);
            self::assertResponseRedirects($regreso);
        }
        foreach (['/resultados', '/escrutinio'] as $ruta) {
            $this->cliente->request('GET', $ruta);
            self::assertSelectorTextNotContains('main', 'Contralor Uno');
        }
    }

    public function testSoloElAdministradorManejaLosCargosYConToken(): void
    {
        $this->fijarHorario('+1 hour', '+2 hours');
        $contralor = $this->contralor->getVotacion()->getId();
        $rutas = [['GET', '/candidatos/cargos/nuevo'], ['GET', "/candidatos/cargos/$contralor/editar"], ['POST', "/candidatos/cargos/$contralor/eliminar"], ['POST', '/candidatos/en-blanco']];
        foreach ($rutas as [$metodo, $ruta]) {
            $this->cliente->request($metodo, $ruta);
            self::assertResponseRedirects('/login');
        }
        foreach (['ROLE_JURADO', 'ROLE_OBSERVADOR'] as $rol) {
            $usuario = (new Usuario())->setEmail($rol.'@example.com')->setNombre($rol)->setPassword('sin-uso')->setRoles([$rol])->setEstado(true);
            $this->em()->persist($usuario);
            $this->em()->flush();
            $this->cliente->loginUser($usuario);
            foreach ($rutas as [$metodo, $ruta]) {
                $this->cliente->request($metodo, $ruta);
                self::assertResponseStatusCodeSame(403);
            }
        }

        $this->ingresarComoAdministrador();
        $this->cliente->request('POST', "/candidatos/cargos/$contralor/eliminar");
        $this->cliente->request('POST', "/candidatos/cargos/$contralor/eliminar", ['_token' => 'falso']);
        self::assertSame([2, 2], [$this->contar(Votacion::class), $this->contar(Candidato::class)]);
    }

    public function testEliminarUnCargoNoTocaElOtroYSiempreQuedaUno(): void
    {
        $this->fijarHorario('+1 hour', '+2 hours');
        $this->ingresarComoAdministrador();
        $pagina = $this->cliente->request('GET', '/candidatos');
        $eliminarPersonero = $pagina->selectButton('Sí, eliminar Personero y sus candidatos')->form();
        $this->cliente->submit($pagina->selectButton('Sí, eliminar Contralor y sus candidatos')->form());
        // La página seguía abierta con los dos cargos.
        $this->cliente->submit($eliminarPersonero);
        $this->cliente->followRedirect();

        self::assertSelectorTextContains('.alert-danger', 'Debe quedar al menos un cargo');
        self::assertSame(['Personera Uno'], array_map(static fn (Candidato $c) => $c->getNombre(), $this->em()->getRepository(Candidato::class)->findAll()));
    }

    public function testUnCargoSinVotosNoSePublicaAunqueElOtroLosTenga(): void
    {
        $this->em()->persist((new Voto())->setCandidato($this->personera));
        $this->em()->flush();
        $this->fijarHorario('-2 hours', '-1 hour');
        $this->ingresarComoAdministrador();
        $token = $this->cliente->request('GET', '/resultados')->filter('form[action="/resultados/publicar"] [name="_token"]')->attr('value');

        $this->cliente->request('POST', '/resultados/publicar', ['_token' => $token, 'publicar' => '1', 'cargo' => (string) $this->contralor->getVotacion()->getId()], [], ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertNull($this->cargo('Contralor')->getPublicada());
        $this->cliente->request('GET', '/escrutinio');
        self::assertSelectorTextNotContains('main', 'Contralor Uno');
    }

    public function testConVotosNoSeCambianLosCargosAunqueLaPaginaSiguieraAbierta(): void
    {
        $this->fijarHorario('+1 hour', '+2 hours');
        $this->ingresarComoAdministrador();
        $pagina = $this->cliente->request('GET', '/candidatos');
        $eliminar = $pagina->selectButton('Sí, eliminar Contralor y sus candidatos')->form();
        $enBlanco = $pagina->selectButton('Agregar voto en blanco a Contralor')->form();
        $nuevo = $this->cliente->request('GET', '/candidatos/cargos/nuevo')->selectButton('Guardar')->form(['cargo[nombre]' => 'Cabildante']);

        // Con la votación abierta, y después del cierre con votos de otro cargo.
        $this->fijarHorario('-1 hour', '+1 hour');
        array_map($this->cliente->submit(...), [$eliminar, $enBlanco, $nuevo]);
        $this->em()->persist((new Voto())->setCandidato($this->em()->find(Candidato::class, $this->personera->getId())));
        $this->em()->flush();
        $this->fijarHorario('-2 hours', '-1 hour');
        array_map($this->cliente->submit(...), [$eliminar, $enBlanco, $nuevo]);

        self::assertSame([2, 2], [$this->contar(Votacion::class), $this->contar(Candidato::class)]);
    }

    public function testCadaCargoTieneUnSoloVotoEnBlanco(): void
    {
        $this->fijarHorario('+1 hour', '+2 hours');
        $this->ingresarComoAdministrador();
        $pagina = $this->cliente->request('GET', '/candidatos');
        foreach (['Personero', 'Contralor', 'Contralor'] as $cargo) {
            $this->cliente->submit($pagina->selectButton('Agregar voto en blanco a '.$cargo)->form());
        }

        $blancos = $this->em()->getRepository(Candidato::class)->findBy(['enBlanco' => true]);
        self::assertSame(['Personero', 'Contralor'], array_map(static fn (Candidato $c) => $c->getVotacion()->getNombre(), $blancos));
    }

    private function abrirTarjeton(string $documento): Crawler
    {
        $this->identificarse($documento);
        self::assertResponseRedirects('/tarjeton');

        return $this->cliente->followRedirect();
    }

    /** @return list<string> Nombres de lo guardado en la sesión, sin lo propio de Symfony */
    private function datosDeLaSesion(): array
    {
        return array_values(array_filter(array_keys($this->cliente->getRequest()->getSession()->all()), static fn (string $n) => !str_starts_with($n, '_')));
    }

    private function comprobarVotos(int $porCargo, int $sufragantes): void
    {
        $conteo = [];
        foreach ([$this->personera, $this->contralor] as $candidato) {
            $conteo[] = $this->em()->getRepository(Voto::class)->count(['candidato' => $candidato->getId()]);
        }
        self::assertSame([$porCargo, $porCargo, $sufragantes, 2 * $porCargo], [...$conteo, $this->contar(Sufragante::class), $this->contar(Voto::class)]);
    }
}
