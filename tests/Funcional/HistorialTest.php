<?php

namespace App\Tests\Funcional;

use App\Entity\Cambio;
use App\Entity\Candidato;
use App\Entity\Eleccion;
use App\Entity\Estudiante;
use App\Entity\Sufragante;
use App\Entity\Usuario;
use App\Repository\UsuarioRepository;
use App\Service\Estudiante\DBEstudianteService;
use App\Service\HistorialService;
use App\Service\PrepararEleccionService;

final class HistorialTest extends CasoFuncional
{
    public function testAnotaQuienCambioElHorarioConElValorAnteriorYElNuevo(): void
    {
        $this->guardarEleccion('2050-03-01 07:00', '2050-03-01 15:00');
        $this->ingresarComoAdministrador();

        $pagina = $this->cliente->request('GET', '/eleccion');
        $this->cliente->submit($pagina->filter('main form')->form(['eleccion[fin]' => '2050-03-01T16:30']));
        self::assertResponseRedirects('/eleccion');

        $ultimo = $this->ultimo();
        self::assertSame(['Cambió los datos de la elección', 'Administración', 'admin@example.com'], [$ultimo->getAccion(), $ultimo->getAutor(), $ultimo->getCorreo()]);
        self::assertEquals([HistorialService::dato('Cierre de la votación', '01/03/2050 15:00', '01/03/2050 16:30')], $ultimo->getCambios());

        $this->cliente->request('GET', '/historial');
        self::assertSelectorTextContains('tbody tr:first-child', 'de «01/03/2050 15:00» a «01/03/2050 16:30»');
        self::assertSelectorTextContains('tbody tr:first-child', 'admin@example.com');

        // Guardar sin cambiar nada no deja rastro.
        $antes = $this->contar(Cambio::class);
        $this->cliente->submit($this->cliente->request('GET', '/eleccion')->filter('main form')->form());
        self::assertResponseRedirects('/eleccion');
        self::assertSame($antes, $this->contar(Cambio::class));
    }

    public function testDeLasCuentasNuncaGuardaLaContrasena(): void
    {
        $this->ingresarComoAdministrador();
        $jurado = (new Usuario())->setEmail('jurado@example.com')->setNombre('Jurado')->setPassword('sin-uso')->setRol('ROLE_JURADO')->setEstado(true);
        $this->em()->persist($jurado);
        $this->em()->flush();

        $pagina = $this->cliente->request('GET', '/usuarios/'.$jurado->getId().'/editar');
        $form = $pagina->filter('main form')->form();
        $form['usuario[rol]'] = 'ROLE_OBSERVADOR';
        foreach ($form->all() as $campo) {
            if ('password' === $pagina->filter('[name="'.$campo->getName().'"]')->attr('type')) {
                $campo->setValue('una-clave-nueva-123');
            }
        }
        $this->cliente->submit($form);
        self::assertResponseRedirects('/usuarios');

        self::assertEquals([
            HistorialService::dato('Rol', 'Jurado', 'Observador'),
            HistorialService::dato('Contraseña'),
        ], $this->ultimo()->getCambios());
        $guardado = json_encode($this->em()->getConnection()->fetchAllAssociative('SELECT * FROM historial'), \JSON_UNESCAPED_SLASHES);
        self::assertStringNotContainsString('una-clave-nueva-123', $guardado);
        self::assertStringNotContainsString('$2y$', $guardado);
        self::assertStringNotContainsString('sin-uso', $guardado);
    }

    public function testAnotaLosCandidatosAgregadosCambiadosYEliminados(): void
    {
        $candidata = $this->crearCandidato('Ana')->setNumero(1);
        $this->em()->flush();
        $candidata->setEslogan('Por todos')->setDocumento('987654');
        $this->em()->flush();
        self::assertEquals([HistorialService::dato('Documento'), HistorialService::dato('Eslogan', null, 'Por todos')], $this->ultimo()->getCambios());

        $this->em()->remove($candidata);
        $this->em()->flush();

        $acciones = array_map(static fn (Cambio $c) => $c->getAccion(), $this->em()->getRepository(Cambio::class)->findBy([], ['id' => 'ASC']));
        self::assertSame(['Agregó un candidato', 'Cambió un candidato', 'Cambió un candidato', 'Eliminó un candidato'], $acciones);
        self::assertSame('Consola del servidor', $this->ultimo()->getAutor());
    }

