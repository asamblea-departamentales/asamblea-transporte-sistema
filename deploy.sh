#!/bin/bash

set -euo pipefail

BRANCH="${DEPLOY_BRANCH:-transporte-backend}"
WEB_USER="${WEB_USER:-www-data}"
WEB_GROUP="${WEB_GROUP:-www-data}"
PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.3-fpm}"
BACKUP_DIR="${BACKUP_DIR:-$HOME/backups}"
TIMESTAMP="$(date +%F-%H%M)"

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

run_privileged() {
    if [ "$(id -u)" -eq 0 ]; then
        "$@"
    elif command -v sudo >/dev/null 2>&1 && sudo -n true 2>/dev/null; then
        sudo "$@"
    else
        return 1
    fi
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

log_step "Creando respaldos previos en ${BACKUP_DIR}..."
mkdir -p "${BACKUP_DIR}"
if [ -f .env ]; then
    cp .env "${BACKUP_DIR}/env-${TIMESTAMP}.bak"
    chmod 600 "${BACKUP_DIR}/env-${TIMESTAMP}.bak"
fi
if [ -d storage/app ]; then
    tar czf "${BACKUP_DIR}/storage-${TIMESTAMP}.tgz" storage/app
fi

if [ "${SKIP_DB_BACKUP:-0}" != "1" ]; then
    if command -v mysqldump >/dev/null 2>&1 && [ -f .env ]; then
        DB_HOST_VAL="$(grep -E '^DB_HOST=' .env | tail -n 1 | cut -d '=' -f2- | tr -d '"\r')"
        DB_PORT_VAL="$(grep -E '^DB_PORT=' .env | tail -n 1 | cut -d '=' -f2- | tr -d '"\r')"
        DB_DATABASE_VAL="$(grep -E '^DB_DATABASE=' .env | tail -n 1 | cut -d '=' -f2- | tr -d '"\r')"
        DB_USERNAME_VAL="$(grep -E '^DB_USERNAME=' .env | tail -n 1 | cut -d '=' -f2- | tr -d '"\r')"
        DB_PASSWORD_VAL="$(grep -E '^DB_PASSWORD=' .env | tail -n 1 | cut -d '=' -f2- | tr -d '"\r')"

        if [ -n "${DB_DATABASE_VAL}" ] && [ -n "${DB_USERNAME_VAL}" ]; then
            MYSQL_PWD="${DB_PASSWORD_VAL}" mysqldump --single-transaction \
                -h "${DB_HOST_VAL:-127.0.0.1}" \
                -P "${DB_PORT_VAL:-3306}" \
                -u "${DB_USERNAME_VAL}" \
                "${DB_DATABASE_VAL}" > "${BACKUP_DIR}/db-${TIMESTAMP}.sql"
            chmod 600 "${BACKUP_DIR}/db-${TIMESTAMP}.sql"
            log_success "Respaldo de BD creado: ${BACKUP_DIR}/db-${TIMESTAMP}.sql"
        else
            log_error "No se pudo leer DB_DATABASE/DB_USERNAME desde .env. Haga respaldo manual o ejecute con SKIP_DB_BACKUP=1."
            exit 1
        fi
    else
        log_error "mysqldump o .env no disponible. Haga respaldo manual de BD y ejecute con SKIP_DB_BACKUP=1."
        exit 1
    fi
else
    log_step "SKIP_DB_BACKUP=1: se omite mysqldump automático (asegúrese de tener respaldo manual)."
fi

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

log_step "Verificando configuración LDAP cacheada (sin exponer contraseñas)..."
php artisan config:show ldap | grep -E 'enabled|domain|hosts|port|use_tls|use_starttls' || true

log_step "Señalando colas y saliendo de modo mantenimiento (antes de ajustar dueño a ${WEB_USER})..."
php artisan queue:restart
php artisan up
trap - EXIT

log_step "Ajustando permisos de storage, bootstrap/cache y .env (640 con grupo ${WEB_GROUP})..."
if run_privileged chown -R "${WEB_USER}:${WEB_GROUP}" storage bootstrap/cache; then
    run_privileged find storage bootstrap/cache -type d -exec chmod 775 {} \;
    run_privileged find storage bootstrap/cache -type f -exec chmod 664 {} \;
    if [ -f .env ]; then
        run_privileged chown "$(whoami):${WEB_GROUP}" .env || true
        run_privileged chmod 640 .env || true
    fi
else
    echo -e "${YELLOW}Aviso:${NC} sin sudo no-interactivo; ejecute manualmente:"
    echo "  sudo chown -R ${WEB_USER}:${WEB_GROUP} storage bootstrap/cache"
    echo "  sudo find storage bootstrap/cache -type d -exec chmod 775 {} \;"
    echo "  sudo find storage bootstrap/cache -type f -exec chmod 664 {} \;"
    echo "  sudo chown $(whoami):${WEB_GROUP} .env && sudo chmod 640 .env"
fi

log_step "Recargando PHP-FPM (${PHP_FPM_SERVICE}) para limpiar OPcache..."
if command -v systemctl >/dev/null 2>&1 && systemctl list-unit-files | grep -q "^${PHP_FPM_SERVICE}"; then
    if ! run_privileged systemctl reload "${PHP_FPM_SERVICE}"; then
        echo -e "${YELLOW}Aviso:${NC} ejecute manualmente: sudo systemctl reload ${PHP_FPM_SERVICE}"
    fi
else
    echo -e "${YELLOW}Aviso:${NC} recargue manualmente su servicio PHP-FPM/Apache para limpiar OPcache."
fi

log_step "Reiniciando procesos de Supervisor (Reverb y workers) si están configurados..."
if command -v supervisorctl >/dev/null 2>&1; then
    if ! run_privileged supervisorctl restart transporte-reverb transporte-worker:* 2>/dev/null; then
        echo -e "${YELLOW}Aviso:${NC} reinicie manualmente sus procesos en Supervisor (ej. sudo supervisorctl restart transporte-reverb transporte-worker:*)."
    fi
fi

log_success "Despliegue completado exitosamente en rama ${BRANCH}."
