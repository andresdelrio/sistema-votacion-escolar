<?php

namespace App\Tests\Funcional;

use App\Entity\Sufragante;
use App\Entity\Voto;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use Symfony\Component\Uid\UuidV4;

final class VotacionTest extends CasoFuncional
{
    public function testElVotoSeCuentaUnaVezYQuedaLaParticipacion(): void
    {
        $candidato = $this->crearCandidato();
        $this->crearEstudiante('1001');

        $this->identificarse('1001');
        self::assertResponseRedirects('/tarjeton');
        $this->votarPor($candidato);

        self::assertSame(1, $this->contar(Voto::class));
        self::assertSame(1, $this->contar(Sufragante::class));
    }

    public function testQuienYaVotoNoVuelveAlTarjeton(): void
    {
        $candidato = $this->crearCandidato();
        $this->crearEstudiante('1001');
        $this->identificarse('1001');
        $this->votarPor($candidato);

        $this->identificarse('1001');
        self::assertResponseRedirects('/confirmacion');
        $this->cliente->followRedirect();

        self::assertSelectorTextContains('body', 'Ya has votado');
        self::assertSame(1, $this->contar(Voto::class));
    }

    public function testEnviarDosVecesConfirmaElVotoYLoCuentaUnaVez(): void
    {
        $candidato = $this->crearCandidato();
        $this->crearEstudiante('1001');
        $this->identificarse('1001');
        $formulario = $this->cliente->request('GET', '/tarjeton')->filter('form')->form(['vote' => (string) $candidato->getId()]);

        $this->cliente->submit($formulario);
        $this->cliente->submit($formulario);

        self::assertSelectorTextContains('body', 'Tu voto ya quedó registrado');
        self::assertSame(1, $this->contar(Voto::class));

        // El siguiente votante del mismo equipo empieza de cero.
        $this->crearEstudiante('1002');
        $this->identificarse('1002');
        $this->votarPor($candidato);
        self::assertSame(2, $this->contar(Voto::class));
    }

    public function testElTarjetonDeOtraPestanaNoVotaPorQuienIngresoDespues(): void
    {
        $candidato = $this->crearCandidato();
        $this->crearEstudiante('1001');
        $this->crearEstudiante('1002', 'Beto');
        $this->identificarse('1001');
        $deLaPrimera = $this->cliente->request('GET', '/tarjeton')->filter('form')->form(['vote' => (string) $candidato->getId()]);

        $this->identificarse('1002');
        $this->cliente->submit($deLaPrimera);
        self::assertSelectorTextContains('body', 'No se ha registrado el voto');
        self::assertSame(0, $this->contar(Voto::class));

        // La segunda persona sigue con su ingreso y su voto queda a su nombre.
        $this->votarPor($candidato);
        self::assertSelectorTextContains('body', 'Tu voto ha sido registrado');
        self::assertSame('1002', $this->em()->getRepository(Sufragante::class)->findOneBy([])->getEstudiante()->getDocumento());
    }

    public function testElCodigoSeAceptaConEspaciosYGuiones(): void
    {
        $this->crearEstudiante('1001');
        $codigo = $this->codigoDe('1001');

        $this->identificarse('1001', ' '.substr($codigo, 0, 4).'-'.substr($codigo, 4).' ');
        self::assertResponseRedirects('/tarjeton');
    }

    public function testRecargarDespuesDelCierreNoDiceQueElVotoSePerdio(): void
    {
        $candidato = $this->crearCandidato();
        $this->crearEstudiante('1001');
        $this->identificarse('1001');
        $formulario = $this->cliente->request('GET', '/tarjeton')->filter('form')->form(['vote' => (string) $candidato->getId()]);
        $this->cliente->submit($formulario);

        $this->fijarHorario('-2 hours', '-1 hour');
        $this->cliente->submit($formulario);

        self::assertSelectorTextContains('body', 'Tu voto ya quedó registrado');
    }

    public function testLaBaseDeDatosImpideDosParticipacionesDelMismoEstudiante(): void
    {
        $estudiante = $this->crearEstudiante('1001');
        $em = $this->em();
        $em->persist((new Sufragante())->setEstudiante($estudiante));
        $em->persist((new Sufragante())->setEstudiante($estudiante));

        $this->expectException(UniqueConstraintViolationException::class);
        $em->flush();
    }

