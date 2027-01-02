<?php

namespace App\Tests\Funcional;

use App\Entity\Candidato;
use App\Entity\Eleccion;
use App\Entity\EleccionAnterior;
use App\Entity\Estudiante;
use App\Entity\Grupo;
use App\Entity\Sede;
use App\Entity\Sufragante;
use App\Entity\Usuario;
use App\Entity\Voto;
use App\Service\EleccionActual;
use App\Service\PrepararEleccionService;
use PHPUnit\Framework\Attributes\DataProvider;

final class PrepararEleccionTest extends CasoFuncional
{
    private const CLAVE = 'una-clave-de-prueba';

    public function testBorraLosVotosYConservaLosTotales(): void
    {
        $this->terminarUnaEleccion();

        $this->enviar();

        self::assertResponseRedirects('/panel');
        self::assertSame([0, 0, 1, 0, 0, 0], array_map($this->contar(...), [Voto::class, Sufragante::class, Candidato::class, Estudiante::class, Grupo::class, Sede::class]));
        self::assertTrue($this->em()->getRepository(Candidato::class)->findOneBy([])->isEnBlanco());

        $this->cliente->request('GET', '/eleccion/anteriores');
        self::assertSelectorTextContains('main', 'Votaron 1 de 2 estudiantes');
        self::assertSelectorTextContains('tbody tr:nth-child(1)', 'Ana Candidata1');
        self::assertSelectorTextContains('tbody tr:nth-child(2)', 'Voto en blanco0');

        // Si se repite, no se archiva una elección vacía.
        $this->enviar(['confirmacion' => 'BORRAR 2050']);
        self::assertResponseRedirects('/panel');
        self::assertSame(1, $this->contar(EleccionAnterior::class));
    }

    public function testSePuedeVolverAVotarConLosMismosEstudiantesYCandidatos(): void
    {
        $candidata = $this->terminarUnaEleccion();
        $codigoAnterior = $this->codigoDe('1001');

        $this->enviar(['estudiantes' => '0', 'candidatos' => '0']);

        self::assertResponseRedirects('/panel');
        self::assertSame([2, 2], [$this->contar(Estudiante::class), $this->contar(Candidato::class)]);

        $eleccion = $this->em()->getRepository(Eleccion::class)->findOneBy([]);
        self::assertSame(2050, $eleccion->getAnio());
        $zona = new \DateTimeZone('America/Bogota');
        $eleccion->setInicio(new \DateTimeImmutable('-1 hour', $zona))->setFin(new \DateTimeImmutable('+1 hour', $zona));
        $this->em()->flush();
        static::getContainer()->get(EleccionActual::class)->reset();

        // El año cambió: el código impreso para la anterior ya no sirve.
        self::assertNotSame($codigoAnterior, $this->codigoDe('1001'));
        $this->identificarse('1001', $codigoAnterior);
        self::assertSame(0, $this->contar(Sufragante::class));
        $this->identificarse('1001');
        $this->votarPor($candidata);
        self::assertSame([1, 1], [$this->contar(Voto::class), $this->contar(Sufragante::class)]);
    }

    public function testConLaVotacionAbiertaNoSePuede(): void
    {
        $this->votarUnaVez();
        $this->ingresarConClave();

        foreach (['GET', 'POST'] as $metodo) {
            $this->cliente->request($metodo, '/eleccion/nueva');
            self::assertResponseRedirects('/eleccion');
        }

        try {
            static::getContainer()->get(PrepararEleccionService::class)->preparar($this->datosNuevos(), true, true);
            self::fail('Debe rechazarse.');
        } catch (\LogicException) {
        }
        self::assertSame([1, 1], [$this->contar(Voto::class), $this->contar(Sufragante::class)]);
    }

    /** @return iterable<string, array{array<string, ?string>, string}> */
    public static function enviosIncompletos(): iterable
    {
        yield 'sin frase' => [['confirmacion' => ''], 'Escribe la frase para confirmar.'];
        yield 'otra frase' => [['confirmacion' => 'BORRAR 1999'], 'La frase no coincide.'];
        yield 'otra contraseña' => [['contrasena' => 'equivocada'], 'La contraseña no es correcta.'];
        yield 'sin contraseña' => [['contrasena' => ''], 'La contraseña no es correcta.'];
        yield 'sin decidir los estudiantes' => [['estudiantes' => null], 'Elige una opción.'];
        yield 'sin decidir los candidatos' => [['candidatos' => null], 'Elige una opción.'];
        yield 'fecha pasada' => [['inicio' => '2020-03-01T07:00'], 'Elige una fecha futura'];
        yield 'cierre antes del inicio' => [['fin' => '2050-02-01T07:00'], 'El cierre debe ser posterior al inicio.'];
        yield 'token falso' => [['_token' => 'falso'], 'CSRF'];
    }

