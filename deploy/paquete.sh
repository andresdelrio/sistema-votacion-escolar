#!/usr/bin/env bash
#
# Prepara en una carpeta la aplicación lista para subir a cPanel, con sus dependencias.
# GitHub Actions lo ejecuta en cada cambio y publica el resultado como "votacion-cpanel".
#
# Uso: deploy/paquete.sh carpeta-de-destino
#
. "$(dirname "$0")/comun.sh"
umask 022

DESTINO="${1:?indica la carpeta de destino}"
[ ! -e "$DESTINO/votacion" ] || fallar "ya existe $DESTINO/votacion"
necesita git
necesita composer
mkdir -p "$DESTINO/votacion"
cd "$DESTINO/votacion"
git -C "$RAIZ" archive HEAD | tar -x
git -C "$RAIZ" log -1 --format='%h %cs' > VERSION
rm -rf .github tests phpunit.dist.xml bin/phpunit .env.dev .env.test compose.yaml compose.override.yaml
APP_ENV=prod composer install --no-dev --optimize-autoloader --no-interaction --no-progress
rm -rf var
echo "Paquete preparado en $DESTINO/votacion"
