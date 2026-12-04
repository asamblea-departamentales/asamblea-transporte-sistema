# Runbook de Despliegue y Operación en Servidor

**Audiencia:** Administrador del Servidor / Infraestructura TI  
**Sistema:** Sistema de Gestión de Transporte Institucional — Asamblea Legislativa  
**Rama oficial:** `transporte-backend`  
**Fecha:** 04/12/2026

> **Separación de entregables:**  
> - Este documento y `deploy.sh` son exclusivamente para el **Administrador del Servidor / TI**.  
> - Para **Guillermo (QA)** entregar únicamente `docs/qa/Matriz-Casos-Prueba-Transporte.xlsx` y los 3 manuales PDF de `public/docs/`.  
> - **TI** valida la cuenta de servicio `LDAP_USERNAME` / `LDAP_PASSWORD` y el bind contra Active Directory.  
> - **Transporte** entrega los **22 teléfonos reales** de los motoristas antes de habilitar la app en producción.

---

## Paso 0 — Respaldo previo obligatorio (antes de tocar nada)

```bash
cd /ruta/del/proyecto/transporte-asamblea01
mkdir -p ~/backups

# 1. Guardar el commit actual (facilita rollback exacto)
git rev-parse HEAD > ~/backups/commit-$(date +%F-%H%M).txt

# 2. Respaldo de base de datos (consistente, sin bloquear lecturas)
mysqldump --single-transaction -u USUARIO_BD -p NOMBRE_BD > ~/backups/db-$(date +%F-%H%M).sql

# 3. Respaldo de configuración y archivos subidos
cp .env ~/backups/env-$(date +%F-%H%M).bak
tar czf ~/backups/storage-$(date +%F-%H%M).tgz storage/app

# 4. (Opcional) Retención de 30 días solo para respaldos de este sistema
find ~/backups -maxdepth 1 -type f \
  \( -name 'db-*' -o -name 'env-*' -o -name 'storage-*' -o -name 'commit-*' \) \
  -mtime +30 -delete

# Confirmar que los respaldos existen y tienen tamaño > 0
ls -lh ~/backups/ | tail -n 6
```

---

## Paso 1 — Verificación previa (Pre-flight)

```bash
git status
git branch --show-current                          # debe ser: transporte-backend
id                                                 # verificar usuario y si pertenece al grupo www-data
php -v                                             # debe ser PHP 8.3.x
php -m | grep -E 'ldap|pdo_mysql|mbstring|xml|zip|gd'
php artisan migrate:status
```

> **Requisitos bloqueantes:**  
> 1. La extensión **`ldap`** debe aparecer en `php -m`. Sin ella, el login institucional falla aunque `LDAP_ENABLED=true`.  
> 2. Confirmar con `id` que el usuario de despliegue pertenece al grupo del servidor web (`www-data`); si no, agregarlo una vez (`sudo usermod -aG www-data USUARIO` y volver a iniciar sesión) y **probar dos despliegues consecutivos en QA** para confirmar que no hay errores de permisos en el segundo despliegue.

---

## Paso 2 — Despliegue seguro (Opción A: script `./deploy.sh` | Opción B: manual)

### Opción A — Usar `./deploy.sh` (recomendado)
`deploy.sh` ya incluye `set -euo pipefail`, verificación de extensiones PHP, respaldo automático (commit actual, BD, `.env`, `storage/app`, con retención de 30 días), `down --retry=60` con `trap`, `composer install --no-dev`, `optimize:clear` antes de migraciones, limpieza de confidenciales viejos, cachés sin `route:cache`, orden seguro `queue:restart` → `up` → permisos `$(whoami):www-data` con `2775`/`664` y `.env` en `640`, recarga de PHP-FPM y reinicio de Supervisor:

```bash
chmod +x deploy.sh
./deploy.sh
```
Variables opcionales de ajuste según el servidor:
- `SKIP_DB_BACKUP=1 ./deploy.sh` — si ya realizaste `mysqldump` manual en el Paso 0.
- `PHP_FPM_SERVICE=php8.4-fpm ./deploy.sh` (o `PHP_FPM_SERVICE=apache2` si el servidor usa Apache con `mod_php`).
- `SUPERVISOR_PROGRAMS="mi-reverb mi-worker:*" ./deploy.sh` — confirmar los nombres reales con `sudo supervisorctl status`.
- `WEB_GROUP=apache` / `BACKUP_RETENTION_DAYS=30` — si el grupo web o la retención difieren.

### Opción B — Secuencia manual paso a paso
*(Envuelta en `set -e` para que cualquier error detenga la ejecución y el `trap` saque el sitio de mantenimiento automáticamente.)*

