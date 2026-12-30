<?php

namespace App\Tests\Funcional;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class OperacionTest extends CasoFuncional
{
    public function testLaRutaDeSaludConsultaLaBaseDeDatos(): void
    {
        $this->cliente->request('GET', '/salud');

        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString('{"estado":"ok"}', $this->cliente->getResponse()->getContent());
    }

    public function testLaVerificacionRechazaFechasQueNoExisten(): void
    {
        $_ENV['INICIO_VOTACION'] = $_SERVER['INICIO_VOTACION'] = '2024-02-30T07:00:00';
        $comando = new CommandTester((new Application(self::$kernel))->find('app:entorno:verificar'));

        self::assertSame(1, $comando->execute([]));
        self::assertStringContainsString('INICIO_VOTACION no es una fecha válida', $comando->getDisplay());
    }

    public function testLaCuentaRegresivaUsaLaHoraDeColombia(): void
    {
        $this->fijarHorario('+1 day', '+2 days');
        $portada = $this->cliente->request('GET', '/');

        self::assertStringEndsWith('-05:00', $portada->filter('#fechaCierre')->attr('data-fecha'));
    }
}
