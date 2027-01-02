<?php

namespace App\Tests\Funcional;

use App\Entity\Candidato;
use App\Entity\Eleccion;
use App\Entity\Usuario;
use App\Entity\Voto;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Contracts\EventDispatcher\Event;

final class PublicacionTest extends CasoFuncional
{
    public function testSoloSeVenSinIniciarSesionDespuesDePublicar(): void
    {
        $this->votosPara('Candidata Uno', 2);
        $this->votosPara('Candidato Dos', 1);
        $this->fijarHorario('-2 hours', '-1 hour');

        $this->cliente->request('GET', '/escrutinio');
        self::assertSelectorTextContains('main', 'todavía no están publicados');
        self::assertSelectorTextNotContains('main', 'Candidata Uno');
        $this->cliente->request('GET', '/escrutinio/excel');
        self::assertResponseRedirects('/escrutinio');
        $this->cliente->request('GET', '/');
        self::assertSelectorNotExists('a[href="/escrutinio"]');

        $this->ingresarComoAdministrador();
        $this->publicar();
        $this->cliente->request('GET', '/logout');

        $this->cliente->request('GET', '/');
        $this->cliente->clickLink('Ver los resultados');
        self::assertSelectorTextContains('li', 'Candidata Uno 2 votos · 66,7 %');
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, noimageindex');
        $this->cliente->request('GET', '/resultados');
        self::assertResponseRedirects('/login');
    }

    public function testRetirarLosOcultaDeNuevo(): void
    {
        $this->votosPara('Candidata Uno', 1);
        $this->fijarHorario('-2 hours', '-1 hour');
        $this->ingresarComoAdministrador();
        $this->publicar();

        $this->cliente->request('GET', '/resultados');
        $this->cliente->submitForm('Sí, retirar');

        $this->cliente->request('GET', '/escrutinio');
        self::assertSelectorTextNotContains('main', 'Candidata Uno');
    }

    public function testNoSePublicaConLaVotacionAbiertaNiSinVotos(): void
    {
        $this->votosPara('Candidata Uno', 1);
        $this->fijarHorario('-2 hours', '-1 hour');
        $this->ingresarComoAdministrador();
        $formulario = $this->cliente->request('GET', '/resultados')->selectButton('Sí, publicar')->form();

        $this->fijarHorario('-1 hour', '+1 hour');
        $this->cliente->submit($formulario);
        $this->cliente->request('GET', '/escrutinio');
        self::assertSelectorTextNotContains('main', 'Candidata Uno');
        $this->cliente->request('GET', '/resultados/excel');
        self::assertResponseRedirects('/resultados');

        $this->fijarHorario('-2 hours', '-1 hour');
        $this->em()->createQuery('DELETE FROM '.Voto::class)->execute();
        $this->cliente->submit($formulario);
        self::assertNull($this->cargo()->getPublicada());
        $this->cliente->request('GET', '/resultados');
        self::assertSelectorNotExists('form[action="/resultados/publicar"]');
    }

    public function testLaPublicacionNoPasaALaSiguienteEleccion(): void
    {
        $this->votosPara('Candidata Uno', 1);
        $this->fijarHorario('-3 hours', '-2 hours');
        $this->ingresarComoAdministrador();
        $this->publicar();

        // Otra elección: nuevo horario, que también cierra con votos.
        $zona = new \DateTimeZone('America/Bogota');
        $em = $this->em();
        $em->persist((new Eleccion())->setInstitucion('Colegio')->setNombre('Otra')->setAnio(2050)
            ->setInicio(new \DateTimeImmutable('-3 hours', $zona))->setFin(new \DateTimeImmutable('+1 hour', $zona)));
        $em->flush();
        $this->cliente->request('GET', '/escrutinio');
        self::assertSelectorTextNotContains('main', 'Candidata Uno');
        $eleccion = $this->em()->getRepository(Eleccion::class)->findOneBy([]);
        $ahora = new \DateTimeImmutable('now', $zona);
        $this->cargo()->setPublicada($ahora->modify('-2 hours'));
        $eleccion->setFin($ahora->modify('-1 hour'));
        $this->em()->flush();

        $this->cliente->request('GET', '/escrutinio');
        self::assertSelectorTextNotContains('main', 'Candidata Uno');
    }

