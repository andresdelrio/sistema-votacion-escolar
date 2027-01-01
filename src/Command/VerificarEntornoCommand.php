<?php

namespace App\Command;

use App\Service\EleccionActual;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:entorno:verificar', description: 'Comprueba que el servidor está bien configurado para la votación')]
class VerificarEntornoCommand extends Command
{
    /** Secreto que estuvo publicado en el repositorio: no debe volver a usarse. */
    private const SECRETO_PUBLICADO = 'ad894aa294aeecc1638e2f7fc3605b4a';

    public function __construct(
        private Connection $conexion,
        private EleccionActual $eleccion,
        #[Autowire('%kernel.environment%')] private string $entorno,
        #[Autowire('%kernel.debug%')] private bool $depuracion,
        #[Autowire('%kernel.project_dir%')] private string $raiz,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $errores = [];

        if ('prod' !== $this->entorno || $this->depuracion) {
            $errores[] = 'La aplicación debe ejecutarse con APP_ENV=prod y APP_DEBUG=0.';
        }

        $secreto = $this->variable('APP_SECRET');
        if (self::SECRETO_PUBLICADO === $secreto) {
            $errores[] = 'APP_SECRET es el que estuvo publicado en GitHub. Genera otro con: openssl rand -hex 32';
        } elseif (\strlen($secreto) < 32) {
            $errores[] = 'APP_SECRET está vacío o es corto. Genera uno con: openssl rand -hex 32';
        }

        // Solo se exige en las versiones que ya usan códigos de voto.
        if (isset($_ENV['CLAVE_CODIGOS_VOTO']) && \strlen($this->variable('CLAVE_CODIGOS_VOTO')) < 32) {
            $errores[] = 'CLAVE_CODIGOS_VOTO está vacía o es corta. Genera una con: openssl rand -hex 32';
        }

        foreach (['INSTITUCION', 'TIPO_DE_ELECCION', 'ANIO_ELECCION'] as $nombre) {
            if ('' === $this->variable($nombre)) {
                $errores[] = "Falta la variable $nombre.";
            }
        }

        $inicio = $this->fecha('INICIO_VOTACION', $errores);
        $fin = $this->fecha('FIN_VOTACION', $errores);
        if ($inicio && $fin && $inicio >= $fin) {
            $errores[] = 'INICIO_VOTACION debe ser anterior a FIN_VOTACION.';
        }
        try {
            $this->conexion->executeQuery('SELECT 1')->fetchOne();
        } catch (\Throwable) {
            $errores[] = 'No se pudo conectar a la base de datos. Revisa DATABASE_URL.';
        }

        foreach (['var', 'public/imagenes', 'public/uploads'] as $carpeta) {
            if (!is_writable($this->raiz.'/'.$carpeta)) {
                $errores[] = "La carpeta $carpeta no existe o no se puede escribir en ella.";
            }
        }

        if ($errores) {
            $io->error($errores);

            return Command::FAILURE;
        }

        // El horario guardado en el panel manda sobre las variables. Sin migraciones aún no hay tabla.
        if ($this->conexion->createSchemaManager()->tablesExist(['eleccion'])) {
            $inicio = $this->eleccion->inicio();
            $fin = $this->eleccion->fin();
        }
        if ($fin < new \DateTimeImmutable()) {
            $io->warning('La votación configurada ya terminó: nadie podrá votar.');
        }

        $io->success(sprintf(
            'Entorno correcto. Votación del %s al %s (hora de Colombia).',
            $inicio->format('d/m/Y H:i'),
            $fin->format('d/m/Y H:i'),
        ));

        return Command::SUCCESS;
    }

    private function variable(string $nombre): string
    {
        return trim((string) ($_ENV[$nombre] ?? $_SERVER[$nombre] ?? ''));
    }

    /** PHP convierte el 30 de febrero en 1 de marzo sin avisar; aquí se rechaza. */
    private function fecha(string $nombre, array &$errores): ?\DateTimeImmutable
    {
        $valor = str_replace('T', ' ', $this->variable($nombre));
        $fecha = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $valor, new \DateTimeZone('America/Bogota'));
        if (!$fecha || $fecha->format('Y-m-d H:i:s') !== $valor) {
            $errores[] = "$nombre no es una fecha válida. Usa el formato 2027-03-15 07:00:00.";

            return null;
        }

        return $fecha;
    }
}
