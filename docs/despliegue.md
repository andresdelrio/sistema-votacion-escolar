# Despliegue y operación

Guía para instalar la aplicación en un servidor Linux con MariaDB, actualizarla, respaldarla y operarla el día de la votación. No depende de un proveedor concreto.

## Qué necesita el servidor

- PHP 8.4 con `ctype`, `iconv`, `intl`, `pdo_mysql`, `zip`, `xmlreader`, `gd` y OPcache, ejecutado con PHP-FPM
- MariaDB 10.11 o posterior, accesible solo desde el propio servidor
- Nginx o Apache con HTTPS. Sin HTTPS, el navegador no permite usar la cámara para leer los códigos QR
- Composer, `age` y el cliente de MariaDB (`mariadb-client`)

El sitio web debe apuntar a la carpeta `public/`, nunca a la raíz del proyecto: ahí están `.env.local` y el código.

## Configuración

Crea `.env.local` en el servidor. No se sube a Git.

```
APP_SECRET=            # openssl rand -hex 32
DATABASE_URL="mysql://votacion:CONTRASEÑA@127.0.0.1:3306/votacion?serverVersion=10.11.2-MariaDB&charset=utf8mb4"
INSTITUCION="Nombre del colegio"
TIPO_DE_ELECCION="Elección de personero"
ANIO_ELECCION=2027
INICIO_VOTACION="2027-03-15 07:00:00"
FIN_VOTACION="2027-03-15 15:00:00"
CLAVE_CODIGOS_VOTO=    # openssl rand -hex 32
```

- Protégelo con `chmod 600 .env.local`; el dueño debe ser el usuario que ejecuta PHP.
- Usa un usuario de MariaDB propio, con permisos solo sobre esa base, y una contraseña larga de letras y números. Los símbolos hay que codificarlos y duplicar el `%`.
- Las fechas van en hora de Colombia. Después de guardar los datos en `/eleccion`, valen los del panel y no estas variables.
- `CLAVE_CODIGOS_VOTO` la usan las versiones con códigos de voto. **No la cambies entre la impresión de los códigos y el cierre de la votación**: los códigos impresos dejarían de servir. Guárdala también fuera del servidor, porque las copias de seguridad no la incluyen.
- No definas `APP_ENV=dev` en el servidor. Si hay un proxy delante, configura `trusted_proxies` en Symfony para que reconozca HTTPS.

Si el servidor ya usó el `APP_SECRET` que estuvo publicado en GitHub, reemplázalo.

## Primera instalación

```
git clone https://github.com/andresdelrio/sistema-votacion-escolar.git votacion
cd votacion
# crea aquí .env.local
mkdir -p public/imagenes/candidatos public/imagenes/logo public/uploads
composer install --no-dev --optimize-autoloader
php bin/console doctrine:migrations:migrate
php bin/console app:entorno:verificar
```

Si la base ya tenía tablas, sigue antes el apartado «Si ya tenías las tablas creadas» del [README](../README.md). El servidor web debe poder escribir en `var/`, `public/imagenes/` y `public/uploads/`. Copia el escudo en `public/uploads/Escudo.png`.

`app:entorno:verificar` revisa el modo de producción, los secretos, las fechas, la base de datos y los permisos. No abras la votación si marca errores.

## Actualización

Publica versiones etiquetadas y no actualices el día de la votación.

```
deploy/respaldo.sh antes
git fetch --tags
git checkout v1.2.0
composer install --no-dev --optimize-autoloader
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console app:entorno:verificar
sudo systemctl reload php8.4-fpm
curl -f https://TU-DOMINIO/salud
```

**Para volver atrás:** haz `git checkout` de la etiqueta anterior y repite `composer install`. Si la actualización cambió tablas, restaura además la copia `antes`.

## Copias de seguridad

Las copias se cifran con una clave pública. El servidor puede crearlas, pero no leerlas.

**Preparar las claves, en un equipo distinto del servidor:**

