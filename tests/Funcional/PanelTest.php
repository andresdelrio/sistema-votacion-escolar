<?php

namespace App\Tests\Funcional;

use App\Entity\Candidato;
use App\Entity\Eleccion;
use App\Entity\Usuario;
use App\Entity\Voto;

final class PanelTest extends CasoFuncional
{
    public function testAgregarEditarYEliminarUnCandidato(): void
    {
        $this->fijarHorario('+1 hour', '+2 hours');
        $this->ingresarComoAdministrador();

        $this->cliente->request('GET', '/candidatos/nuevo');
        $foto = tempnam(sys_get_temp_dir(), 'foto').'.png';
        imagepng(imagecreatetruecolor(20, 20), $foto);
        $formulario = $this->cliente->getCrawler()->selectButton('Guardar')->form([
            'candidato[numero]' => '2',
            'candidato[nombre]' => 'Candidata Dos',
            'candidato[documento]' => '55',
        ]);
        $formulario['candidato[imagen]']->upload($foto);
        $this->cliente->submit($formulario);
        unlink($foto);
        self::assertResponseRedirects('/candidatos');
        $candidato = $this->em()->getRepository(Candidato::class)->findOneBy(['numero' => 2]);
        $ruta = static::getContainer()->getParameter('imagenes_candidatos').'/'.$candidato->getImagen();
        self::assertFileExists($ruta);

        // Editar sin foto conserva la que tenía.
        $this->cliente->request('GET', '/candidatos/'.$candidato->getId().'/editar');
        $this->cliente->submitForm('Guardar', ['candidato[nombre]' => 'Nombre Corregido']);
        $this->cliente->followRedirect();
        self::assertSelectorTextContains('table', 'Nombre Corregido');
        self::assertFileExists($ruta);

        $this->cliente->submitForm('Sí, eliminar');
        self::assertSame(0, $this->contar(Candidato::class));
        self::assertFileDoesNotExist($ruta);
    }

    public function testElVotoEnBlancoSeAgregaUnaVezYVaAlFinal(): void
    {
        $this->fijarHorario('+1 hour', '+2 hours');
        $this->ingresarComoAdministrador();
        $this->cliente->request('GET', '/candidatos');
        $this->cliente->submitForm('Agregar voto en blanco');
        $this->cliente->followRedirect();
        self::assertSelectorNotExists('form[action="/candidatos/en-blanco"]');

        $this->crearCandidato('Candidata Uno');
        $this->crearEstudiante('1001');
        $this->fijarHorario('-1 hour', '+1 hour');
        $this->identificarse('1001');
        $tarjeton = $this->cliente->request('GET', '/tarjeton');
        self::assertSame(['Candidata Uno', 'Voto en blanco'], $tarjeton->filter('.candidate-name')->each(static fn ($n) => $n->text()));

        $this->votarPor($this->em()->getRepository(Candidato::class)->findOneBy(['enBlanco' => true]));
        self::assertSame(1, $this->contar(Voto::class));
    }

    public function testConLaVotacionAbiertaNoSeCambianLosCandidatos(): void
    {
        $candidato = $this->crearCandidato();
        $this->ingresarComoAdministrador();

        $this->cliente->request('POST', '/candidatos/'.$candidato->getId().'/eliminar');
        self::assertResponseRedirects('/candidatos');
        $this->cliente->request('GET', '/candidatos/'.$candidato->getId().'/editar');
        self::assertResponseRedirects('/candidatos');
        self::assertSame(1, $this->contar(Candidato::class));
    }

    public function testElHorarioGuardadoAbreLaVotacion(): void
    {
        $this->fijarHorario('+1 day', '+2 days');
        $this->ingresarComoAdministrador();
        $this->configurar(['inicio' => '-1 hour', 'fin' => '+1 hour'], ['eleccion[nombre]' => 'Elección de contralor']);
        self::assertResponseRedirects('/eleccion');

        $this->cliente->request('GET', '/');
        self::assertSelectorExists('form[name="ingreso_para_votar"]');
        self::assertSelectorTextContains('body', 'Elección de contralor');
    }

    public function testElCierreDebeSerPosteriorAlInicio(): void
    {
        $this->ingresarComoAdministrador();
        $this->configurar(['inicio' => '+2 hours', 'fin' => '+1 hour']);

        self::assertResponseIsUnprocessable();
        self::assertSelectorTextContains('main', 'El cierre debe ser posterior al inicio');
        self::assertSame(0, $this->contar(Eleccion::class));
    }