    public function testAnotaLosEstudiantesSinSusDocumentos(): void
    {
        $servicio = static::getContainer()->get(DBEstudianteService::class);
        $dato = ['sede' => 'Norte', 'grado' => '6', 'grupo' => '6A', 'nombre' => 'Luis', 'documento' => '555001'];

        $servicio->guardar([$dato]);
        self::assertSame(['Inscribió a un estudiante', 'Luis'], [$this->ultimo()->getAccion(), $this->ultimo()->getSobre()]);

        $luis = $this->em()->getRepository(Estudiante::class)->findOneBy([]);
        $servicio->corregir($luis, ['nombre' => 'Luis Gil', 'documento' => '555002', 'grupo' => '6B'] + $dato);
        self::assertEquals([
            HistorialService::dato('Nombre', 'Luis', 'Luis Gil'),
            HistorialService::dato('Documento'),
            HistorialService::dato('Grupo', 'Norte / 6 / 6A', 'Norte / 6 / 6B'),
        ], $this->ultimo()->getCambios());

        $servicio->guardar([$dato, ['documento' => '555003'] + $dato]);
        self::assertSame(['Cargó una lista de estudiantes', null], [$this->ultimo()->getAccion(), $this->ultimo()->getSobre()]);

        $servicio->retirar($luis);
        self::assertSame('Retiró a un estudiante', $this->ultimo()->getAccion());
        self::assertSame(4, $this->contar(Cambio::class));
        self::assertStringNotContainsString('55500', json_encode($this->em()->getConnection()->fetchAllAssociative('SELECT * FROM historial')));
    }

    /** La hora de un registro así permitiría acercarse a quién emitió cada voto. */
    public function testVotarYHabilitarNoDejanRastro(): void
    {
        $estudiante = $this->crearEstudiante('1001');
        $candidata = $this->crearCandidato('Ana');
        $this->ingresarComoAdministrador();
        $antes = $this->contar(Cambio::class);

        $mesa = $this->cliente->request('POST', '/mesa', ['buscar' => '1001']);
        $this->cliente->submit($mesa->filter('form[action$="/habilitar"]')->form());
        $this->identificarse('1001');
        $this->votarPor($candidata);

        self::assertSame(1, $this->contar(Sufragante::class));
        self::assertSame($antes, $this->contar(Cambio::class));

        // Tampoco el intento de retirar a quien ya votó.
        $em = $this->em();
        static::getContainer()->get(DBEstudianteService::class)->retirar($em->find(Estudiante::class, $estudiante->getId()));
        self::assertSame($antes, $this->contar(Cambio::class));
    }

    public function testPrepararOtraEleccionConservaElHistorialSinNombresDeEstudiantes(): void
    {
        $this->guardarEleccion('2049-03-01 07:00', '2049-03-01 15:00');
        $servicio = static::getContainer()->get(DBEstudianteService::class);
        $servicio->guardar([['sede' => 'Norte', 'grado' => '6', 'grupo' => '6A', 'nombre' => 'Luis', 'documento' => '555001']]);
        $this->crearCandidato('Ana');
        $antes = $this->contar(Cambio::class);
        $nueva = (new Eleccion())->setInstitucion('Colegio')->setNombre('Personero')->setAnio(2050)
            ->setInicio(new \DateTimeImmutable('2050-03-01 07:00'))->setFin(new \DateTimeImmutable('2050-03-01 15:00'));

        $preparar = static::getContainer()->get(PrepararEleccionService::class);
        $preparar->preparar($nueva, false, false);
        self::assertSame('Luis', $this->delTema('estudiantes')->getSobre());

        $preparar->preparar($nueva, true, true);

        // Una sola anotación cada vez, aunque también se borraron candidatos y cambiaron las fechas.
        self::assertSame($antes + 2, $this->contar(Cambio::class));
        self::assertSame('Preparó otra elección', $this->ultimo()->getAccion());
        self::assertSame(0, $this->contar(Candidato::class));
        $this->em()->clear();
        $estudiante = $this->delTema('estudiantes');
        self::assertSame(['Inscribió a un estudiante', null, []], [$estudiante->getAccion(), $estudiante->getSobre(), $estudiante->getCambios()]);

        // Después se vuelve a anotar cada cambio.
        $this->crearCandidato('Eva');
        self::assertSame('Eva', $this->ultimo()->getSobre());
    }

