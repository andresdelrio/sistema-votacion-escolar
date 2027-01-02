<?php

namespace App\Tests\Funcional;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Uid\Uuid;

final class MigracionesTest extends KernelTestCase
{
    public function testLasMigracionesDejanElEsquemaDeLasEntidades(): void
    {
        $this->vaciarBaseDeDatos();

        $this->ejecutar(['command' => 'doctrine:migrations:migrate']);
        $this->ejecutar(['command' => 'doctrine:schema:validate']);
        $this->ejecutar(['command' => 'doctrine:migrations:migrate', 'version' => 'first']);

        $this->vaciarBaseDeDatos();
    }

    public function testLaEleccionConfiguradaPasaASerElPrimerCargoSinPerderVotos(): void
    {
        $this->vaciarBaseDeDatos();
        $this->ejecutar(['command' => 'doctrine:migrations:migrate', 'version' => 'DoctrineMigrations\Version20270102020500']);
        $bd = $this->conexion();
        $bd->insert('eleccion', ['institucion' => 'Colegio', 'nombre' => 'Elección de personero', 'anio' => 2027, 'inicio' => '2027-02-10 07:00:00', 'fin' => '2027-02-10 14:00:00', 'publicada' => '2027-02-10 15:00:00']);
        $bd->insert('candidato', ['id' => 7, 'nombre' => 'Ana', 'numero' => 1]);
        $bd->insert('candidato', ['id' => 9, 'nombre' => 'Voto en blanco', 'en_blanco' => 1]);
        $bd->insert('voto', ['id' => Uuid::v4()->toBinary(), 'candidato_id' => 7]);

        $this->ejecutar(['command' => 'doctrine:migrations:migrate']);

        $bd = $this->conexion();
        $cargos = $bd->fetchAllAssociative('SELECT * FROM votacion');
        self::assertCount(1, $cargos);
        self::assertSame('Personero', $cargos[0]['nombre']);
        self::assertSame('2027-02-10 15:00:00', $cargos[0]['publicada']);
        self::assertEquals([7 => $cargos[0]['id'], 9 => $cargos[0]['id']], $bd->fetchAllKeyValue('SELECT id, votacion_id FROM candidato'));
        self::assertEquals(7, $bd->fetchOne('SELECT candidato_id FROM voto'));

        $this->vaciarBaseDeDatos();
    }

    public function testSinEleccionGuardadaTambienQuedaUnCargo(): void
    {
        $this->vaciarBaseDeDatos();
        $this->ejecutar(['command' => 'doctrine:migrations:migrate']);

        self::assertSame(['Personero'], $this->conexion()->fetchFirstColumn('SELECT nombre FROM votacion'));

        $this->vaciarBaseDeDatos();
    }

    public function testUnSimulacroAnteriorSeConservaSinCargos(): void
    {
        $this->vaciarBaseDeDatos();
        $this->ejecutar(['command' => 'doctrine:migrations:migrate', 'version' => 'DoctrineMigrations\Version20270102040100']);
        $this->conexion()->insert('simulacro', ['fin' => '2027-02-10 07:00:00']);

        $this->ejecutar(['command' => 'doctrine:migrations:migrate']);

        $simulacros = $this->conexion()->fetchAllAssociative('SELECT fin, cargos FROM simulacro');
        self::assertSame([['fin' => '2027-02-10 07:00:00', 'cargos' => null]], $simulacros);

        $this->vaciarBaseDeDatos();
    }

    public function testConVariosCargosNoSePuedeVolverAtras(): void
    {
        $this->vaciarBaseDeDatos();
        $this->ejecutar(['command' => 'doctrine:migrations:migrate']);
        $this->conexion()->insert('votacion', ['nombre' => 'Contralor']);

        self::ensureKernelShutdown();
        $aplicacion = new Application(self::bootKernel());
        $aplicacion->setAutoExit(false);
        $consola = new ApplicationTester($aplicacion);
        $consola->run(['command' => 'doctrine:migrations:migrate', 'version' => 'DoctrineMigrations\Version20270102020500', '--no-interaction' => true], ['capture_stderr_separately' => false]);

        self::assertNotSame(0, $consola->getStatusCode());
        self::assertStringContainsString('más de un cargo', $consola->getDisplay());
        $this->ejecutar(['command' => 'doctrine:schema:validate']);
        self::assertEquals(2, $this->conexion()->fetchOne('SELECT COUNT(*) FROM votacion'));

        $this->vaciarBaseDeDatos();
    }

    private function conexion(): Connection
    {
        self::ensureKernelShutdown();
        self::bootKernel();

        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }

    private function vaciarBaseDeDatos(): void
    {
        self::bootKernel();
        (new SchemaTool(self::getContainer()->get(EntityManagerInterface::class)))->dropDatabase();
    }

    /**
     * Cada orden usa un núcleo nuevo, como si se ejecutara por separado en la terminal.
     *
     * @param array<string, string> $orden
     */
    private function ejecutar(array $orden): void
    {
        self::ensureKernelShutdown();
        $aplicacion = new Application(self::bootKernel());
        $aplicacion->setAutoExit(false);
        $consola = new ApplicationTester($aplicacion);

        $consola->run($orden + ['--no-interaction' => true]);
        $consola->assertCommandIsSuccessful($consola->getDisplay());
    }
}
