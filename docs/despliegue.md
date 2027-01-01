# Despliegue en cPanel

Guía para instalar la aplicación en un alojamiento con cPanel, actualizarla, respaldarla y operarla el día de la votación. Todo se puede hacer **sin acceso SSH**; donde haya Terminal, es más rápido.

En los ejemplos, `USUARIO` es tu usuario de cPanel y `votacion.colegio.edu.co` el subdominio.

## Antes de empezar

Comprueba en tu plan:

- **PHP 8.4** (también sirve 8.3) en *Select PHP Version* o *MultiPHP Manager*. La aplicación no se ha probado con 8.5.
- **MariaDB.** Anota la versión, que aparece en la portada de phpMyAdmin.
- **Trabajos de cron** (*Cron Jobs*).
- **Un subdominio.** cPanel no permite cambiar la carpeta del dominio principal, que siempre es `public_html`, y esta aplicación necesita que el sitio apunte a `votacion/public`.

## 1. Descargar el paquete

GitHub prepara un archivo listo para subir, con todas las dependencias, cada vez que se sube un cambio. En [Actions](https://github.com/andresdelrio/sistema-votacion-escolar/actions), abre la última ejecución correcta de la rama aprobada y descarga `votacion-cpanel` en *Artifacts*. Hay que haber iniciado sesión en GitHub, y el archivo se conserva 30 días.

## 2. Preparar cPanel

1. En **Administrador de archivos** (*File Manager*), sube el `.zip` a la carpeta de inicio (`/home/USUARIO`), **no** a `public_html`, y extráelo. Queda `/home/USUARIO/votacion`.
2. Con el paquete ya extraído, entra en **Dominios** (*Domains* → *Create A New Domain*) y llena el formulario así:

   | Campo | Valor |
   | --- | --- |
   | Tipo | *Registered Domain* |
   | *Domain* | El subdominio completo, por ejemplo `votacion.colegio.edu.co`. Si cPanel sugiere uno con el dominio repetido, elige *Just Use…* |
   | *Share document root* | **Sin marcar**. No se puede cambiar después, y marcado mostraría el sitio principal |
   | *Document Root* | Borra lo que sugiere cPanel y escribe exactamente `votacion/public` |

   La casilla ya empieza en la carpeta de inicio: no escribas `/home/USUARIO` ni `public_html`. Al pulsar *Submit*, la lista debe mostrar `/votacion/public` para el subdominio. Nunca uses `votacion` a secas: dejaría expuestos la configuración y el código.
3. Elige la versión de PHP como se explica en el apartado siguiente.
4. En **Bases de datos MySQL**, crea una base **nueva y vacía** y un usuario con una contraseña larga de letras y números. Añade el usuario a la base con todos los privilegios.
5. En **SSL/TLS Status**, comprueba que el subdominio tiene certificado y activa **Force HTTPS Redirect** en **Dominios**, solo en la fila del subdominio. Sin HTTPS, el navegador no permite usar la cámara.

### Elegir PHP sin afectar el sitio principal

Muchos cPanel tienen dos herramientas. *MultiPHP Manager* fija la versión de cada dominio. *Select PHP Version* (PHP Selector) permite además activar extensiones, pero solo actúa en los dominios que usan la versión predeterminada del servidor, que aparece como `native`.

1. En **MultiPHP Manager**, anota la versión del dominio principal. Si dice `inherit`, asígnale de forma explícita la que está usando antes de seguir; si no, el paso 3 también lo cambiaría. **Si ya tiene una fija, como `ea-php83`, no la toques:** el resto de los pasos no le afecta.
2. En la misma pantalla, deja el subdominio de votación en `inherit`.
3. En **Select PHP Version**, pestaña *Account Global Settings*, cambia `native` por **8.4**. Con `native` no se pueden activar extensiones.
4. En la lista de extensiones que aparece, activa `dom`, `fileinfo`, `gd`, `mbstring`, `pdo_mysql` (puede llamarse `nd_pdo_mysql`; activa solo una de las dos), `xmlreader` y `zip`. Conviene activar también `intl` y `opcache`. `ctype` e `iconv` suelen venir incluidas.
5. En la pestaña *Per Domain Settings*, comprueba que el subdominio aparece con 8.4 y que el dominio principal conserva su versión. Abre también el sitio principal para confirmarlo.

Este cambio también define la versión del comando `php` en la Terminal y en cron. Si el sitio principal tiene tareas de cron con `php`, comprueba que sigan funcionando.

Si tu cPanel no tiene *Select PHP Version*, asigna PHP 8.4 al subdominio en *MultiPHP Manager*. En ese caso, las extensiones que falten las activa el proveedor.

## 3. Instalar

El instalador es `deploy/cpanel.sh`. Se ejecuta dos veces: la primera crea la configuración y la segunda instala.

**Con Terminal:**

```
bash ~/votacion/deploy/cpanel.sh
```

**Sin Terminal:** en *Cron Jobs*, crea un trabajo cada cinco minutos con el comando siguiente. Cuando aparezca el resultado en `instalacion.log`, **borra el trabajo**.

```
bash /home/USUARIO/votacion/deploy/cpanel.sh > /home/USUARIO/instalacion.log 2>&1
```

Después de la primera ejecución:

1. En el Administrador de archivos, activa *Mostrar archivos ocultos* en la configuración y edita `votacion/.env.local`.
2. Completa `DATABASE_URL`. cPanel añade tu usuario delante de los nombres:

   ```
   DATABASE_URL="mysql://USUARIO_votar:CONTRASEÑA@localhost:3306/USUARIO_votacion?serverVersion=10.11.2-MariaDB&charset=utf8mb4"
   ```

   En `serverVersion` pon la versión que anotaste, seguida de `-MariaDB`. Si la contraseña tiene símbolos, hay que codificarlos y duplicar el `%`.
3. Para crear la primera cuenta de administración sin Terminal, crea `votacion/administrador.txt` con tres líneas: correo, nombre y contraseña de al menos 12 caracteres. El instalador lo borra al usarlo. Con Terminal también puedes usar `php bin/console app:crear-administrador`.
4. Vuelve a ejecutar el instalador. Debe terminar con «Entorno correcto».

Por último, ingresa como administrador y sube el escudo en `/eleccion/escudo`, abre `https://votacion.colegio.edu.co/salud` y comprueba que responde `{"estado":"ok"}`. El nombre de la institución y el horario se cambian en `/eleccion`.

**Guarda fuera del servidor una copia de `CLAVE_CODIGOS_VOTO`**, que está en `.env.local`. No la cambies entre la impresión de los códigos y el cierre: los códigos impresos dejarían de servir. Las copias de seguridad no la incluyen.

El instalador y las copias buscan por su cuenta un PHP 8.4 u 8.3 con las extensiones necesarias, aunque el comando `php` sea otra versión. Si no lo encuentran, muestran qué le falta a cada uno: actívalo en *Select PHP Version* y repite. Para fijar uno, pon su ruta delante, por ejemplo `PHP_BIN=/opt/alt/php84/usr/bin/php bash ...`.

## 4. Copias de seguridad

Las copias se cifran con una clave pública. El servidor puede crearlas, pero no leerlas.

1. En tu computador, instala `age` (en Windows: `winget install FiloSottile.age`) y ejecuta `age-keygen -o clave-votacion.txt`. Ese archivo es la clave privada: guárdalo en dos memorias USB. **Si se pierde, las copias no se pueden abrir.**
2. Descarga la versión de `age` para Linux (`linux-amd64`) desde [su página](https://github.com/FiloSottile/age/releases). Sube el programa `age` a `/home/USUARIO/bin/` y ponle permisos `755`.
3. Completa en `.env.local`:

   ```
   RESPALDO_CLAVE_PUBLICA=age1...
   RESPALDO_DIR=/home/USUARIO/respaldos
   ```

4. Crea en *Cron Jobs* un trabajo diario. cPanel enviará un correo solo si falla:

   ```
   bash /home/USUARIO/votacion/deploy/respaldo.sh diaria > /dev/null
   ```

Se conservan 30 días (`RESPALDO_DIAS`). Descárgalas con regularidad: si falla el servidor, se pierden con él. Si tienes `rclone`, `RESPALDO_REMOTO` las envía a otro lugar.

Para el día de la votación, el comando que se repite cada 10 minutos es:

```
bash /home/USUARIO/votacion/deploy/respaldo.sh --solo-base votacion > /dev/null
```

### Restaurar

**Sin Terminal:** descarga la copia, descífrala en tu computador e impórtala en phpMyAdmin, dentro de la base que quieras restaurar:

```
age -d -i clave-votacion.txt -o copia.sql.gz votacion-FECHA-diaria.sql.gz.age
```

La copia reemplaza las tablas existentes. Borra el archivo descifrado al terminar.

**Con Terminal:** `bash deploy/restaurar.sh --clave clave-votacion.txt COPIA`. Si la base ya tiene tablas, se detiene salvo que añadas `--reemplazar`. Para ensayar en otra base, define antes `DATABASE_URL_DESTINO`. Borra la clave privada del servidor cuando acabes.

Las imágenes van en el archivo `.imagenes.tar.gz.age`, que se descifra igual y se extrae en `votacion/public`.

## 5. Actualizar

No actualices el día de la votación.

1. Descarga el paquete nuevo.
2. Si existe `votacion-anterior`, bórrala. Cambia el nombre de `votacion` a `votacion-anterior`. Desde este momento el sitio no responde.
3. Extrae el paquete nuevo en `/home/USUARIO`.
4. Ejecuta el instalador, en la Terminal o con un trabajo de cron que después borras:

   ```
   bash /home/USUARIO/votacion/deploy/cpanel.sh --desde /home/USUARIO/votacion-anterior
   ```

   Copia la configuración, las imágenes y la versión de PHP elegida, respalda la base y actualiza las tablas. Si la copia de seguridad falla, no cambia nada.
5. Abre `/salud` y prueba el ingreso.

**Para volver atrás**, borra `votacion` y devuelve su nombre a `votacion-anterior`. Si la actualización cambió tablas, restaura además la copia `antes`.

## Secreto del voto

- La aplicación no escribe en sus registros las consultas a la base de datos.
- No hagas elecciones reales con `APP_ENV=dev`: el depurador guarda todas las consultas.
- El proveedor administra el servidor y podría ver la base de datos. Es una limitación de cualquier alojamiento compartido.
- Comparar dos copias seguidas muestra quién votó y qué votos entraron en ese intervalo. Tras el cierre, conserva solo la inicial y la final.

## Vigilancia

`/salud` responde 200 si la base de datos funciona y 503 si no. La portada no sirve para esto: responde aunque la base esté caída. Configura un servicio de monitoreo que la consulte cada minuto y avise a dos personas.

Los errores quedan en `votacion/var/log/`, en un archivo por día, durante 30 días. Los errores previos a la aplicación aparecen en *Errores*, en cPanel.

Los planes compartidos limitan los procesos simultáneos. Durante el ensayo, revisa *Uso de recursos* en cPanel; si se alcanza un límite, pide al proveedor que lo amplíe antes de la votación.

## Día de la votación

**Una semana antes**

- [ ] Ensayar con los equipos y la red reales, con tantos votantes simultáneos como mesas habrá
- [ ] Restaurar una copia en una base de ensayo
- [ ] Congelar los cambios de código

**Antes de abrir**

- [ ] Comprobar en el panel el horario de la votación y que hay cero votos
- [ ] Descargar en **Actas** el acta de apertura, antes del primer voto, e imprimirla para las firmas
- [ ] Crear la copia inicial (`respaldo.sh inicial`) y activar en cron la copia cada 10 minutos
- [ ] Probar la cámara y el ingreso manual en cada mesa
- [ ] Decidir en `/mesa` si un jurado debe habilitar a cada estudiante
- [ ] Tener una segunda conexión a internet y tarjetones en papel

**Durante la votación**

- [ ] Vigilar `/salud`, el espacio en disco y que se creen las copias
- [ ] Pasar a papel si la caída supera el tiempo acordado con el colegio

**Al cerrar**

- [ ] Comprobar que hay tantos votos como sufragantes
- [ ] Descargar en **Actas** el acta de cierre, imprimirla y firmarla
- [ ] Crear la copia final (`respaldo.sh final`) y descargarla
- [ ] Quitar de cron la copia cada 10 minutos y borrar en `respaldos` los archivos que terminan en `-votacion.sql.gz.age`
- [ ] Publicar los resultados desde **Resultados**, cuando el colegio lo autorice
- [ ] Antes de **Preparar otra elección**, comprobar que la copia final está descargada: borra los votos
