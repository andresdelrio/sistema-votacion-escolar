# shellcheck shell=bash
# shellcheck disable=SC2034  # VOLCADOR se usa en respaldo.sh
# Funciones compartidas por los scripts de esta carpeta. No se ejecuta directamente.
set -euo pipefail
umask 077

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

# En cPanel se pueden subir programas como age a la carpeta bin del usuario.
PATH="${HOME:-/nonexistent}/bin:/usr/local/bin:/usr/bin:/bin:${PATH:-}"
export PATH

fallar() { echo "ERROR: $*" >&2; exit 1; }
necesita() { command -v "$1" >/dev/null 2>&1 || fallar "falta el programa '$1' (consulta docs/despliegue.md)"; }

# Define PHP: el primer PHP de consola con versión y extensiones suficientes. En cPanel, el
# comando "php" puede ser una versión distinta de la que usa el sitio. PHP_BIN permite fijarlo.
buscar_php() {
    local c detalle revisados='' comprobacion
    # shellcheck disable=SC2016
    comprobacion='
        $faltan = array_filter(["ctype", "dom", "fileinfo", "gd", "iconv", "mbstring", "pdo_mysql", "xmlreader", "zip"], fn ($e) => !extension_loaded($e));
        if (PHP_SAPI !== "cli") { echo "no es de consola"; exit(1); }
        if (PHP_VERSION_ID < 80300) { echo PHP_VERSION, ", se necesita 8.3 o superior"; exit(1); }
        if ($faltan) { echo PHP_VERSION, ", faltan extensiones: ", implode(", ", $faltan); exit(1); }'
    for c in ${PHP_BIN:+"$PHP_BIN"} \
        /opt/cpanel/ea-php84/root/usr/bin/php /opt/alt/php84/usr/bin/php \
        /opt/cpanel/ea-php83/root/usr/bin/php /opt/alt/php83/usr/bin/php php; do
        command -v "$c" >/dev/null 2>&1 || continue
        if detalle="$("$c" -r "$comprobacion" 2>/dev/null)"; then
            PHP="$c"
            return
        fi
        revisados+=$'\n'"  $c: ${detalle:-no se pudo ejecutar}"
    done
    fallar "no hay un PHP adecuado. Activa lo que falte en Select PHP Version (consulta docs/despliegue.md).${revisados}"
}

# configurar NOMBRE: completa una variable vacía con el valor guardado en .env.local.
configurar() {
    [ -n "${!1:-}" ] || printf -v "$1" '%s' "$("$PHP" "$RAIZ/deploy/variable.php" "$1")"
}

# conectar VARIABLE: define MOTOR y BASE a partir de la URL guardada en esa variable.
conectar() {
    local salida
    salida="$("$PHP" "$RAIZ/deploy/conexion.php" "$TMP" "$1")" || fallar "no se pudo leer $1"
    MOTOR="$(sed -n 1p <<<"$salida")"
    BASE="$(sed -n 2p <<<"$salida")"
    if [ "$MOTOR" = pgsql ]; then
        # shellcheck disable=SC1091
        . "$TMP/pg.env"
        necesita psql
    else
        CLIENTE="$(command -v mariadb || command -v mysql)" || fallar "falta el cliente de MariaDB"
        VOLCADOR="$(command -v mariadb-dump || command -v mysqldump)" || fallar "falta mariadb-dump"
    fi
}

# consulta SQL: imprime el resultado sin encabezados.
consulta() {
    if [ "$MOTOR" = pgsql ]; then
        psql -X -A -t -v ON_ERROR_STOP=1 -d "$BASE" -c "$1"
    else
        "$CLIENTE" --defaults-extra-file="$TMP/my.cnf" -N -B -e "$1" "$BASE"
    fi
}

numero_de_tablas() {
    if [ "$MOTOR" = pgsql ]; then
        consulta "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'public'"
    else
        consulta "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()"
    fi
}
