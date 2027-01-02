# Sistema de votación escolar

Aplicación en Symfony 7.4 LTS para elecciones escolares: los estudiantes se identifican con su código QR, o con su documento y su código de votación, votan en el tarjetón y la administración consulta la participación y los resultados.

## Requisitos

- PHP 8.3 o superior con las extensiones `ctype`, `iconv`, `pdo_mysql`, `zip` y `xmlreader` (para leer Excel), `gd` (para reducir las fotos) y `mbstring` (para las actas en PDF)
- Composer
- MariaDB

## Instalación local

1. Instala las dependencias con `composer install`.
2. Crea `.env.local`. Cambia el usuario, la contraseña y `serverVersion` por los de tu MariaDB, y las fechas para que la votación esté abierta:

   ```
   APP_ENV=dev
   DATABASE_URL="mysql://usuario:clave@127.0.0.1:3306/votacion?serverVersion=10.11.2-MariaDB&charset=utf8mb4"
   INSTITUCION="Nombre del colegio"
   TIPO_DE_ELECCION="Elección de personero"
   ANIO_ELECCION=2027
   INICIO_VOTACION="2026-12-30 07:00:00"
   FIN_VOTACION="2027-12-31 15:00:00"
   CLAVE_CODIGOS_VOTO=cambia-esto-por-32-caracteres-o-mas
   ```

3. Crea la base de datos y las tablas:

   ```
   php bin/console doctrine:database:create
   php bin/console doctrine:migrations:migrate
   ```

4. Crea tu usuario administrador: `php bin/console app:crear-administrador correo@colegio.edu.co "Nombre"`.
5. Inicia la aplicación con `php -S 127.0.0.1:8000 -t public` y abre <http://127.0.0.1:8000/login>.

### Si ya tenías las tablas creadas

La primera migración describe el esquema que ya existía. Márcala como aplicada y ejecuta el resto:

```
php bin/console doctrine:migrations:sync-metadata-storage
php bin/console doctrine:migrations:version 'DoctrineMigrations\Version20261230220000' --add
php bin/console doctrine:migrations:migrate
```

La segunda migración falla si hay documentos de estudiantes repetidos; corrígelos antes. La tercera se detiene si hay votos guardados, porque recrea esa tabla.

## Panel de administración

En `/panel` se ve el estado de la elección y lo que falta por preparar.

- **Elección.** Institución, nombre, año y horario se cambian en `/eleccion`. Hasta que se guarden allí, se usan `INSTITUCION`, `TIPO_DE_ELECCION`, `ANIO_ELECCION`, `INICIO_VOTACION` y `FIN_VOTACION`. Las horas son de Colombia. Con votos registrados no se cambian el año ni el inicio, y después del cierre tampoco se reabre ni se cargan estudiantes, para no alterar la participación.
- **Escudo.** Se sube, cambia o quita en `/eleccion/escudo`. Se guarda en `public/uploads/Escudo.png`, que se conserva al actualizar y va en las copias de seguridad.
- **Otra elección.** En `/eleccion/nueva`, con la votación cerrada o sin iniciar, se borran los votos y se ponen los datos de la siguiente. Se elige si se borran también los candidatos y los estudiantes, y se confirma con una frase y la contraseña. Los totales de cada cargo quedan en `/eleccion/anteriores` y los cargos se conservan. Una función que guarde otros datos de la jornada debe borrarlos al recibir el evento `eleccion.preparar` (ver `PrepararEleccionService`).
- **Historial.** En `/historial`, solo para administradores, consta quién cambió la elección, los candidatos, los estudiantes, las cuentas o el simulacro, y cuándo. No guarda votos, quién votó ni a quién habilita la mesa; de contraseñas, documentos y fotos solo dice que cambiaron. Se conserva al preparar otra elección, pero si se borran los estudiantes también se borran sus nombres. Los cambios de `Eleccion`, `Votacion` (los cargos), `Candidato` y `Usuario` se anotan solos (`HistorialListener`); los demás se anotan con `HistorialService::registrar()`.
- **Candidatos.** Se agregan, editan y eliminan en `/candidatos`, donde también se añade el voto en blanco. No se pueden cambiar con la votación abierta ni con votos registrados.
- **Cargos.** En `/candidatos` se agregan otros cargos para la misma jornada, como contralor. Con uno solo no cambia nada para el votante. Con varios ve un tarjetón por cargo, revisa sus elecciones y confirma todo junto: un envío guarda un voto por cargo y un sufragante, o nada. Un cargo sin opciones no sale en la votación. Si el nombre de la elección menciona solo algunos de los cargos, el título general los nombra a todos (ver `EleccionActual::nombre()`). Las elecciones parciales no llegan al servidor y no se guarda qué votos son de una misma persona (ver `TarjetonService`).
- **Participación.** `/participacion` muestra cuántos estudiantes han votado por sede, grado y grupo, y se actualiza sola cada 30 segundos mientras la votación está abierta. Al tocar un grupo se ve quién falta. Nunca muestra votos por candidato, para proteger el secreto del voto.
- **Propuestas.** Cada candidato lleva hasta cinco, que se escriben al agregarlo o editarlo. Se ven en `/propuestas`, sin iniciar sesión, desde que se publican en `/candidatos`; mientras tanto solo las ve el administrador. Al publicar se guardan también los datos actuales de `/eleccion`. Antes de abrir la votación, la portada enlaza esa página.
- **Actas.** En `/actas` se descargan en PDF el acta de apertura, que certifica la urna en cero, y la de cierre, con la participación y los votos. La de cierre solo se genera al terminar la votación y no declara a nadie elegido. Ambas llevan espacio para las firmas. Con varios cargos hay un acta de cierre por cargo y una sola de apertura, con las opciones de todos.
- **Simulacro.** En `/panel/simulacro` se inicia una práctica antes de la jornada. La portada abre entonces el mismo recorrido, con un aviso visible y candidatos ficticios: un tarjetón de práctica por cada cargo que tenga opciones al iniciarla, todos en un solo envío. Si después cambian los cargos, hay que iniciar otra. El panel muestra los votos de práctica por cargo y comprueba que sean tantos como los participantes. La práctica acepta las tarjetas de prueba que se imprimen allí y las de los estudiantes. Dura hasta 8 horas, o hasta que inicie la votación. Sus votos van en tablas propias (`voto_simulacro` y `sufragante_simulacro`), así que no cuentan en la participación, los resultados ni las actas.
- **Cuentas.** En `/usuarios` se crean cuentas de administrador, jurado (atiende la mesa y ve la participación y el acta de apertura) y observador (ve la participación, el acta de apertura y, después del cierre, los resultados y el acta de cierre).
- **Mesa de jurados.** En `/mesa` el jurado busca al estudiante por documento o nombre, o escanea su tarjeta, comprueba su identidad y lo habilita para un voto. Se ve si ya votó, nunca por quién. Al principio la mesa no es obligatoria y se vota solo con la tarjeta o el código; el administrador la hace obligatoria, o deja de exigirla, desde esa misma página. Cada jurado entra con su cuenta en un equipo distinto al de votación.

