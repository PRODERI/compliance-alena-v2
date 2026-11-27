#!/usr/bin/env bash
# Despliegue de Alena Compliance v2 (P10). Lo ejecuta una persona en el servidor, desde la carpeta de la app.
# Uso: deploy/deploy.sh [rama]   (por defecto main)
set -euo pipefail

BRANCH="${1:-main}"
cd "$(dirname "$0")/.."

echo "==> Modo mantenimiento"
php artisan down --retry=60 || true

echo "==> Código ($BRANCH)"
git fetch --prune origin
git checkout "$BRANCH"
git pull --ff-only origin "$BRANCH"

echo "==> Dependencias"
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
npm ci
npm run build

echo "==> Base de datos (al terminar se recrean las vistas por cliente)"
php artisan migrate --force

echo "==> Cachés"
php artisan optimize:clear
php artisan optimize
php artisan permission:cache-reset

echo "==> Colas: los workers toman el código nuevo"
php artisan queue:restart

echo "==> En línea"
php artisan up

echo "==> Verificación"
php artisan about --only=environment
APP_URL="$(grep -E "^APP_URL=" .env | cut -d= -f2- | tr -d "\"")"
curl -fsS "$APP_URL/up" > /dev/null && echo "Salud: OK"
