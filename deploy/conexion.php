<?php

/*
 * Lee DATABASE_URL (o DATABASE_URL_DESTINO, si se pide) y escribe en un directorio
 * temporal los archivos de credenciales que usan los clientes de la base de datos.
 * Así la contraseña nunca aparece en la lista de procesos.
 *
 * Uso: php deploy/conexion.php <directorio> [VARIABLE]
 * Imprime dos líneas: el motor (mysql o pgsql) y el nombre de la base de datos.
 */

use Doctrine\DBAL\Tools\DsnParser;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

$directorio = $argv[1] ?? '';
$variable = $argv[2] ?? 'DATABASE_URL';
if (!is_dir($directorio)) {
    fwrite(STDERR, "Falta el directorio temporal.\n");
    exit(2);
}

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
$url = $_SERVER[$variable] ?? $_ENV[$variable] ?? '';
if ('' === $url) {
    fwrite(STDERR, "La variable $variable está vacía.\n");
    exit(2);
}

// doctrine.yaml lee la URL con "resolve:", donde un signo % literal se escribe %%.
$url = str_replace('%%', '%', $url);

$p = (new DsnParser([
    'mysql' => 'pdo_mysql', 'mariadb' => 'pdo_mysql', 'mysql2' => 'pdo_mysql',
    'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql', 'pgsql' => 'pdo_pgsql',
]))->parse($url);

$motor = match ($p['driver'] ?? '') {
    'pdo_mysql' => 'mysql',
    'pdo_pgsql' => 'pgsql',
    default => null,
};
if (null === $motor || empty($p['dbname'])) {
    fwrite(STDERR, "Solo se admiten bases MariaDB/MySQL y PostgreSQL con nombre.\n");
    exit(2);
}

umask(0077);
$host = $p['host'] ?? '127.0.0.1';
if ('mysql' === $motor) {
    $q = static fn (string $v): string => '"'.addcslashes($v, '\\"').'"';
    $lineas = ['[client]', 'host='.$q($host), 'port='.($p['port'] ?? 3306), 'user='.$q($p['user'] ?? '')];
    if (isset($p['password'])) {
        $lineas[] = 'password='.$q($p['password']);
    }
    if (isset($p['unix_socket'])) {
        $lineas[] = 'socket='.$q($p['unix_socket']);
    }
    if (in_array($host, ['127.0.0.1', '::1', 'localhost'], true)) {
        // Desde la versión 11.4, el cliente de MariaDB exige TLS también en el propio equipo.
        // Con un servidor remoto se deja activado para no enviar los datos sin cifrar.
        $lineas[] = 'loose-ssl=0';
    }
    file_put_contents("$directorio/my.cnf", implode("\n", $lineas)."\n");
} else {
    $q = static fn (string $v): string => addcslashes($v, ':\\');
    $puerto = (string) ($p['port'] ?? 5432);
    file_put_contents("$directorio/pgpass", implode(':', ['*', '*', '*', $q($p['user'] ?? ''), $q($p['password'] ?? '')])."\n");
    file_put_contents("$directorio/pg.env", sprintf(
        "export PGHOST=%s PGPORT=%s PGUSER=%s PGPASSFILE=%s\n",
        escapeshellarg($host), escapeshellarg($puerto), escapeshellarg($p['user'] ?? ''), escapeshellarg("$directorio/pgpass")
    ));
}

echo $motor, "\n", $p['dbname'], "\n";
