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
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        (new SchemaTool($em))->dropDatabase();

        $aplicacion = new Application(self::$kernel);
        $aplicacion->setAutoExit(false);
        $consola = new ApplicationTester($aplicacion);

        $consola->run(['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $consola->assertCommandIsSuccessful($consola->getDisplay());

        $consola->run(['command' => 'doctrine:schema:validate']);
        $consola->assertCommandIsSuccessful($consola->getDisplay());

        $consola->run(['command' => 'doctrine:migrations:migrate', 'version' => 'first', '--no-interaction' => true]);
        $consola->assertCommandIsSuccessful($consola->getDisplay());

        (new SchemaTool($em))->dropDatabase();
    }
}
