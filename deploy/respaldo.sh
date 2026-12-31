#!/usr/bin/env bash
#
# Copia de seguridad cifrada de la base de datos y de las imágenes subidas.
#
# Variables, en el entorno o en .env.local:
#   RESPALDO_CLAVE_PUBLICA  (obligatoria) clave pública de age, "age1..."
#   RESPALDO_DIR            (obligatoria) carpeta de destino, fuera del sitio web
#   RESPALDO_DIAS           días que se conservan las copias (30)
#   RESPALDO_REMOTO         destino de rclone para una segunda copia, "remoto:carpeta"
#
# Uso: deploy/respaldo.sh [--solo-base] [etiqueta]
#
. "$(dirname "$0")/comun.sh"

IMAGENES=1
if [ "${1:-}" = --solo-base ]; then IMAGENES=0; shift; fi
ETIQUETA="${1:-diaria}"
[[ "$ETIQUETA" =~ ^[a-z0-9]+$ ]] || fallar "la etiqueta solo admite minúsculas y números"
buscar_php
for v in RESPALDO_CLAVE_PUBLICA RESPALDO_DIR RESPALDO_DIAS RESPALDO_REMOTO; do configurar "$v"; done
: "${RESPALDO_CLAVE_PUBLICA:?define RESPALDO_CLAVE_PUBLICA}"
: "${RESPALDO_DIR:?define RESPALDO_DIR}"
DIAS="${RESPALDO_DIAS:-30}"
[[ "$DIAS" =~ ^[0-9]+$ ]] || fallar "RESPALDO_DIAS debe ser un número"
necesita age
necesita gzip

mkdir -p "$RESPALDO_DIR"
RESPALDO_DIR="$(cd "$RESPALDO_DIR" && pwd)"
case "$RESPALDO_DIR/" in "$RAIZ/public/"*) fallar "RESPALDO_DIR no puede estar dentro de public/" ;; esac

conectar DATABASE_URL
TABLAS="$(numero_de_tablas)" || fallar "no se pudo consultar la base de datos"
[ "$TABLAS" -gt 0 ] || fallar "la base de datos está vacía; no se guarda la copia"

volcar() {
    if [ "$MOTOR" = pgsql ]; then
        pg_dump --clean --if-exists --no-owner --no-acl -d "$BASE"
    else
        "$VOLCADOR" --defaults-extra-file="$TMP/my.cnf" --single-transaction --skip-lock-tables \
            --no-tablespaces --triggers --default-character-set=utf8mb4 "$BASE"
    fi
}

PREFIJO="$RESPALDO_DIR/votacion-$(date +%Y%m%d-%H%M%S)-$ETIQUETA"
ARCHIVOS=()
# Se escribe con extensión .parcial y se renombra al final: una copia interrumpida nunca parece válida.
trap 'rm -rf "$TMP" "$PREFIJO".*.parcial' EXIT

volcar | gzip | age -r "$RESPALDO_CLAVE_PUBLICA" -o "$PREFIJO.sql.gz.age.parcial"
mv "$PREFIJO.sql.gz.age.parcial" "$PREFIJO.sql.gz.age"
ARCHIVOS+=("$PREFIJO.sql.gz.age")

if [ "$IMAGENES" = 1 ]; then
    CARPETAS=()
    for c in imagenes uploads; do [ -d "$RAIZ/public/$c" ] && CARPETAS+=("$c"); done
    if [ "${#CARPETAS[@]}" -gt 0 ]; then
        tar -C "$RAIZ/public" -cz "${CARPETAS[@]}" | age -r "$RESPALDO_CLAVE_PUBLICA" -o "$PREFIJO.imagenes.tar.gz.age.parcial"
        mv "$PREFIJO.imagenes.tar.gz.age.parcial" "$PREFIJO.imagenes.tar.gz.age"
        ARCHIVOS+=("$PREFIJO.imagenes.tar.gz.age")
    fi
fi

if [ -n "${RESPALDO_REMOTO:-}" ]; then
    necesita rclone
    for a in "${ARCHIVOS[@]}"; do rclone copy "$a" "$RESPALDO_REMOTO"; done
fi

find "$RESPALDO_DIR" -maxdepth 1 -type f -name 'votacion-*.age' -mtime "+$DIAS" -delete
printf 'Copia creada: %s\n' "${ARCHIVOS[@]}"
