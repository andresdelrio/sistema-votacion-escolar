# Sistema de votación escolar

Aplicación en Symfony 7.4 LTS para elecciones escolares: los estudiantes se identifican con su código QR, o con su documento y su código de votación, votan en el tarjetón y la administración consulta la participación y los resultados.

## Requisitos

- PHP 8.2 o superior con las extensiones `ctype`, `iconv`, `pdo_mysql`, `zip` y `xmlreader` (las dos últimas, para leer Excel)
- Composer
- MariaDB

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

## Panel de administración

En `/panel` se ve el estado de la elección y lo que falta por preparar.

- **Elección.** Institución, nombre, año y horario se cambian en `/eleccion`. Hasta que se guarden allí, se usan `INSTITUCION`, `TIPO_DE_ELECCION`, `ANIO_ELECCION`, `INICIO_VOTACION` y `FIN_VOTACION`. Las horas son de Colombia. Con votos registrados no se cambian el año ni el inicio, y después del cierre tampoco se reabre. Para otra elección hay que vaciar antes las tablas `voto` y `sufragante`.
- **Candidatos.** Se agregan, editan y eliminan en `/candidatos`, donde también se añade el voto en blanco. No se pueden cambiar con la votación abierta ni con votos registrados.
- **Cuentas.** En `/usuarios` se crean cuentas de administrador, jurado (ve la participación) y observador (ve la participación y, después del cierre, los resultados).

## Cargar estudiantes

En `/registrar_estudiantes` se sube un archivo `.xlsx` o `.csv` con las columnas sede, grado, grupo, nombre y documento. La aplicación muestra una revisión y solo guarda al confirmarla. Los estudiantes que ya existen se actualizan por su documento; los que no están en el archivo no se borran.

## Seguridad

- **Códigos de votación.** Cada estudiante vota con su documento y un código personal, que se imprime en `/qr` y va dentro del QR. Define `CLAVE_CODIGOS_VOTO` en `.env.local` o en el servidor, con un valor de `openssl rand -hex 32`. Sin ella no se puede votar ni imprimir códigos. Cambiarla, o cambiar el año de la elección, invalida los códigos ya impresos.
- **Administradores.** No hay registro público. Crea la primera cuenta, o recupera el acceso, con `php bin/console app:crear-administrador correo@colegio.edu.co "Nombre"`; la contraseña se pide por teclado. Las cuentas inactivas no pueden ingresar.
- **Resultados.** Se ocultan mientras la votación está abierta.

## Pruebas

`php bin/phpunit` usa una base SQLite temporal (requiere la extensión `pdo_sqlite`). Para probar con otro motor, define `DATABASE_URL` en el entorno. **Las pruebas borran las tablas** de la base que uses; con MariaDB se añade `_test` a su nombre.