    public function testPrepararOtraEleccionQuitaLaPublicacion(): void
    {
        $this->votosPara('Candidata Uno', 1);
        $this->fijarHorario('-2 hours', '-1 hour');
        $this->ingresarComoAdministrador();
        $this->publicar();

        static::getContainer()->get('event_dispatcher')->dispatch(new Event(), 'eleccion.preparar');
        $this->em()->flush();

        $this->cliente->request('GET', '/escrutinio');
        self::assertSelectorTextNotContains('main', 'Candidata Uno');
    }

    public function testElObservadorVeLosResultadosPeroNoLosPublica(): void
    {
        $this->votosPara('Candidata Uno', 1);
        $this->fijarHorario('-2 hours', '-1 hour');
        $observador = (new Usuario())->setEmail('observador@example.com')->setNombre('Observador')->setPassword('sin-uso')->setRoles(['ROLE_OBSERVADOR'])->setEstado(true);
        $this->em()->persist($observador);
        $this->em()->flush();
        $this->cliente->loginUser($observador);

        $this->cliente->request('GET', '/resultados');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[action="/resultados/publicar"]');
        $this->cliente->request('POST', '/resultados/publicar', ['publicar' => 1]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testPublicarExigeElToken(): void
    {
        $this->votosPara('Candidata Uno', 1);
        $this->fijarHorario('-2 hours', '-1 hour');
        $this->ingresarComoAdministrador();

        $this->cliente->request('POST', '/resultados/publicar', ['publicar' => 1]);

        self::assertNull($this->cargo()->getPublicada());
    }

    public function testAvisaDelEmpateYDelVotoEnBlancoSinDeclararGanador(): void
    {
        $this->votosPara('Candidata Uno', 1);
        $this->votosPara('Candidato Dos', 1);
        $this->fijarHorario('-2 hours', '-1 hour');
        $this->ingresarComoAdministrador();
        $this->cliente->request('GET', '/resultados');
        self::assertSelectorTextContains('.alert-warning', 'Hay empate en el primer lugar: Candidata Uno y Candidato Dos');

        $blanco = Candidato::votoEnBlanco($this->cargo());
        $this->em()->persist($blanco);
        $this->agregarVotos($blanco, 2);
        $this->cliente->request('GET', '/resultados');
        self::assertSelectorTextContains('.alert-warning', 'El voto en blanco tiene la votación más alta');

        $this->publicar();
        $this->cliente->request('GET', '/escrutinio');
        self::assertSelectorTextContains('.nota', 'no declara a nadie elegido');
    }

    public function testElExcelTraeElConteoYNoEjecutaFormulas(): void
    {
        $this->votosPara('=1+1', 3);
        $this->fijarHorario('-2 hours', '-1 hour');
        $this->ingresarComoAdministrador();

        $this->cliente->request('GET', '/resultados/excel');

        self::assertResponseIsSuccessful();
        $respuesta = $this->cliente->getResponse();
        self::assertInstanceOf(BinaryFileResponse::class, $respuesta);
        self::assertStringContainsString('.xlsx', $respuesta->headers->get('Content-Disposition'));
        $ruta = tempnam(sys_get_temp_dir(), 'prueba').'.xlsx';
        file_put_contents($ruta, $this->cliente->getInternalResponse()->getContent());
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($ruta));
        $hoja = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($ruta);
        self::assertStringNotContainsString('<f>', $hoja);
        self::assertStringContainsString('<v>3</v>', $hoja);
    }

    private function publicar(): void
    {
        $this->cliente->request('GET', '/resultados');
        $this->cliente->submitForm('Sí, publicar');
        $this->cliente->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'están publicados');
    }

    private function votosPara(string $nombre, int $votos): Candidato
    {
        $candidato = $this->crearCandidato($nombre);
        $this->agregarVotos($candidato, $votos);

        return $candidato;
    }

    private function agregarVotos(Candidato $candidato, int $votos): void
    {
        for ($i = 0; $i < $votos; ++$i) {
            $this->em()->persist((new Voto())->setCandidato($candidato));
        }
        $this->em()->flush();
    }
}