    public function testRenovarElCifradoAlIngresarNoEsUnCambio(): void
    {
        $usuario = (new Usuario())->setEmail('viejo@example.com')->setNombre('Viejo')->setRoles(['ROLE_ADMIN'])->setEstado(true)
            ->setPassword(password_hash('una-clave-de-prueba', \PASSWORD_BCRYPT, ['cost' => 5]));
        $this->em()->persist($usuario);
        $this->em()->flush();
        $cifrada = $usuario->getPassword();

        $pagina = $this->cliente->request('GET', '/login');
        $this->cliente->submit($pagina->filter('form')->form(['email' => 'viejo@example.com', 'password' => 'una-clave-de-prueba']));

        $this->em()->clear();
        self::assertNotSame($cifrada, static::getContainer()->get(UsuarioRepository::class)->findOneBy([])->getPassword());
        self::assertSame('Creó una cuenta', $this->ultimo()->getAccion());
    }

    public function testFiltraYPaginaYSoloLoVeElAdministrador(): void
    {
        $this->cliente->request('GET', '/historial');
        self::assertResponseRedirects();

        $this->ingresarComoAdministrador();
        $historial = static::getContainer()->get(HistorialService::class);
        for ($i = 1; $i <= HistorialService::POR_PAGINA + 1; ++$i) {
            $historial->registrar('simulacro', 'Prueba '.$i);
        }
        $this->em()->flush();

        $pagina = $this->cliente->request('GET', '/historial?tema=simulacro');
        self::assertCount(HistorialService::POR_PAGINA, $pagina->filter('tbody tr'));
        $pagina = $this->cliente->click($pagina->selectLink('Más antiguos')->link());
        self::assertSame(1, $pagina->filter('tbody tr')->count());
        self::assertSelectorTextContains('tbody', 'Prueba 1');
        foreach (['?tema=nada', '?pagina=-4', '?pagina=999', '?pagina=abc', '?tema=cuentas'] as $consulta) {
            $this->cliente->request('GET', '/historial'.$consulta);
            self::assertResponseIsSuccessful($consulta);
        }

        $jurado = (new Usuario())->setEmail('j@example.com')->setNombre('J')->setPassword('x')->setRol('ROLE_JURADO')->setEstado(true);
        $this->em()->persist($jurado);
        $this->em()->flush();
        $this->cliente->loginUser($jurado);
        $this->cliente->request('GET', '/historial');
        self::assertResponseStatusCodeSame(403);
    }

    private function ultimo(): Cambio
    {
        return $this->em()->getRepository(Cambio::class)->findOneBy([], ['id' => 'DESC']);
    }

    private function delTema(string $tema): Cambio
    {
        return $this->em()->getRepository(Cambio::class)->findOneBy(['tema' => $tema], ['id' => 'DESC']);
    }

    private function guardarEleccion(string $inicio, string $fin): void
    {
        $this->em()->persist((new Eleccion())->setInstitucion('Colegio')->setNombre('Personero')->setAnio(2049)
            ->setInicio(new \DateTimeImmutable($inicio))->setFin(new \DateTimeImmutable($fin)));
        $this->em()->flush();
    }
}