```bash
set -e
php artisan down --retry=60
trap 'php artisan up' ERR

# 1. Bajar código de la rama transporte-backend
git fetch origin
git checkout transporte-backend
git pull origin transporte-backend

# 2. Instalar dependencias (producción, sin paquetes dev)
composer install --no-dev --optimize-autoloader --no-interaction

# 3. Revisar .env (LDAP_ENABLED, LDAP_DOMAIN=ASAMBLEA, LDAP_HOSTS, CORS_ALLOWED_ORIGINS, APP_ENV, APP_DEBUG=false)
nano .env

# 4. Limpiar cachés viejos ANTES de migrar (evita que migraciones lean config cacheada)
php artisan optimize:clear

# 5. Base de datos — ELEGIR SOLO UNA OPCIÓN:
#    - Producción o datos reales (NO borra nada):
php artisan migrate --force
#    - SOLO en QA de diciembre para base limpia de pruebas (BORRA TODO — NUNCA usar con datos reales):
#      php artisan migrate:fresh --seed

# 6. Eliminar posibles copias antiguas no trackeadas de manuales confidenciales en public/docs/
rm -f public/docs/manual_super_admin.html public/docs/manual_mantenimiento.html

# 7. Reconstruir cachés (NO usar route:cache porque existen rutas con closure)
php artisan config:cache
php artisan view:cache
[ -L public/storage ] || php artisan storage:link

# 8. Señalar colas y levantar el sitio ANTES de ajustar permisos
php artisan queue:restart
php artisan up
trap - ERR
set +e

# 9. Ajustar permisos (dueño = usuario de despliegue, grupo = www-data con setgid 2775
#    para que el segundo despliegue nunca falle al crear/borrar storage/framework/down)
sudo chown -R "$(whoami):www-data" storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 2775 {} \;
sudo find storage bootstrap/cache -type f -exec chmod 664 {} \;

# .env con 640 y grupo www-data (para que PHP-FPM pueda leerlo incluso si alguien corre config:clear)
sudo chown "$(whoami):www-data" .env
sudo chmod 640 .env

# 10. Recargar PHP-FPM/Apache (limpia OPcache para servir el código nuevo) y reiniciar Supervisor
sudo systemctl reload php8.3-fpm        # o apache2 si usa mod_php
sudo supervisorctl status               # confirmar nombres reales antes de reiniciar
sudo supervisorctl restart transporte-reverb
sudo supervisorctl restart transporte-worker:*
```

---

## Paso 3 — Verificación rápida en consola y navegador

### En consola (sin exponer `LDAP_PASSWORD` en pantalla)
```bash
# 1. Confirmar LDAP cacheado (SIN imprimir la contraseña de servicio)
php artisan config:show ldap | grep -E 'enabled|domain|hosts|port|use_tls|use_starttls'

# 2. Confirmar CORS (nota: el patrón automático solo permite https://*.asamblea.gob.sv;
#    si algún frontend interno usa http://, agregarlo en CORS_ALLOWED_ORIGINS en .env)
php artisan config:show cors

# 3. Confirmar protección de manuales internos y reportes
php artisan route:list --path=manuales-internos -v
php artisan route:list --path=reportes -v

# 4. Confirmar archivos PDF públicos vs. internos
ls -la public/docs/*.pdf    # SOLO 3: Manual_General_de_Uso.pdf, Manual_Roles_Acceso.pdf, manual_rol_operativo.pdf
ls -la docs/internos/*.pdf  # 2: manual_super_admin.pdf, manual_mantenimiento.pdf
test ! -f public/docs/manual_super_admin.html && echo "OK: sin confidenciales en public/docs"

# 5. Salud general de Laravel y logs
php artisan about
tail -n 30 storage/logs/laravel.log
```

### En servidor web y navegador (ventana de incógnito, sin sesión)
1. **Confirmar `DocumentRoot` en Apache/Nginx:** debe apuntar estrictamente a `.../public` (nunca a la raíz del proyecto, para que `.env` y `docs/internos/` nunca sean accesibles por HTTP).
2. `https://<dominio>/reportes/flota-vehicular/pdf` → debe redirigir a `/admin/login`.
3. `https://<dominio>/manuales-internos/manual-super-admin` → debe redirigir a `/admin/login`.
4. `https://<dominio>/docs/manual_super_admin.html` → debe devolver **404**.
5. `https://<dominio>/docs/Manual_Roles_Acceso.pdf` → debe abrir el PDF v2.0.

---

## Paso 4 — Pruebas automatizadas en base aislada (`transporte_testing`)

> **⚠️ CRÍTICO:** Si `bootstrap/cache/config.php` existe (generado por `config:cache`), Laravel **ignora `.env.testing`** y correría las migraciones/pruebas contra la base real. Ejecute **siempre** `php artisan config:clear` antes y `php artisan config:cache` al finalizar.

