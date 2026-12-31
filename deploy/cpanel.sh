#!/usr/bin/env bash
#
# Instala o actualiza la aplicación en cPanel. Se ejecuta desde la Terminal o, si el plan
# no la tiene, como tarea de cron de una sola vez. Se puede repetir sin riesgo.
#
# Uso: bash deploy/cpanel.sh [--desde ../votacion-anterior] [--sin-copia]
#
#   --desde      carpeta de la versión anterior: se copian su configuración e imágenes
#   --sin-copia  permite actualizar una base con datos sin hacer antes una copia
#
. "$(dirname "$0")/comun.sh"
# Apache sirve los archivos estáticos con otro usuario: deben poder leerse.
umask 022

ANTERIOR=''; COPIA=1
while [ $# -gt 0 ]; do
    case "$1" in
        --desde) ANTERIOR="${2:-}"; shift 2 || fallar "falta la carpeta de --desde" ;;
        --sin-copia) COPIA=0; shift ;;
        *) fallar "opción desconocida: $1" ;;
    esac
done
paso() { echo "==> $*"; }
consola() { "$PHP" "$RAIZ/bin/console" --no-interaction "$@"; }

buscar_php
paso "PHP: $PHP ($("$PHP" -r 'echo PHP_VERSION;'))"
[ -f "$RAIZ/vendor/autoload_runtime.php" ] || fallar "falta la carpeta vendor/: usa el paquete de GitHub Actions o ejecuta 'composer install --no-dev --optimize-autoloader'"
export APP_ENV=prod APP_DEBUG=0

if [ -n "$ANTERIOR" ]; then
    [ -f "$ANTERIOR/.env.local" ] || fallar "no hay una versión anterior en '$ANTERIOR'"
    ANTERIOR="$(cd "$ANTERIOR" && pwd)"
    [ "$ANTERIOR" != "$RAIZ" ] || fallar "--desde debe ser otra carpeta"
    paso "Copiar configuración e imágenes de $ANTERIOR"
    [ -f "$RAIZ/.env.local" ] || cp -p "$ANTERIOR/.env.local" "$RAIZ/.env.local"
    for c in imagenes uploads; do
        [ -d "$ANTERIOR/public/$c" ] || continue
        mkdir -p "$RAIZ/public/$c"
        cp -Rp "$ANTERIOR/public/$c/." "$RAIZ/public/$c/"
    done
    # cPanel guarda en estos archivos la versión de PHP y sus opciones elegidas para el sitio.
    for a in .user.ini php.ini; do
        [ ! -f "$ANTERIOR/public/$a" ] || cp -p "$ANTERIOR/public/$a" "$RAIZ/public/$a"
    done
    if [ -f "$ANTERIOR/public/.htaccess" ] && ! grep -q 'BEGIN cPanel-generated' "$RAIZ/public/.htaccess"; then
        sed -n '/BEGIN cPanel-generated/,/END cPanel-generated/p' "$ANTERIOR/public/.htaccess" >> "$RAIZ/public/.htaccess"
    fi
fi

if [ ! -f "$RAIZ/.env.local" ]; then
    (
        umask 077
        # shellcheck disable=SC2016
        "$PHP" -r '
            $s = fn () => bin2hex(random_bytes(32));
            echo "APP_SECRET={$s()}\n",
                "# No la cambies entre la impresión de los códigos y el cierre. Guárdala también fuera del servidor.\n",
                "CLAVE_CODIGOS_VOTO={$s()}\n",
                "DATABASE_URL=\"mysql://USUARIO:CONTRASENA@localhost:3306/BASE?serverVersion=10.11.2-MariaDB&charset=utf8mb4\"\n",
                "INSTITUCION=\"Nombre del colegio\"\nTIPO_DE_ELECCION=\"Elección de personero\"\nANIO_ELECCION=", date("Y"), "\n",
                "INICIO_VOTACION=\"2000-01-01 07:00:00\"\nFIN_VOTACION=\"2000-01-01 15:00:00\"\n",
                "RESPALDO_CLAVE_PUBLICA=\nRESPALDO_DIR=\n";
        ' > "$RAIZ/.env.local"
    )
    echo "Se creó .env.local con claves nuevas. Complétalo con los datos de la base y vuelve a ejecutar este comando."
    exit 0
fi
chmod 600 "$RAIZ/.env.local"
! grep -q 'USUARIO:CONTRASENA@' "$RAIZ/.env.local" || fallar "completa DATABASE_URL en .env.local"

paso "Preparar carpetas"
mkdir -p "$RAIZ/var/log" "$RAIZ/public/imagenes/candidatos" "$RAIZ/public/imagenes/logo" "$RAIZ/public/uploads"

conectar DATABASE_URL
TABLAS="$(numero_de_tablas)" || fallar "no se pudo consultar la base de datos: revisa DATABASE_URL"
if [ "$TABLAS" -gt 0 ] && [ "$COPIA" = 1 ]; then
    paso "Copia de seguridad previa"
    PHP_BIN="$PHP" bash "$RAIZ/deploy/respaldo.sh" antes || fallar "no se actualizó nada porque falló la copia; corrige el error o usa --sin-copia"
fi

paso "Limpiar la caché"
rm -rf "$RAIZ/var/cache/prod"
consola cache:clear --quiet

paso "Actualizar las tablas"
consola doctrine:migrations:migrate --allow-no-migration

if [ -f "$RAIZ/administrador.txt" ]; then
    paso "Crear la cuenta de administración"
    { IFS= read -r CORREO; IFS= read -r NOMBRE; IFS= read -r CONTRASENA || [ -n "$CONTRASENA" ]; } < <(tr -d '\r' < "$RAIZ/administrador.txt") \
        || fallar "administrador.txt debe tener tres líneas: correo, nombre y contraseña"
    printf '%s\n' "$CONTRASENA" | "$PHP" "$RAIZ/bin/console" app:crear-administrador "$CORREO" "$NOMBRE"
    rm -f "$RAIZ/administrador.txt"
fi

paso "Verificar"
consola app:entorno:verificar
echo "Listo. Abre https://TU-DOMINIO/salud y comprueba que responde {\"estado\":\"ok\"}."
