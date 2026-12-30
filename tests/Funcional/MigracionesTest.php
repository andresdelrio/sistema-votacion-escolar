<?php

namespace App\Tests\Funcional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\ApplicationTester;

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
