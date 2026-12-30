# shellcheck shell=bash
# shellcheck disable=SC2034  # VOLCADOR se usa en respaldo.sh
# Funciones compartidas por respaldo.sh y restaurar.sh. No se ejecuta directamente.
set -euo pipefail
umask 077

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

fallar() { echo "ERROR: $*" >&2; exit 1; }
necesita() { command -v "$1" >/dev/null 2>&1 || fallar "falta el programa '$1' (consulta docs/despliegue.md)"; }

# conectar VARIABLE: define MOTOR y BASE a partir de la URL guardada en esa variable.
conectar() {
    local salida
    salida="$(php "$RAIZ/deploy/conexion.php" "$TMP" "$1")" || fallar "no se pudo leer $1"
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
