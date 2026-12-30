<?php

namespace App\Tests\Funcional;

use App\Entity\Usuario;
use App\Repository\UsuarioRepository;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class SeguridadTest extends CasoFuncional
{
    private const CONTRASENA = 'una-clave-larga';

    public function testNoHayRegistroPublico(): void
    {
        $this->cliente->request('GET', '/registro');

        self::assertResponseStatusCodeSame(404);
    }

    public function testElComandoCreaUnAdministradorQuePuedeIngresar(): void
    {
        self::assertSame(Command::SUCCESS, $this->crearAdministrador(self::CONTRASENA));

        $this->ingresar(self::CONTRASENA);
        self::assertResponseRedirects('/participacion');
    }

    public function testElComandoRechazaContrasenasCortas(): void
    {
        self::assertSame(Command::FAILURE, $this->crearAdministrador('corta'));
        self::assertSame(0, $this->contar(Usuario::class));
    }

    public function testUnaCuentaInactivaNoPuedeIngresar(): void
    {
        $this->crearAdministrador(self::CONTRASENA);
        static::getContainer()->get(UsuarioRepository::class)->findOneBy([])->setEstado(false);
        $this->em()->flush();

        $this->ingresar(self::CONTRASENA);
        self::assertResponseRedirects('/login');
        $this->cliente->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'inactiva');
    }

    public function testSeLimitanLosIntentosFallidos(): void
    {
        static::getContainer()->get('cache.rate_limiter')->clear();
        $this->crearAdministrador(self::CONTRASENA);

        for ($i = 0; $i < 5; ++$i) {
            $this->ingresar('equivocada');
        }
        // Ni siquiera la contraseña correcta entra mientras dura el bloqueo.
        $this->ingresar(self::CONTRASENA);
        self::assertResponseRedirects('/login');
        static::getContainer()->get('cache.rate_limiter')->clear();
    }

    public function testVisitarLaPortadaNoCierraLaSesionDelAdministrador(): void
    {
        $this->ingresarComoAdministrador();
        $this->cliente->request('GET', '/');
        $this->cliente->request('GET', '/participacion');

        self::assertResponseIsSuccessful();
    }

    public function testLosResultadosSeVenSoloDespuesDelCierre(): void
    {
        $this->crearCandidato('Candidata Uno');
        $this->crearEstudiante('1001');
        $this->ingresarComoAdministrador();

        $this->cliente->request('GET', '/resultados');
        self::assertSelectorTextNotContains('body', 'Candidata Uno');

        $this->fijarHorario('-2 hours', '-1 hour');
        $this->cliente->request('GET', '/resultados');
        self::assertSelectorTextContains('body', 'Candidata Uno');
    }

    public function testLosCodigosNoSalenAOtrosSitios(): void
    {
        $this->crearEstudiante('1001');
        $this->ingresarComoAdministrador();
        $this->cliente->request('GET', '/qr');

        self::assertSelectorExists('[data-qr="1001-'.$this->codigoDe('1001').'"]');
        self::assertStringNotContainsString('chart.googleapis.com', $this->cliente->getResponse()->getContent());
    }

    public function testLasRespuestasLlevanCabecerasDeSeguridad(): void
    {
        $this->cliente->request('GET', '/');

        self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHasHeader('Content-Security-Policy');
    }

    private function crearAdministrador(string $contrasena): int
    {
        $comando = new CommandTester((new Application(static::$kernel))->find('app:crear-administrador'));
        $comando->setInputs([$contrasena]);

        return $comando->execute(['email' => 'rectoria@example.com', 'nombre' => 'Rectoría']);
    }

    private function ingresar(string $contrasena): void
    {
        $pagina = $this->cliente->request('GET', '/login');
        $this->cliente->submit($pagina->filter('form')->form(['email' => 'rectoria@example.com', 'password' => $contrasena]));
    }
}
