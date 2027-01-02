<?php

namespace App\Tests\Funcional;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Uid\Uuid;

/**
 * Actualiza una base de la versión de un solo cargo que ya tiene datos.
 */
final class MigracionConDatosTest extends KernelTestCase
{
    /** Última migración antes de que existieran los cargos. */
    private const UN_SOLO_CARGO = 'DoctrineMigrations\Version20270102020500';

    protected function setUp(): void
    {
        $this->vaciar();
        $this->migrar(self::UN_SOLO_CARGO);
    }

    protected function tearDown(): void
    {
        $this->vaciar();
        parent::tearDown();
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function instalaciones(): iterable
    {
        yield 'con votos y resultados publicados' => [true, true];
        yield 'configurada con variables de entorno' => [false, true];
        yield 'configurada y sin candidatos' => [true, false];
        yield 'recién instalada' => [false, false];
    }

    #[DataProvider('instalaciones')]
    public function testNoSePierdeNiCambiaNada(bool $eleccion, bool $candidatos): void
    {
        $this->sembrar($eleccion, $candidatos);
        $antes = $this->fotografia();

        $this->migrar('latest');
        self::assertSame($antes, $this->fotografia());
        $this->ejecutar(['command' => 'doctrine:schema:validate']);
        self::assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM votacion'));
        self::assertSame(\count($antes['candidatos']), (int) $this->db()->fetchOne('SELECT COUNT(*) FROM candidato c JOIN votacion v ON v.id = c.votacion_id'));

        $this->migrar(self::UN_SOLO_CARGO);
        self::assertSame($antes, $this->fotografia());
        $this->migrar('latest');
        self::assertSame($antes, $this->fotografia());
    }

    private function sembrar(bool $eleccion, bool $candidatos): void
    {
        $db = $this->db();
        if ($eleccion) {
            $db->insert('eleccion', ['institucion' => 'Colegio', 'nombre' => 'Elección de personero', 'anio' => 2027, 'inicio' => '2027-02-10 07:00:00', 'fin' => '2027-02-10 15:00:00', 'publicada' => '2027-02-10 16:00:00', 'propuestas_publicadas' => 1, 'exige_mesa' => 1]);
        }
        if (!$candidatos) {
            return;
        }
        $db->insert('sede', ['id' => 1, 'nombre' => 'Norte']);
        $db->insert('grado', ['id' => 1, 'nombre' => '11', 'sede_id' => 1]);
        $db->insert('grupo', ['id' => 1, 'nombre' => '11A', 'grado_id' => 1]);
        foreach (range(1, 6) as $n) {
            $db->insert('estudiante', ['id' => $n, 'nombre' => "Estudiante $n", 'documento' => "100$n", 'grupo_id' => 1]);
        }
        // Identificadores con saltos, como quedan después de eliminar candidatos.
        $db->insert('candidato', ['id' => 3, 'nombre' => 'Ana Ñáñez', 'documento' => '1001', 'numero' => 2, 'eslogan' => 'Lema', 'imagen' => 'ana.webp', 'en_blanco' => 0, 'propuestas' => "Una\nDos"]);
        $db->insert('candidato', ['id' => 7, 'nombre' => 'Beto', 'numero' => 1, 'en_blanco' => 0]);
        $db->insert('candidato', ['id' => 9, 'nombre' => 'Voto en blanco', 'en_blanco' => 1]);
        $binario = $db->getDatabasePlatform()->hasNativeGuidType() ? 'toRfc4122' : 'toBinary';
        foreach ([3, 3, 7, 9] as $n => $candidato) {
            $db->insert('voto', ['id' => Uuid::v4()->$binario(), 'candidato_id' => $candidato]);
            $db->insert('sufragante', ['estudiante_id' => $n + 1]);
        }
        $db->insert('eleccion_anterior', ['institucion' => 'Colegio', 'nombre' => 'Elección de personero', 'anio' => 2026, 'inicio' => '2026-02-10 07:00:00', 'fin' => '2026-02-10 15:00:00', 'estudiantes' => 6, 'votantes' => 5, 'resultados' => '[{"numero":1,"nombre":"Zoe","votos":5}]']);
    }

    /** @return array<string, list<array<string, mixed>>> Las columnas de la versión de un solo cargo. */
    private function fotografia(): array
    {
        $foto = [];
        foreach ([
            'candidatos' => 'SELECT id, nombre, documento, numero, eslogan, imagen, en_blanco, propuestas FROM candidato ORDER BY id',
            'votos' => 'SELECT candidato_id, COUNT(*) AS votos FROM voto GROUP BY candidato_id ORDER BY candidato_id',
            'claves de los votos' => 'SELECT HEX(id) AS id, candidato_id FROM voto ORDER BY id',
            'sufragantes' => 'SELECT id, estudiante_id FROM sufragante ORDER BY id',
            'elección' => 'SELECT institucion, nombre, anio, inicio, fin, exige_mesa, propuestas_publicadas FROM eleccion ORDER BY id',
            'anteriores' => 'SELECT institucion, nombre, anio, inicio, fin, estudiantes, votantes, resultados FROM eleccion_anterior ORDER BY id',
        ] as $dato => $consulta) {
            $foto[$dato] = $this->db()->fetchAllAssociative($consulta);
        }

        // Con cargos, la fecha de publicación es la del primero.
        $conCargos = $this->db()->createSchemaManager()->tablesExist(['votacion']);
        $foto['publicada'] = $foto['elección'] ? $this->db()->fetchOne('SELECT publicada FROM '.($conCargos ? 'votacion' : 'eleccion').' ORDER BY id') : null;

        return $foto;
    }

    private function migrar(string $version): void
    {
        $this->ejecutar(['command' => 'doctrine:migrations:migrate', 'version' => $version]);
    }

    private function db(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }

    private function vaciar(): void
    {
        self::ensureKernelShutdown();
        self::bootKernel();
        (new SchemaTool(self::getContainer()->get(EntityManagerInterface::class)))->dropDatabase();
    }

    /** @param array<string, string> $orden */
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