## Seguridad

- **Códigos de votación.** Cada estudiante vota con su documento y un código personal, que se imprime en `/qr` y va dentro del QR. Define `CLAVE_CODIGOS_VOTO` en `.env.local` o en el servidor, con un valor de `openssl rand -hex 32`. Sin ella no se puede votar ni imprimir códigos. Cambiarla, o cambiar el año de la elección, invalida los códigos ya impresos.
- **Administradores.** No hay registro público. Crea la primera cuenta, o recupera el acceso, con `php bin/console app:crear-administrador correo@colegio.edu.co "Nombre"`; la contraseña se pide por teclado. Las cuentas inactivas no pueden ingresar.
- **Resultados.** Se ocultan mientras la votación está abierta. Después del cierre, un administrador puede publicarlos desde `/resultados`: quedan a la vista de cualquiera en `/escrutinio`, con descarga en Excel, hasta que los retire. La página muestra el conteo, pero no declara a nadie elegido. Con varios cargos, cada uno tiene su conteo, su Excel y su publicación, y se avisa si sus votos no coinciden con los sufragantes. Si se cambia el horario para otra elección, la publicación anterior deja de valer.

## Servidor

La instalación en cPanel, las copias de seguridad y la lista para el día de la votación están en [docs/despliegue.md](docs/despliegue.md).

## Tarjetón accesible

El ícono de accesibilidad, en la esquina superior derecha del tarjetón, muestra los controles de letra grande, alto contraste y lectura en voz alta de las opciones; al tocarlo de nuevo, los oculta y vuelve a la vista normal. También se puede votar solo con el teclado. Las ayudas se apagan para el siguiente votante. Los botones **Escuchar** aparecen si el equipo tiene una voz en español; en Windows y Android se instala en los ajustes de texto a voz. Nunca se lee en voz alta la opción elegida, pero conviene usar audífonos.

## Cargar estudiantes

En `/registrar_estudiantes` se sube un archivo `.xlsx` o `.csv` con las columnas sede, grado, grupo, nombre y documento. La aplicación muestra una revisión y solo guarda al confirmarla. Los estudiantes que ya existen se actualizan por su documento; los que no están en el archivo no se borran.

Para inscribir a una sola persona está `/registrar_estudiantes/nuevo`. Si el documento ya existe, avisa y no cambia nada.

Para corregir o retirar a una persona, o imprimir solo su tarjeta QR, se busca por documento o nombre en `/registrar_estudiantes`. Cambiar el documento cambia el código, así que la tarjeta impresa deja de servir. A quien ya votó se le corrigen el nombre y el grupo, pero no el documento, y no se puede retirar. Después del cierre, con votos registrados, no se corrige ni se retira a nadie.

## Pruebas

`php bin/phpunit` usa una base SQLite temporal (requiere la extensión `pdo_sqlite`). Para probar con otro motor, define `DATABASE_URL` en el entorno. **Las pruebas borran las tablas** de la base que uses; con MariaDB se añade `_test` a su nombre.
