# Sistema de votación escolar

Aplicación en Symfony 7.4 LTS para elecciones escolares: los estudiantes se identifican con su documento o código QR, votan en el tarjetón y la administración consulta la participación y los resultados.

## Requisitos

- PHP 8.2 o superior con las extensiones `ctype`, `iconv`, `zip`, `xmlreader` (para leer Excel) y la de tu base de datos (`pdo_mysql` o `pdo_pgsql`)
- Composer
- PostgreSQL, MySQL o MariaDB

## Instalación local

1. Instala las dependencias con `composer install`.
2. Crea `.env.local` con `DATABASE_URL` y los datos de la elección. Las variables y sus valores de ejemplo están en `.env`.
3. Crea la base de datos: `php bin/console doctrine:database:create`.
4. Crea las tablas: `php bin/console doctrine:migrations:migrate`.

### Si ya tenías las tablas creadas

La primera migración describe el esquema que ya existía. Márcala como aplicada y ejecuta el resto:

```
php bin/console doctrine:migrations:sync-metadata-storage
php bin/console doctrine:migrations:version 'DoctrineMigrations\Version20261230220000' --add
php bin/console doctrine:migrations:migrate
```

La segunda migración falla si hay documentos de estudiantes repetidos; corrígelos antes.

## Cargar estudiantes

En `/registrar_estudiantes` se sube un archivo `.xlsx` o `.csv` con las columnas sede, grado, grupo, nombre y documento. La aplicación muestra una revisión y solo guarda al confirmarla. Los estudiantes que ya existen se actualizan por su documento; los que no están en el archivo no se borran.

## Pruebas

`php bin/phpunit` usa una base SQLite temporal (requiere la extensión `pdo_sqlite`). Para probar con otro motor, define `DATABASE_URL` en el entorno. **Las pruebas borran las tablas** de la base que uses; con PostgreSQL, MySQL y MariaDB se añade `_test` a su nombre.