```bash
# 1. Limpiar caché de configuración (OBLIGATORIO)
php artisan config:clear

# 2. Crear la base dedicada una sola vez
mysql -u root -p -e "CREATE DATABASE IF NOT EXISTS transporte_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 3. Preparar .env.testing (ignorado por Git; copiar APP_KEY y credenciales de MySQL para transporte_testing)
cp .env.testing.example .env.testing
nano .env.testing

# 4. Migrar la base de pruebas y ejecutar la suite OBLIGATORIA de autenticación/seguridad (16 pruebas)
php artisan migrate --env=testing
php artisan test --compact tests/Feature/AuthSecurityAndLdapTest.php

# (Opcional) Si desea correr la suite completa, algunos tests antiguos (DashboardTest,
# SolicitudTransporteTest, etc.) esperan catálogos sembrados; ejecutar sobre transporte_testing con:
#   php artisan migrate:fresh --seed --env=testing
#   php artisan test --compact
# Nota: la validación obligatoria para el cutover es AuthSecurityAndLdapTest.php (16/16 OK).

# 5. Restaurar caché de producción y recargar PHP-FPM/Apache al terminar (OBLIGATORIO)
php artisan config:cache
sudo systemctl reload php8.3-fpm        # o el servicio que corresponda (php8.4-fpm / apache2)
```

---

## Paso 5 — Checklist de cutover (2–3 de enero, antes del arranque del 4)

Antes de abrir el sistema a usuarios institucionales:

- [ ] **Teléfonos reales de los 22 motoristas:** con la validación **A4**, `activarCuenta` exige que el teléfono ingresado coincida con `motoristas.telefono`. Si quedan los teléfonos ficticios `7700-0001…7700-0022`, ningún motorista real podrá activar su cuenta. Cargar los teléfonos entregados por Transporte antes de habilitar la app.
- [ ] **No usar `migrate:fresh --seed` ni `UsersSeeder` en producción:** `UsersSeeder` ejecuta `User::truncate()` y crea contraseñas débiles (`admin123`, `boss123`, etc.). Cargar catálogos/contratos/series reales y crear/verificar `admin` manualmente.
- [ ] **Protección temporal durante QA de diciembre:** si el servidor de diciembre tiene las contraseñas del seeder (`admin123`, `boss123`, `operativo123`), restringir el acceso por IP/VPN o cambiarlas de inmediato.
- [ ] **Cuenta de contingencia (`admin`):** confirmar que `admin` tiene el rol `super_admin` (única cuenta local del panel si LDAP falla) y **cambiar su contraseña** por una clave robusta guardada por TI.
- [ ] **Prueba previa de bind LDAP:** probar la cuenta de servicio (`LDAP_USERNAME`/`LDAP_PASSWORD`) y un usuario real contra Active Directory antes de encender `LDAP_ENABLED=true`.
- [ ] **Encender LDAP el 2–3 de enero:** poner `LDAP_ENABLED=true` en `.env` (con `LDAP_PORT=636` y `LDAP_TLS=true`, o `389` + `LDAP_STARTTLS=true`), ejecutar `php artisan config:cache`, `sudo systemctl reload php8.3-fpm`, verificar con `config:show ldap | grep -E 'enabled|domain|hosts|port|use_tls|use_starttls'` y correr `LDAP-01..06` + `F0-01..12`.
- [ ] **Frontends externos:** si Solicitudes, Jefatura y Motoristas corren en el mismo servidor (no en Vercel), reconstruir con `npm ci && npm run build` si cambió la URL de la API y reiniciar su servicio.

---

## Paso 6 — Plan de Rollback (si algo falla en producción)

### Escenario A — Fallo de Active Directory / LDAP en producción
Los motoristas siguen operando sin afectación y `admin` (`super_admin`) entra al panel con su contraseña local. Si TI necesita revertir temporalmente a modo sin LDAP:
```bash
# 1. En .env cambiar LDAP_ENABLED=false
nano .env
# 2. Recargar caché y PHP-FPM
php artisan config:cache
sudo systemctl reload php8.3-fpm
```

### Escenario B — Revertir el código al commit anterior conocido
```bash
cd /ruta/del/proyecto/transporte-asamblea01
php artisan down --retry=60

# Volver al commit previo al despliegue (ver ~/backups/commit-YYYY-MM-DD-HHMM.txt)
git checkout <COMMIT_ANTERIOR>
composer install --no-dev --optimize-autoloader --no-interaction

# Si se requiere restaurar la base de datos desde el respaldo del Paso 0:
# mysql -u USUARIO_BD -p NOMBRE_BD < ~/backups/db-YYYY-MM-DD-HHMM.sql

php artisan optimize:clear
php artisan config:cache
php artisan view:cache
php artisan queue:restart
php artisan up

sudo chown -R "$(whoami):www-data" storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 2775 {} \;
sudo find storage bootstrap/cache -type f -exec chmod 664 {} \;
sudo systemctl reload php8.3-fpm        # o apache2 si usa mod_php
sudo supervisorctl restart transporte-reverb
sudo supervisorctl restart transporte-worker:*

# Nota: `git checkout <COMMIT_ANTERIOR>` deja el repositorio en estado "detached HEAD".
# Cuando se resuelva el incidente y vuelva a desplegar la rama oficial, ejecutar:
#   git checkout transporte-backend && git pull origin transporte-backend
```
