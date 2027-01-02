<?php

namespace App\Tests\Funcional;

use App\Entity\Candidato;
use App\Entity\Estudiante;
use App\Entity\Grado;
use App\Entity\Grupo;
use App\Entity\Sede;
use App\Entity\Usuario;
use App\Entity\Votacion;
use App\Repository\VotacionRepository;
use App\Service\CodigoVotacionService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Cada prueba parte de una base de datos vacía y de una votación abierta.
 */
abstract class CasoFuncional extends WebTestCase
{
    protected KernelBrowser $cliente;

    protected function setUp(): void
    {
        $this->fijarHorario('-1 hour', '+1 hour');
        $this->cliente = static::createClient();

        $em = $this->em();
        $esquema = new SchemaTool($em);
        $esquema->dropDatabase();
        $esquema->createSchema($em->getMetadataFactory()->getAllMetadata());
        // Como lo deja la migración.
        $em->persist(new Votacion(Votacion::NOMBRE_INICIAL));
        $em->flush();
    }

    protected function tearDown(): void
    {
        // Deja la base vacía para que otra rama con otro esquema pueda usarla.
        self::ensureKernelShutdown();
        self::bootKernel();
        (new SchemaTool($this->em()))->dropDatabase();

        parent::tearDown();
    }

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function fijarHorario(string $inicio, string $fin): void
    {
        $zona = new \DateTimeZone('America/Bogota');
        foreach (['INICIO_VOTACION' => $inicio, 'FIN_VOTACION' => $fin] as $variable => $momento) {
            $_ENV[$variable] = $_SERVER[$variable] = (new \DateTimeImmutable($momento, $zona))->format('Y-m-d H:i:s');
        }
    }

    protected function crearEstudiante(string $documento, string $nombre = 'Ana'): Estudiante
    {
        $sede = (new Sede())->setNombre('Norte');
        $grado = (new Grado())->setNombre('11')->setSede($sede);
        $grupo = (new Grupo())->setNombre('11A')->setGrado($grado);
        $estudiante = (new Estudiante())->setNombre($nombre)->setDocumento($documento)->setGrupo($grupo);

        $this->guardar($sede, $grado, $grupo, $estudiante);

        return $estudiante;
    }

    /** El cargo que ya existe desde la migración o, con un nombre, otro más. */
    protected function cargo(?string $nombre = null): Votacion
    {
        $cargos = $this->em()->getRepository(Votacion::class);
        \assert($cargos instanceof VotacionRepository);
        $cargo = $nombre ? $cargos->findOneBy(['nombre' => $nombre]) ?? new Votacion($nombre) : $cargos->principal();
        $this->guardar($cargo);

        return $cargo;
    }

    protected function crearCandidato(string $nombre = 'Voto en blanco', ?Votacion $cargo = null): Candidato
    {
        $candidato = (new Candidato())->setVotacion($cargo ?? $this->cargo())->setNombre($nombre)->setDocumento('1')->setImagen('prueba.png');
        $this->guardar($candidato);

        return $candidato;
    }

    protected function ingresarComoAdministrador(): void
    {
        $usuario = (new Usuario())
            ->setEmail('admin@example.com')
            ->setNombre('Administración')
            ->setPassword('sin-uso')
            ->setRoles(['ROLE_ADMIN'])
            ->setEstado(true);
        $this->guardar($usuario);
        $this->cliente->loginUser($usuario);
    }

    /** Envía el formulario de la portada, como lo hace el lector de códigos QR. */
    protected function identificarse(string $documento, ?string $codigo = null): void
    {
        $codigo ??= $this->codigoDe($documento);
        $portada = $this->cliente->request('GET', '/');
        self::assertResponseIsSuccessful();
        $this->cliente->submit($portada->filter('form')->form([
            'ingreso_para_votar[documento]' => $documento,
            'ingreso_para_votar[codigo]' => $codigo,
        ]));
    }

    /** Código impreso en la tarjeta de quien tenga ese documento. */
    protected function codigoDe(string $documento): string
    {
        return static::getContainer()->get(CodigoVotacionService::class)->codigo((new Estudiante())->setDocumento($documento));
    }

    /** @return array<string, string> Campos del tarjetón, con una opción por cargo. */
    protected static function papeleta(Candidato ...$elegidos): array
    {
        $campos = [];
        foreach ($elegidos as $elegido) {
            $campos['votos['.$elegido->getVotacion()->getId().']'] = (string) $elegido->getId();
        }

        return $campos;
    }

    protected function votarPor(Candidato ...$elegidos): void
    {
        $tarjeton = $this->cliente->request('GET', '/tarjeton');
        self::assertResponseIsSuccessful();
        $this->cliente->submit($tarjeton->filter('form')->form(self::papeleta(...$elegidos)));
    }

    protected function contar(string $entidad): int
    {
        return $this->em()->getRepository($entidad)->count([]);
    }

    private function guardar(object ...$objetos): void
    {
        $em = $this->em();
        foreach ($objetos as $objeto) {
            $em->persist($objeto);
        }
        $em->flush();
    }
}