    #[DataProvider('enviosIncompletos')]
    public function testSinTodasLasConfirmacionesNoSeBorraNada(array $cambios, string $mensaje): void
    {
        $this->terminarUnaEleccion();

        $this->enviar($cambios);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', $mensaje);
        self::assertSame([1, 1, 2, 2, 0], array_map($this->contar(...), [Voto::class, Sufragante::class, Candidato::class, Estudiante::class, EleccionAnterior::class]));
    }

    public function testSiAlgoFallaNoSeBorraNada(): void
    {
        $this->terminarUnaEleccion();
        static::getContainer()->get('event_dispatcher')->addListener(
            PrepararEleccionService::EVENTO,
            static fn () => throw new \RuntimeException('Falla de prueba'),
        );

        try {
            static::getContainer()->get(PrepararEleccionService::class)->preparar($this->datosNuevos(), true, true);
            self::fail('Debe fallar.');
        } catch (\RuntimeException $e) {
            self::assertSame('Falla de prueba', $e->getMessage());
        }

        self::ensureKernelShutdown();
        self::bootKernel();
        self::assertSame([1, 1, 2, 2, 0], array_map($this->contar(...), [Voto::class, Sufragante::class, Candidato::class, Estudiante::class, EleccionAnterior::class]));
    }

    public function testSoloElAdministradorPuede(): void
    {
        $this->ingresarConClave('ROLE_JURADO');

        foreach (['/eleccion/nueva', '/eleccion/anteriores'] as $ruta) {
            $this->cliente->request('GET', $ruta);
            self::assertResponseStatusCodeSame(403);
        }
    }

    private function votarUnaVez(): Candidato
    {
        $this->crearEstudiante('1001');
        $this->crearEstudiante('1002', 'Luis');
        $candidata = $this->crearCandidato('Ana Candidata')->setNumero(1);
        $this->em()->persist(Candidato::votoEnBlanco($this->cargo()));
        $this->em()->flush();
        $this->identificarse('1001');
        $this->votarPor($candidata);
        self::assertSame(1, $this->contar(Voto::class));

        return $candidata;
    }

    private function terminarUnaEleccion(): Candidato
    {
        $candidata = $this->votarUnaVez();
        $this->fijarHorario('-3 hours', '-1 minute');
        self::ensureKernelShutdown();
        $this->cliente = static::createClient();
        $this->ingresarConClave();

        return $candidata;
    }

    private function ingresarConClave(string $rol = 'ROLE_ADMIN'): void
    {
        $usuario = (new Usuario())->setEmail('clave@example.com')->setNombre('Administración')->setRoles([$rol])->setEstado(true);
        $usuario->setPassword(static::getContainer()->get('security.user_password_hasher')->hashPassword($usuario, self::CLAVE));
        $this->em()->persist($usuario);
        $this->em()->flush();
        $this->cliente->loginUser($usuario);
    }

    /** @param array<string, ?string> $cambios En las opciones, «1» borra y «0» conserva. */
    private function enviar(array $cambios = []): void
    {
        $pagina = $this->cliente->request('GET', '/eleccion/nueva');
        self::assertResponseIsSuccessful();
        $form = $pagina->filter('main form')->form();
        $valores = $cambios + [
            'nombre' => 'Elección de prueba',
            'anio' => '2050',
            'inicio' => '2050-03-01T07:00',
            'fin' => '2050-03-01T15:00',
            'candidatos' => '1',
            'estudiantes' => '1',
            'confirmacion' => 'BORRAR '.static::getContainer()->get(EleccionActual::class)->anio(),
            'contrasena' => self::CLAVE,
        ];
        foreach (array_filter($valores, is_string(...)) as $campo => $valor) {
            $form['preparar_eleccion['.$campo.']'] = $valor;
        }
        $this->cliente->submit($form);
    }

    private function datosNuevos(): Eleccion
    {
        return (new Eleccion())->setInstitucion('Colegio')->setNombre('Otra')->setAnio(2050)
            ->setInicio(new \DateTimeImmutable('2050-03-01 07:00'))->setFin(new \DateTimeImmutable('2050-03-01 15:00'));
    }
}
