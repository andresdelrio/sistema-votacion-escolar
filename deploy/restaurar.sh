#!/usr/bin/env bash
#
# Restaura una copia creada con respaldo.sh.
#
# Uso: deploy/restaurar.sh --clave clave-privada.txt [--reemplazar] copia.sql.gz.age
#
# El destino es DATABASE_URL_DESTINO; si no está definida, DATABASE_URL.
# Si el destino ya tiene tablas, no hace nada salvo que se indique --reemplazar.
#
. "$(dirname "$0")/comun.sh"

CLAVE=''; REEMPLAZAR=0; COPIA=''
while [ $# -gt 0 ]; do
    case "$1" in
        --clave) CLAVE="${2:-}"; shift 2 || fallar "falta el archivo de --clave" ;;
        --reemplazar) REEMPLAZAR=1; shift ;;
        -*) fallar "opción desconocida: $1" ;;
        *) COPIA="$1"; shift ;;
    esac
done
[ -f "$CLAVE" ] || fallar "indica la clave privada con --clave"
[ -f "$COPIA" ] || fallar "no existe la copia '$COPIA'"
[[ "$COPIA" == *.sql.gz.age ]] || fallar "la copia debe terminar en .sql.gz.age"
necesita age
buscar_php

if [ -n "${DATABASE_URL_DESTINO:-}" ]; then conectar DATABASE_URL_DESTINO; else conectar DATABASE_URL; fi

# Se comprueba la copia entera antes de tocar la base de datos.
age -d -i "$CLAVE" "$COPIA" | gzip -t || fallar "la copia está dañada o la clave no corresponde"

TABLAS="$(numero_de_tablas)" || fallar "no se pudo consultar la base de datos"
if [ "$TABLAS" -gt 0 ] && [ "$REEMPLAZAR" = 0 ]; then
    fallar "la base '$BASE' ya tiene tablas; usa --reemplazar si quieres sobrescribirla"
fi

echo "Restaurando en la base '$BASE' ($MOTOR)..."
if [ "$MOTOR" = pgsql ]; then
    age -d -i "$CLAVE" "$COPIA" | gunzip | psql -X -q -v ON_ERROR_STOP=1 --single-transaction -d "$BASE" >/dev/null
else
    age -d -i "$CLAVE" "$COPIA" | gunzip | "$CLIENTE" --defaults-extra-file="$TMP/my.cnf" --default-character-set=utf8mb4 "$BASE"
fi

VOTOS="$(consulta 'SELECT COUNT(*) FROM voto')"
SUFRAGANTES="$(consulta 'SELECT COUNT(*) FROM sufragante')"
echo "Restauración terminada: $(consulta 'SELECT COUNT(*) FROM estudiante') estudiantes, $VOTOS votos, $SUFRAGANTES sufragantes."
[ "$VOTOS" = "$SUFRAGANTES" ] || echo "AVISO: el número de votos no coincide con el de sufragantes." >&2
