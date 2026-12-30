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

        self::assertSelectorTextContains('body', 'ya has votado');
        self::assertSame(1, $this->contar(Voto::class));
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

        self::assertSelectorTextContains('body', 'No se ha encontrado el estudiante');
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