```
age-keygen -o clave-votacion.txt
```

El archivo es la clave privada: guárdalo en dos memorias USB bajo custodia. Si se pierde, las copias no se pueden abrir. La clave pública (`age1...`) que muestra el comando va en el servidor.

**Programarlas con cron, con el usuario dueño del proyecto:**

```
RESPALDO_CLAVE_PUBLICA=age1...
RESPALDO_DIR=/var/respaldos/votacion
0 2 * * * /ruta/votacion/deploy/respaldo.sh diaria
```

Se conservan 30 días (`RESPALDO_DIAS`). Una copia en el mismo servidor no protege si el servidor falla: define `RESPALDO_REMOTO` con un destino de `rclone`, o descárgalas a otro equipo.

**Restaurar, por ejemplo en una base de ensayo vacía:**

```
export DATABASE_URL_DESTINO="mysql://usuario:clave@127.0.0.1:3306/ensayo?serverVersion=10.11.2-MariaDB&charset=utf8mb4"
deploy/restaurar.sh --clave clave-votacion.txt votacion-FECHA-diaria.sql.gz.age
```

Sin `DATABASE_URL_DESTINO` se usa la base de la aplicación. Si la base ya tiene tablas, el comando se detiene salvo que añadas `--reemplazar`. Al terminar muestra cuántos votos y sufragantes hay.

Las imágenes van en un archivo aparte:

```
age -d -i clave-votacion.txt votacion-FECHA-diaria.imagenes.tar.gz.age | tar -xz -C public
```

## Secreto del voto

Quien vea en qué orden se guardaron los votos y quiénes votaron podría relacionarlos. Por eso:

- La aplicación no escribe en sus registros las consultas a la base de datos.
- No hagas elecciones reales con `APP_ENV=dev`: el depurador guarda todas las consultas en `var/cache/dev/profiler`.
- Mantén desactivados el registro general y el binario de MariaDB (`general_log=OFF`, `skip-log-bin`), porque guardan cada voto en orden.
- Desactiva el registro de accesos del servidor web para `/registrarvoto`.
- Las copias frecuentes también revelan información: comparar dos seguidas muestra quién votó y qué votos entraron en ese intervalo. Tras el cierre, conserva solo la inicial y la final, y borra las intermedias.

## Vigilancia

`/salud` responde 200 si la base de datos funciona y 503 si no. La portada no sirve para esto: responde aunque la base esté caída. Configura un servicio de monitoreo que la consulte cada minuto y avise a dos personas.

En producción, los errores salen en JSON por la salida de errores de PHP. Con PHP-FPM, activa `catch_workers_output = yes` y comprueba que llegan a su registro.

## Día de la votación

**Una semana antes**

- [ ] Ensayar con los equipos y la red reales, con tantos votantes simultáneos como mesas habrá
- [ ] Restaurar una copia en una base de ensayo
- [ ] Congelar los cambios de código

**Antes de abrir**

- [ ] `php bin/console app:entorno:verificar` sin errores y `date` con la hora correcta
- [ ] Comprobar que hay cero votos y ejecutar `deploy/respaldo.sh inicial`
- [ ] Activar en cron la copia cada 10 minutos: `*/10 * * * * /ruta/votacion/deploy/respaldo.sh --solo-base votacion`
- [ ] Probar la cámara y el ingreso manual en cada mesa
- [ ] Tener una segunda conexión a internet y tarjetones en papel

**Durante la votación**

- [ ] Vigilar `/salud`, el espacio en disco y que se creen las copias
- [ ] Pasar a papel si la caída supera el tiempo acordado con el colegio

**Al cerrar**

- [ ] Comprobar que hay tantos votos como sufragantes
- [ ] Ejecutar `deploy/respaldo.sh final` y guardar esa copia fuera del servidor
- [ ] Desactivar la copia cada 10 minutos y borrar las intermedias, también en el destino remoto: `rm /var/respaldos/votacion/*-votacion.sql.gz.age`
