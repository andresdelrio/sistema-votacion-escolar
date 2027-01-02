<?php

namespace App\Tests\Funcional;

use App\Entity\Usuario;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Finder\Finder;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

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
        $this->omitirEnWindows();
        self::assertSame(Command::SUCCESS, $this->crearAdministrador(self::CONTRASENA));

        $this->ingresar(self::CONTRASENA);
        self::assertResponseRedirects('/panel');
    }

    public function testElComandoRechazaContrasenasCortas(): void
    {
        self::assertSame(Command::FAILURE, $this->crearAdministrador('corta'));
        self::assertSame(0, $this->contar(Usuario::class));
    }

    public function testUnaCuentaInactivaNoPuedeIngresar(): void
    {
        $this->guardarAdministrador(false);

        $this->ingresar(self::CONTRASENA);
        self::assertResponseRedirects('/login');
        $this->cliente->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'inactiva');
    }

    public function testSeLimitanLosIntentosFallidos(): void
    {
        static::getContainer()->get('cache.rate_limiter')->clear();
        $this->guardarAdministrador();

        for ($i = 0; $i < 5; ++$i) {
            $this->ingresar('equivocada');
        }
        // Ni siquiera la contraseña correcta entra mientras dura el bloqueo.
        $this->ingresar(self::CONTRASENA);
        self::assertResponseRedirects('/login');
        $this->cliente->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'intentos');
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
        // Sin esto, «atrás» muestra en un equipo compartido el voto o los códigos de quien lo usó antes.
        self::assertStringContainsString('no-store', $this->cliente->getResponse()->headers->get('Cache-Control'));
    }

    public function testElNavegadorSoloEjecutaArchivosPropios(): void
    {
        $this->cliente->request('GET', '/');

        $politica = $this->cliente->getResponse()->headers->get('Content-Security-Policy');
        self::assertStringContainsString("default-src 'self'", $politica);
        self::assertStringContainsString("object-src 'none'", $politica);
        self::assertStringNotContainsString('unsafe-', $politica);
        // Si existieran, mandarían sobre default-src.
        self::assertStringNotContainsString('script-src', $politica);
        self::assertStringNotContainsString('style-src', $politica);
    }

    /** El navegador bloquearía este código sin avisar en pantalla: el botón o el estilo dejaría de funcionar. */
    public function testLasPlantillasNoLlevanCodigoDentro(): void
    {
        $plantillas = (new Finder())->files()->in(\dirname(__DIR__, 2).'/templates')->name('*.twig')
            ->notPath('acta/base.html.twig'); // Se convierte en PDF; nunca llega al navegador.

        foreach ($plantillas as $plantilla) {
            self::assertDoesNotMatchRegularExpression(
                '/<script(?![^>]*\ssrc=)|<style|\s(?:style|on[a-z]+)\s*=\s*["\']|javascript:/i',
                $plantilla->getContents(),
                $plantilla->getRelativePathname(),
            );
        }
    }

    /** En Windows la contraseña oculta se lee de la consola y no de la entrada que simula la prueba. */
    private function omitirEnWindows(): void
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            self::markTestSkipped('La entrada oculta no se puede simular en Windows.');
        }
    }

    private function guardarAdministrador(bool $activo = true): void
    {
        $usuario = (new Usuario())->setEmail('rectoria@example.com')->setNombre('Rectoría')->setRoles(['ROLE_ADMIN'])->setEstado($activo);
        $usuario->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($usuario, self::CONTRASENA));
        $this->em()->persist($usuario);
        $this->em()->flush();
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
