#!/bin/bash

set -euo pipefail

BRANCH="${DEPLOY_BRANCH:-transporte-backend}"

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m'

log_step() {
    echo -e "${YELLOW}▶ $1${NC}"
}

log_success() {
    echo -e "${GREEN}✔ $1${NC}"
}

log_error() {
    echo -e "${RED}✘ $1${NC}"
}

cleanup() {
    log_error "Despliegue fallido. Saliendo de modo mantenimiento..."
    php artisan up 2>/dev/null || true
}

trap cleanup EXIT

log_step "Verificando extensiones PHP requeridas (ldap, pdo_mysql, mbstring, xml, zip, gd)..."
for ext in ldap pdo_mysql mbstring xml zip gd; do
    if ! php -m | grep -qi "^${ext}$"; then
        log_error "Falta la extensión PHP requerida: ${ext}"
        exit 1
    fi
done

log_step "Entrando en modo mantenimiento..."
php artisan down --retry=60

log_step "Descargando últimos cambios de la rama ${BRANCH}..."
git fetch origin
git checkout "${BRANCH}"
git pull origin "${BRANCH}"

log_step "Instalando dependencias de Composer (producción, sin dev)..."
composer install --no-dev --optimize-autoloader --no-interaction

log_step "Ejecutando migraciones pendientes (sin borrar datos)..."
php artisan migrate --force

log_step "Eliminando posibles copias antiguas de manuales confidenciales en public/docs/..."
rm -f public/docs/manual_super_admin.html public/docs/manual_mantenimiento.html

log_step "Limpiando y regenerando cachés (sin route:cache por rutas con closure)..."
php artisan optimize:clear
php artisan config:cache
php artisan view:cache

log_step "Verificando enlace simbólico public/storage..."
[ -L public/storage ] || php artisan storage:link

log_step "Asegurando permisos de .env..."
chmod 600 .env 2>/dev/null || true

log_step "Reiniciando colas..."
php artisan queue:restart

log_step "Verificando configuración LDAP cacheada (sin exponer contraseñas)..."
php artisan config:show ldap | grep -E 'enabled|domain|hosts|port|use_tls|use_starttls' || true

log_step "Saliendo de modo mantenimiento..."
php artisan up

trap - EXIT

log_success "Despliegue completado exitosamente en rama ${BRANCH}."
echo -e "${YELLOW}Recordatorio:${NC} si usa Supervisor/Reverb en este servidor, reinicie sus servicios:"
echo "  sudo supervisorctl restart transporte-reverb transporte-worker:*"
