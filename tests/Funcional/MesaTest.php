<?php

namespace App\Tests\Funcional;

use App\Entity\Estudiante;
use App\Entity\Habilitacion;
use App\Entity\Sufragante;
use App\Entity\Usuario;
use App\Entity\Voto;
use App\Service\MesaService;
use Symfony\Contracts\EventDispatcher\Event;

final class MesaTest extends CasoFuncional
{
    public function testSinMesaObligatoriaSeVotaComoSiempre(): void
    {
        $candidato = $this->crearCandidato();
        $this->crearEstudiante('1001');
        $this->identificarse('1001');
        $this->votarPor($candidato);
        self::assertSame(1, $this->contar(Voto::class));

        $this->ingresarComo('ROLE_JURADO');
        $this->buscar('1001');
        self::assertSelectorTextContains('.mesa-estudiante', 'Ya votó');
        self::assertSelectorNotExists('form[action$="/habilitar"]');
    }

    public function testElJuradoHabilitaUnSoloVoto(): void
    {
        $candidato = $this->crearCandidato('Candidata Secreta');
        $this->crearEstudiante('1001');
        $this->exigirMesa();

        $this->identificarse('1001');
        self::assertSelectorTextContains('body', 'Primero pasa por la mesa de jurados');
        $this->cliente->request('GET', '/tarjeton');
        self::assertSelectorNotExists('form');

        $this->ingresarComo('ROLE_JURADO');
        $this->buscar('1001');
        $this->cliente->submitForm('Habilitar voto a Ana');
        $this->cliente->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Ana ya puede votar');
        self::assertSelectorTextContains('#estadoMesa .mesa-estudiante', 'Ana');

        $this->identificarse('1001');
        $this->votarPor($candidato);
        self::assertSelectorTextContains('body', 'Tu voto ha sido registrado');

        $this->buscar('1001');
        self::assertSelectorTextContains('.mesa-estudiante', 'Ya votó');
        self::assertSelectorNotExists('#estadoMesa .mesa-estudiante');
        self::assertSelectorTextNotContains('body', 'Candidata Secreta');

        $this->identificarse('1001');
        self::assertResponseRedirects('/confirmacion');
        self::assertSame(1, $this->contar(Voto::class));
    }

    public function testAnularLaHabilitacionImpideVotarConElTarjetonAbierto(): void
    {
        $candidato = $this->crearCandidato();
        $estudiante = $this->crearEstudiante('1001');
        $this->exigirMesa();
        $this->buscar('1001');
        $this->cliente->submitForm('Habilitar voto a Ana');
        $this->identificarse('1001');
        $tarjeton = $this->cliente->request('GET', '/tarjeton')->filter('form')->form(['vote' => (string) $candidato->getId()]);

        $this->buscar('1001');
        $this->cliente->submitForm('Anular habilitación a Ana');
        self::assertSame(0, $this->contar(Habilitacion::class));
        $this->cliente->submit($tarjeton);

        self::assertSelectorTextContains('body', 'Pasa por la mesa de jurados');
        self::assertSame(0, $this->contar(Voto::class));
        self::assertSame(0, $this->contar(Sufragante::class));
        self::assertNotNull($estudiante->getId());
    }

    public function testQuienVotoMientrasSeRevisabaNoSeHabilitaNiSeAnula(): void
    {
        $candidato = $this->crearCandidato();
        $this->crearEstudiante('1001');
        $this->ingresarComo('ROLE_JURADO');
        $habilitar = $this->buscar('1001')->selectButton('Habilitar voto a Ana')->form();
        $this->cliente->submit($habilitar);
        $anular = $this->buscar('1001')->selectButton('Anular habilitación a Ana')->form();

        $this->identificarse('1001');
        $this->votarPor($candidato);

        foreach ([$habilitar, $anular] as $formulario) {
            $this->cliente->submit($formulario);
            $this->cliente->followRedirect();
            self::assertSelectorTextContains('.alert-danger', 'Ana ya votó');
        }
        self::assertSame(1, $this->contar(Habilitacion::class));
    }

    public function testHabilitarDosVecesDejaUnaSolaHabilitacion(): void
    {
        $this->crearEstudiante('1001');
        $this->ingresarComo('ROLE_JURADO');
        $habilitar = $this->buscar('1001')->selectButton('Habilitar voto a Ana')->form();
        $this->cliente->submit($habilitar);
        $this->cliente->submit($habilitar);

        self::assertResponseRedirects('/mesa');
        self::assertSame(1, $this->contar(Habilitacion::class));
    }

