<?php

namespace App\Tests\Funcional;

use App\Entity\Candidato;
use App\Entity\Estudiante;
use App\Entity\Sufragante;
use App\Entity\Voto;
use PHPUnit\Framework\Attributes\DataProvider;

final class VariosCargosTest extends CasoFuncional
{
    private Candidato $personera;
    private Candidato $contralor;
    private Candidato $blanco;

    private function prepararDosCargos(): void
    {
        $this->personera = $this->crearCandidato('Personera Uno');
        $this->contralor = $this->crearCandidato('Contralor Uno', $this->cargo('Contralor'));
        $this->blanco = $this->crearCandidato('Blanco de contralor', $this->cargo('Contralor'));
        $this->crearEstudiante('1001');
    }

    public function testUnSoloEnvioGuardaUnVotoPorCargoYUnSufragante(): void
    {
        $this->prepararDosCargos();
        $this->identificarse('1001');
        $this->votarPor($this->personera, $this->contralor);

        self::assertSelectorTextContains('body', 'Tus votos han sido registrados');
        self::assertSame(1, $this->contar(Sufragante::class));
        self::assertEqualsCanonicalizing(
            ['Personera Uno', 'Contralor Uno'],
            array_map(static fn (Voto $v) => $v->getCandidato()->getNombre(), $this->em()->getRepository(Voto::class)->findAll()),
        );
    }

    public static function enviosIncompletos(): iterable
    {
        yield 'falta un cargo' => [static fn ($p, $c, $b) => [[$p, $p]]];
        yield 'nada' => [static fn () => []];
        yield 'opción del otro cargo' => [static fn ($p, $c, $b) => [[$p, $c], [$c, $c]]];
        yield 'la misma opción en los dos' => [static fn ($p, $c, $b) => [[$p, $p], [$c, $p]]];
        yield 'dos opciones de un cargo' => [static fn ($p, $c, $b) => [[$p, $p], [$c, [$c, $b]]]];
        yield 'un cargo que no existe' => [static fn ($p, $c, $b) => [[$p, $p], [999, $c]]];
        yield 'un cargo de más' => [static fn ($p, $c, $b) => [[$p, $p], [$c, $c], [999, $b]]];
    }

    /** Recibe pares [candidato del que se toma el cargo, opción enviada]. */
    #[DataProvider('enviosIncompletos')]
    public function testUnEnvioIncompletoNoGuardaNingunVotoYSePuedeRepetir(\Closure $envio): void
    {
        $this->prepararDosCargos();
        $this->identificarse('1001');
        $tarjeton = $this->cliente->request('GET', '/tarjeton');
        $opcion = static fn ($o) => \is_array($o) ? array_map(static fn ($c) => (string) $c->getId(), $o) : (string) $o->getId();
        $votos = [];
        foreach ($envio($this->personera, $this->contralor, $this->blanco) as [$cargo, $elegido]) {
            $votos[$cargo instanceof Candidato ? $cargo->getVotacion()->getId() : $cargo] = $opcion($elegido);
        }
        $this->cliente->request('POST', '/registrarvoto', [
            '_token' => $tarjeton->filter('[name="_token"]')->attr('value'),
            'ingreso' => $tarjeton->filter('[name="ingreso"]')->attr('value'),
            'votos' => $votos,
        ], [], ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertSelectorTextContains('body', 'No se ha registrado el voto, por favor intenta nuevamente');
        self::assertSame(0, $this->contar(Voto::class));
        self::assertSame(0, $this->contar(Sufragante::class));

        $this->votarPor($this->personera, $this->blanco);
        self::assertSame(2, $this->contar(Voto::class));
    }

    public function testSalirAntesDeConfirmarNoDejaVotosNiImpideVolver(): void
    {
        $this->prepararDosCargos();
        $this->identificarse('1001');
        $this->cliente->request('GET', '/tarjeton');
        $this->cliente->request('GET', '/');
        self::assertSame(0, $this->contar(Sufragante::class));

        $this->identificarse('1001');
        $this->votarPor($this->personera, $this->contralor);
        self::assertSame(2, $this->contar(Voto::class));
    }

    public function testElSegundoEnvioSimultaneoNoDejaNingunVotoDeMas(): void
    {
        $this->prepararDosCargos();
        $this->identificarse('1001');
        $formulario = $this->cliente->request('GET', '/tarjeton')->filter('form')->form(self::papeleta($this->personera, $this->contralor));
        // Otro equipo registra a la misma persona con este tarjetón todavía abierto.
        $em = $this->em();
        $em->persist((new Sufragante())->setEstudiante($em->getRepository(Estudiante::class)->findOneBy([])));
        $em->flush();

        $this->cliente->submit($formulario);

        self::assertSelectorTextContains('body', 'Ya habías votado');
        self::assertSame(0, $this->contar(Voto::class));
    }

    public function testUnCargoSinOpcionesNoSaleNiImpideVotar(): void
    {
        $candidato = $this->crearCandidato('Personera Uno');
        $this->cargo('Contralor');
        $this->crearEstudiante('1001');
        $this->identificarse('1001');
        $tarjeton = $this->cliente->request('GET', '/tarjeton');

        self::assertCount(1, $tarjeton->filter('.candidatos'));
        self::assertStringNotContainsString('Contralor', $tarjeton->text());
        $this->votarPor($candidato);
        self::assertSelectorTextContains('body', 'Tu voto ha sido registrado');
    }
}