    public function testNoSeReabreUnaVotacionCerradaConVotos(): void
    {
        $candidato = $this->crearCandidato();
        $em = $this->em();
        $em->persist((new Voto())->setCandidato($candidato));
        $em->flush();
        $this->fijarHorario('-2 hours', '-1 hour');
        $fin = $_ENV['FIN_VOTACION'];
        $this->ingresarComoAdministrador();

        $this->configurar(['inicio' => '-2 hours', 'fin' => '+1 hour']);

        $this->cliente->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'El horario no cambió');
        self::assertSame($fin, $this->em()->getRepository(Eleccion::class)->findOneBy([])->getFin()->format('Y-m-d H:i:s'));
    }

    public function testConVotosNoSeCierraPorErrorConUnaHoraPasada(): void
    {
        $candidato = $this->crearCandidato();
        $em = $this->em();
        $em->persist((new Voto())->setCandidato($candidato));
        $em->flush();
        $this->ingresarComoAdministrador();

        $this->configurar(['fin' => '-10 minutes']);

        self::assertResponseIsUnprocessable();
        self::assertSelectorTextContains('main', 'Esa hora ya pasó');
        self::assertSame(0, $this->contar(Eleccion::class));
    }

    public function testUnErrorEnLaCuentaPropiaNoCierraLaSesion(): void
    {
        $this->ingresarComoAdministrador();
        $propia = $this->em()->getRepository(Usuario::class)->findOneBy([]);
        $this->cliente->request('GET', '/usuarios/'.$propia->getId().'/editar');
        $this->cliente->submitForm('Guardar', ['usuario[email]' => 'esto-no-es-un-correo']);
        self::assertResponseIsUnprocessable();

        $this->cliente->request('GET', '/panel');
        self::assertResponseIsSuccessful();
    }

    public function testLosCodigosSeOrdenanYSeFiltranPorSede(): void
    {
        $this->crearEstudiante('1002', 'Zoe');
        $this->crearEstudiante('1001', 'Ana');
        $this->ingresarComoAdministrador();

        $this->cliente->request('GET', '/qr/Norte');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(2, '[data-qr]');
        self::assertSelectorCount(1, '.opciones-qr a[href="/qr/Norte"]');
    }

    public function testElJuradoSoloVeLaParticipacion(): void
    {
        $this->ingresarComoAdministrador();
        $this->cliente->request('GET', '/usuarios/nuevo');
        $this->cliente->submitForm('Guardar', [
            'usuario[nombre]' => 'Jurado Uno',
            'usuario[email]' => 'jurado@example.com',
            'usuario[rol]' => 'ROLE_JURADO',
            'usuario[contrasena]' => 'una-clave-larga',
        ]);
        self::assertResponseRedirects('/usuarios');

        $jurado = $this->em()->getRepository(Usuario::class)->findOneBy(['email' => 'jurado@example.com']);
        $this->cliente->loginUser($jurado);
        foreach (['/panel' => 200, '/participacion' => 200, '/resultados' => 403, '/candidatos' => 403, '/usuarios' => 403, '/eleccion' => 403] as $ruta => $codigo) {
            $this->cliente->request('GET', $ruta);
            self::assertResponseStatusCodeSame($codigo, $ruta);
        }

        // Al desactivar la cuenta se corta la sesión que ya estaba abierta.
        $em = $this->em();
        $em->getRepository(Usuario::class)->findOneBy(['email' => 'jurado@example.com'])->setEstado(false);
        $em->flush();
        $this->cliente->request('GET', '/panel');
        self::assertResponseRedirects('/login');
    }

    public function testNadieSeQuitaASiMismoElAcceso(): void
    {
        $this->ingresarComoAdministrador();
        $propia = $this->em()->getRepository(Usuario::class)->findOneBy([]);
        $pagina = $this->cliente->request('GET', '/usuarios/'.$propia->getId().'/editar');
        $datos = $pagina->selectButton('Guardar')->form()->getPhpValues();
        $datos['usuario']['rol'] = 'ROLE_JURADO';
        $this->cliente->request('POST', '/usuarios/'.$propia->getId().'/editar', $datos);

        $propia = $this->em()->getRepository(Usuario::class)->findOneBy([]);
        $this->em()->refresh($propia);
        self::assertSame('ROLE_ADMIN', $propia->getRol());
        self::assertTrue($propia->isEstado());
    }

    private function configurar(array $horario, array $campos = []): void
    {
        $formulario = $this->cliente->request('GET', '/eleccion')->selectButton('Guardar')->form()->getPhpValues();
        foreach ($horario as $campo => $momento) {
            $formulario['eleccion'][$campo] = (new \DateTimeImmutable($momento, new \DateTimeZone('America/Bogota')))->format('Y-m-d\TH:i');
        }
        if (isset($campos['eleccion[nombre]'])) {
            $formulario['eleccion']['nombre'] = $campos['eleccion[nombre]'];
        }
        $this->cliente->request('POST', '/eleccion', $formulario);
    }
}