    public function testElVotoNoGuardaNadaQueLoRelacioneConElVotante(): void
    {
        $candidato = $this->crearCandidato();
        $this->crearEstudiante('1001');
        $this->identificarse('1001');
        $this->votarPor($candidato);

        $voto = $this->em()->getRepository(Voto::class)->findOneBy([]);
        self::assertInstanceOf(UuidV4::class, $voto->getId());

        $columnas = $this->em()->getConnection()->createSchemaManager()->listTableColumns('voto');
        self::assertEqualsCanonicalizing(['id', 'candidato_id'], array_keys($columnas));
    }

    public function testNoSePuedeBorrarUnCandidatoConVotos(): void
    {
        $candidato = $this->crearCandidato();
        $em = $this->em();
        $em->persist((new Voto())->setCandidato($candidato));
        $em->flush();

        // SQLite solo comprueba las claves foráneas si se le pide.
        if ($em->getConnection()->getDatabasePlatform() instanceof SqlitePlatform) {
            $em->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        }
        $em->remove($candidato);

        $this->expectException(ForeignKeyConstraintViolationException::class);
        $em->flush();
    }

    public function testUnDocumentoDesconocidoNoAbreElTarjeton(): void
    {
        $this->identificarse('9999');

        self::assertSelectorTextContains('body', 'El documento o el código no son correctos');
    }

    public function testElDocumentoSoloNoBastaParaVotar(): void
    {
        $this->crearEstudiante('1001');

        foreach (['', 'ZZZZZZZZ', $this->codigoDe('1002')] as $codigo) {
            $this->identificarse('1001', $codigo);
            self::assertResponseIsSuccessful();
            $this->cliente->request('GET', '/tarjeton');
            self::assertSelectorNotExists('form');
        }
    }

    public function testElCodigoSePuedeEscribirEnMinusculas(): void
    {
        $this->crearEstudiante('1001');
        $this->identificarse('1001', strtolower($this->codigoDe('1001')));

        self::assertResponseRedirects('/tarjeton');
    }

    public function testNoSeAceptaUnVotoDespuesDelCierre(): void
    {
        $candidato = $this->crearCandidato();
        $this->crearEstudiante('1001');
        $this->identificarse('1001');
        $tarjeton = $this->cliente->request('GET', '/tarjeton');

        $this->fijarHorario('-2 hours', '-1 hour');
        $this->cliente->submit($tarjeton->filter('form')->form(['vote' => (string) $candidato->getId()]));

        self::assertSelectorTextContains('body', 'La votación no está abierta');
        self::assertSame(0, $this->contar(Voto::class));
        self::assertSame(0, $this->contar(Sufragante::class));
    }

    public function testElSegundoVotoSimultaneoSeRechazaSinError(): void
    {
        $candidato = $this->crearCandidato();
        $estudiante = $this->crearEstudiante('1001');
        $this->identificarse('1001');
        $tarjeton = $this->cliente->request('GET', '/tarjeton');

        // Otro equipo registra el voto del mismo estudiante mientras este tarjetón sigue abierto.
        $em = $this->em();
        $estudiante = $em->find(\App\Entity\Estudiante::class, $estudiante->getId());
        $em->persist((new Sufragante())->setEstudiante($estudiante));
        $em->flush();
        $this->cliente->submit($tarjeton->filter('form')->form(['vote' => (string) $candidato->getId()]));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Ya habías votado');
        self::assertSame(0, $this->contar(Voto::class));
    }

    public function testElVotoNecesitaIdentificacionYToken(): void
    {
        $candidato = $this->crearCandidato();
        $this->crearEstudiante('1001');
        $datos = ['vote' => (string) $candidato->getId()];

        $this->cliente->request('POST', '/registrarvoto', $datos);
        self::assertResponseIsSuccessful();

        $this->identificarse('1001');
        $this->cliente->request('POST', '/registrarvoto', $datos);
        self::assertSelectorTextContains('body', 'No se ha registrado el voto');
        self::assertSame(0, $this->contar(Voto::class));
    }

    public function testNoSePuedeIngresarAntesDelInicio(): void
    {
        $this->fijarHorario('+1 hour', '+2 hours');
        $this->cliente->request('GET', '/');

        self::assertSelectorNotExists('form');
        self::assertSelectorTextContains('body', 'Tiempo para iniciar a votar');
    }

    public function testNoSePuedeIngresarDespuesDelCierre(): void
    {
        $this->fijarHorario('-2 hours', '-1 hour');
        $this->cliente->request('GET', '/');

        self::assertSelectorNotExists('form');
        self::assertSelectorTextContains('body', 'La votación terminó');
    }
}
