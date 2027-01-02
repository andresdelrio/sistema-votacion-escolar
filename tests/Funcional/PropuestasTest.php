<?php

namespace App\Tests\Funcional;

use App\Entity\Candidato;
use App\Service\EleccionActual;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Contracts\EventDispatcher\Event;

final class PropuestasTest extends CasoFuncional
{
    public function testSoloSeVenDesdeQueSePublican(): void
    {
        $this->fijarHorario('+1 hour', '+2 hours');
        $this->crearConPropuestas('Candidata Uno', "• Más árboles\r\n\r\n2. Torneo <b>mixto</b>\r\n3 canecas por patio");

        $this->cliente->request('GET', '/propuestas');
        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextNotContains('body', 'Candidata Uno');
        $this->cliente->request('GET', '/');
        self::assertSelectorNotExists('a[href="/propuestas"]');

        $this->ingresarComoAdministrador();
        $this->cliente->request('GET', '/propuestas');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert', 'Vista previa');
        $this->cliente->request('GET', '/candidatos');
        $this->cliente->submitForm('Publicar');
        self::assertResponseRedirects('/candidatos');

        $this->cliente->getCookieJar()->clear();
        $this->cliente->request('GET', '/');
        $pagina = $this->cliente->clickLink('Conoce las propuestas');
        self::assertResponseIsSuccessful();
        self::assertSame(['Más árboles', 'Torneo <b>mixto</b>', '3 canecas por patio'], $pagina->filter('li')->each(static fn ($n) => $n->text()));
        self::assertSelectorTextNotContains('body', '987654');
        self::assertSelectorNotExists('.alert');

        $this->fijarHorario('-1 hour', '+1 hour');
        $this->cliente->request('GET', '/propuestas');
        self::assertResponseIsSuccessful();
    }

    public function testSePuedenDejarDePublicar(): void
    {
        $this->ingresarComoAdministrador();
        $this->cliente->request('GET', '/candidatos');
        $this->cliente->submitForm('Publicar');
        $this->cliente->followRedirect();
        $this->cliente->submitForm('Dejar de publicar');

        $this->cliente->getCookieJar()->clear();
        $this->cliente->request('GET', '/propuestas');
        self::assertResponseStatusCodeSame(404);
    }

    public function testPrepararOtraEleccionLasRetira(): void
    {
        $this->em()->persist(static::getContainer()->get(EleccionActual::class)->entidad()->setPropuestasPublicadas(true));
        $this->em()->flush();

        static::getContainer()->get('event_dispatcher')->dispatch(new Event(), 'eleccion.preparar');
        $this->em()->flush();

        $this->cliente->request('GET', '/propuestas');
        self::assertResponseStatusCodeSame(404);
    }

    public function testPublicarExigeAdministradorYToken(): void
    {
        $this->cliente->request('POST', '/candidatos/propuestas', ['publicar' => '1']);
        self::assertResponseRedirects('/login');

        $this->ingresarComoAdministrador();
        $this->cliente->request('POST', '/candidatos/propuestas', ['publicar' => '1']);
        $this->cliente->getCookieJar()->clear();
        $this->cliente->request('GET', '/propuestas');
        self::assertResponseStatusCodeSame(404);
    }

    #[DataProvider('textos')]
    public function testCadaCandidaturaTieneElMismoEspacio(string $texto, ?string $error): void
    {
        $this->fijarHorario('+1 hour', '+2 hours');
        $candidato = $this->crearConPropuestas('Candidata Uno', null);
        $this->ingresarComoAdministrador();
        $this->cliente->request('GET', '/candidatos/'.$candidato->getId().'/editar');
        $this->cliente->submitForm('Guardar', ['candidato[numero]' => '1', 'candidato[propuestas]' => $texto]);

        if ($error) {
            self::assertResponseIsUnprocessable();
            self::assertSelectorTextContains('main', $error);
        } else {
            self::assertResponseRedirects('/candidatos');
        }
    }

    public static function textos(): iterable
    {
        yield 'cinco' => [implode("\n", array_fill(0, 5, str_repeat('ñ', 200))), null];
        yield 'seis' => [implode("\n", array_fill(0, 6, 'Una')), 'Escribe máximo 5 propuestas'];
        yield 'muy larga' => ["Corta\n".str_repeat('ñ', 201), 'La propuesta 2 tiene más de 200 caracteres'];
    }

    private function crearConPropuestas(string $nombre, ?string $propuestas): Candidato
    {
        $candidato = (new Candidato())->setVotacion($this->cargo())->setNombre($nombre)->setDocumento('987654')->setImagen('prueba.png')->setPropuestas($propuestas);
        $em = $this->em();
        $em->persist($candidato);
        $em->flush();

        return $candidato;
    }
}
