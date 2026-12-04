#!/bin/bash

set -euo pipefail

BRANCH="${DEPLOY_BRANCH:-transporte-backend}"
DEPLOY_USER="${DEPLOY_USER:-$(whoami)}"
WEB_GROUP="${WEB_GROUP:-www-data}"
PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.3-fpm}"
SUPERVISOR_PROGRAMS="${SUPERVISOR_PROGRAMS:-transporte-reverb transporte-worker:*}"
BACKUP_DIR="${BACKUP_DIR:-$HOME/backups}"
BACKUP_RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-30}"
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

read_env() {
    local key="$1"
    local line
    line="$(grep -E "^${key}=" .env 2>/dev/null | tail -n 1 || true)"
    if [ -z "${line}" ]; then
        printf ''
        return 0
    fi
    printf '%s' "${line#*=}" | tr -d '\r' | sed -e 's/[[:space:]]#.*$//' -e 's/[[:space:]]*$//' -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"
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

if [ -f .env ]; then
    APP_ENV_VAL="$(read_env APP_ENV)"
    APP_DEBUG_VAL="$(read_env APP_DEBUG)"
    if [ "${APP_ENV_VAL}" = "production" ] && [ "${APP_DEBUG_VAL}" != "false" ]; then
        log_error "APP_DEBUG debe ser false en producción. Corrija .env antes de desplegar."
        exit 1
    fi
fi

log_step "Creando respaldos previos en ${BACKUP_DIR}..."
mkdir -p "${BACKUP_DIR}"
git rev-parse HEAD > "${BACKUP_DIR}/commit-${TIMESTAMP}.txt"
if [ -f .env ]; then
    cp .env "${BACKUP_DIR}/env-${TIMESTAMP}.bak"
    chmod 600 "${BACKUP_DIR}/env-${TIMESTAMP}.bak"
fi
if [ -d storage/app ]; then
    tar czf "${BACKUP_DIR}/storage-${TIMESTAMP}.tgz" storage/app
fi

if [ "${SKIP_DB_BACKUP:-0}" != "1" ]; then
    if command -v mysqldump >/dev/null 2>&1 && [ -f .env ]; then
        DB_HOST_VAL="$(read_env DB_HOST)"
        DB_PORT_VAL="$(read_env DB_PORT)"
        DB_DATABASE_VAL="$(read_env DB_DATABASE)"
        DB_USERNAME_VAL="$(read_env DB_USERNAME)"
        DB_PASSWORD_VAL="$(read_env DB_PASSWORD)"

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

# Limpiar únicamente respaldos de este script con más de BACKUP_RETENTION_DAYS días
find "${BACKUP_DIR}" -maxdepth 1 -type f \
    \( -name 'db-*' -o -name 'env-*' -o -name 'storage-*' -o -name 'commit-*' \) \
    -mtime "+${BACKUP_RETENTION_DAYS}" -delete 2>/dev/null || true

log_step "Entrando en modo mantenimiento..."
php artisan down --retry=60

log_step "Descargando últimos cambios de la rama ${BRANCH}..."
git fetch origin
git checkout "${BRANCH}"
git pull origin "${BRANCH}"

log_step "Instalando dependencias de Composer (producción, sin dev)..."
composer install --no-dev --optimize-autoloader --no-interaction

log_step "Limpiando cachés anteriores antes de migrar..."
php artisan optimize:clear

log_step "Ejecutando migraciones pendientes (sin borrar datos)..."
php artisan migrate --force

log_step "Eliminando posibles copias antiguas de manuales confidenciales en public/docs/..."
rm -f public/docs/manual_super_admin.html public/docs/manual_mantenimiento.html

log_step "Regenerando cachés (sin route:cache por rutas con closure)..."
php artisan config:cache
php artisan view:cache

log_step "Verificando enlace simbólico public/storage..."
[ -L public/storage ] || php artisan storage:link

log_step "Verificando configuración LDAP cacheada (sin exponer contraseñas)..."
php artisan config:show ldap | grep -E 'enabled|domain|hosts|port|use_tls|use_starttls' || true

log_step "Señalando colas y saliendo de modo mantenimiento..."
php artisan queue:restart
php artisan up
trap - EXIT

log_step "Ajustando permisos (${DEPLOY_USER}:${WEB_GROUP}, setgid en directorios y .env 640)..."
if run_privileged chown -R "${DEPLOY_USER}:${WEB_GROUP}" storage bootstrap/cache; then
    run_privileged find storage bootstrap/cache -type d -exec chmod 2775 {} \;
    run_privileged find storage bootstrap/cache -type f -exec chmod 664 {} \;
    if [ -f .env ]; then
        run_privileged chown "${DEPLOY_USER}:${WEB_GROUP}" .env || true
        run_privileged chmod 640 .env || true
    fi
else
    echo -e "${YELLOW}Aviso:${NC} sin sudo no-interactivo; ejecute manualmente:"
    echo "  sudo chown -R ${DEPLOY_USER}:${WEB_GROUP} storage bootstrap/cache"
    echo "  sudo find storage bootstrap/cache -type d -exec chmod 2775 {} \;"
    echo "  sudo find storage bootstrap/cache -type f -exec chmod 664 {} \;"
    echo "  sudo chown ${DEPLOY_USER}:${WEB_GROUP} .env && sudo chmod 640 .env"
fi

log_step "Recargando PHP-FPM / servidor web (${PHP_FPM_SERVICE}) para limpiar OPcache..."
if command -v systemctl >/dev/null 2>&1 && systemctl list-unit-files | grep -q "^${PHP_FPM_SERVICE}"; then
    if ! run_privileged systemctl reload "${PHP_FPM_SERVICE}"; then
        echo -e "${YELLOW}Aviso:${NC} ejecute manualmente: sudo systemctl reload ${PHP_FPM_SERVICE}"
    fi
else
    echo -e "${YELLOW}Aviso:${NC} servicio ${PHP_FPM_SERVICE} no detectado; recargue manualmente su servicio PHP-FPM o Apache (ej. sudo systemctl reload apache2)."
fi

log_step "Reiniciando procesos de Supervisor (${SUPERVISOR_PROGRAMS}) si están configurados..."
if command -v supervisorctl >/dev/null 2>&1; then
    # shellcheck disable=SC2086
    if ! run_privileged supervisorctl restart ${SUPERVISOR_PROGRAMS} 2>/dev/null; then
        echo -e "${YELLOW}Aviso:${NC} confirme los nombres reales con 'sudo supervisorctl status' y reinicie Reverb/workers manualmente."
    fi
fi

log_success "Despliegue completado exitosamente en rama ${BRANCH}. Commit previo guardado en ${BACKUP_DIR}/commit-${TIMESTAMP}.txt"