    public function testBuscaPorDocumentoNombreYTarjeta(): void
    {
        $this->crearEstudiante('1001', 'Ana María Pérez');
        $this->crearEstudiante('1002', 'Ana Lucía Gómez');
        $this->ingresarComo('ROLE_JURADO');

        foreach ([
            '1.001' => 1,
            '1002-'.$this->codigoDe('1002') => 1,
            'ana' => 2,
            'gómez ana' => 1,
            'an' => 0,
            '%%%' => 0,
            '100' => 0,
        ] as $texto => $cantidad) {
            $this->buscar((string) $texto);
            self::assertResponseIsSuccessful();
            self::assertSelectorCount($cantidad, 'section:not(#estadoMesa) > .mesa-estudiante', (string) $texto);
        }
    }

    public function testNoSeHabilitaFueraDelHorarioNiSinToken(): void
    {
        $estudiante = $this->crearEstudiante('1001');
        $this->ingresarComo('ROLE_JURADO');
        $habilitar = $this->buscar('1001')->selectButton('Habilitar voto a Ana')->form();
        $this->cliente->request('POST', '/mesa/'.$estudiante->getId().'/habilitar');
        $this->cliente->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'La página estaba vencida');
        self::assertSame(0, $this->contar(Habilitacion::class));

        $this->fijarHorario('-2 hours', '-1 hour');
        $this->cliente->submit($habilitar);
        $this->cliente->followRedirect();

        self::assertSelectorTextContains('.alert-danger', 'La votación no está abierta');
        self::assertSame(0, $this->contar(Habilitacion::class));
        $this->buscar('1001');
        self::assertSelectorNotExists('form[action$="/habilitar"]');
    }

    public function testQuienPuedeUsarLaMesa(): void
    {
        $this->cliente->request('GET', '/mesa');
        self::assertResponseRedirects('/login');

        $this->ingresarComo('ROLE_OBSERVADOR');
        $this->cliente->request('GET', '/mesa');
        self::assertResponseStatusCodeSame(403);

        $this->ingresarComo('ROLE_JURADO');
        $this->cliente->request('GET', '/mesa');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[action="/mesa/exigir"]');
        $this->cliente->request('POST', '/mesa/exigir', ['exigir' => '1']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testElAdministradorPuedeDejarDeExigirLaMesa(): void
    {
        $this->crearEstudiante('1001');
        $this->exigirMesa();
        // Guardar la elección no cambia esta opción.
        $this->cliente->request('GET', '/eleccion');
        $this->cliente->submitForm('Guardar');
        self::assertResponseRedirects('/eleccion');
        $this->identificarse('1001');
        self::assertSelectorTextContains('body', 'Primero pasa por la mesa de jurados');

        $this->cliente->request('GET', '/mesa');
        $this->cliente->submitForm('Permitir votar sin pasar por la mesa');
        $this->identificarse('1001');
        self::assertResponseRedirects('/tarjeton');
    }

    public function testPrepararOtraEleccionVaciaLasHabilitaciones(): void
    {
        $estudiante = $this->crearEstudiante('1001');
        $jurado = $this->ingresarComo('ROLE_JURADO');
        $em = $this->em();
        static::getContainer()->get(MesaService::class)->habilitar(
            $em->find(Estudiante::class, $estudiante->getId()),
            $em->find(Usuario::class, $jurado->getId()),
        );
        self::assertSame(1, $this->contar(Habilitacion::class));

        static::getContainer()->get('event_dispatcher')->dispatch(new Event(), 'eleccion.preparar');
        self::assertSame(0, $this->contar(Habilitacion::class));
    }

    private function buscar(string $texto): \Symfony\Component\DomCrawler\Crawler
    {
        $this->cliente->request('GET', '/mesa');

        return $this->cliente->submitForm('Buscar', ['buscar' => $texto]);
    }

    private function exigirMesa(): void
    {
        $this->ingresarComoAdministrador();
        $this->cliente->request('GET', '/mesa');
        $this->cliente->submitForm('Exigir que un jurado habilite a cada estudiante');
        self::assertResponseRedirects('/mesa');
    }

    private function ingresarComo(string $rol): Usuario
    {
        $usuario = (new Usuario())
            ->setEmail(strtolower($rol).'@example.com')
            ->setNombre('Jurado Uno')
            ->setPassword('sin-uso')
            ->setRol($rol)
            ->setEstado(true);
        $em = $this->em();
        $em->persist($usuario);
        $em->flush();
        $this->cliente->loginUser($usuario);

        return $usuario;
    }
}
