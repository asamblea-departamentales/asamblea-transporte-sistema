# Sistema de Gestión de Transporte Institucional

**Asamblea Legislativa de El Salvador**  
**Stack:** Laravel 12 · Filament 3 · PHP 8.3 · MySQL · Laravel Sanctum · Spatie Permission / Filament Shield · LdapRecord · Laravel Reverb

Backend institucional y panel administrativo (`/admin`) para gestionar el ciclo completo de solicitudes de **Transporte**, **Combustible** y **Mantenimiento**, más la API REST consumida por los frontends de **Solicitantes**, **Jefatura** y **App de Motoristas**.

---

## 1. Modelo de autenticación (en resumen)

Con `LDAP_ENABLED=true` (producción):

| Superficie | Roles | Validación |
|---|---|---|
| Panel Filament (`/admin`) | `jefe`, `operativo`, `admin`, `liquidador`, `ti` | **Active Directory / LDAP** (sin fallback local) |
| Panel Filament (`/admin`) | `super_admin` (`admin`) | **Contraseña local** (llave de contingencia) |
| Frontend Solicitantes | `solicitante` | **Active Directory / LDAP** |
| Frontend Jefatura | `jefe` | **Active Directory / LDAP** |
| App Motoristas | `motorista` | **Teléfono + PIN local de 4 dígitos** (nunca usa LDAP) |
| Activación de motorista | Expediente + teléfono | **Local** (valida coincidencia contra `motoristas.telefono`) |

- Si un usuario o motorista se marca como inactivo (`activo = false`), sus tokens Sanctum se revocan de inmediato y cualquier intento de login o petición responde `403`.
- En desarrollo/QA de diciembre se deja `LDAP_ENABLED=false` para trabajar con los usuarios locales del seeder.
- Ver la guía completa paso a paso en [docs/CAMBIOS-AUTENTICACION-LDAP.md](docs/CAMBIOS-AUTENTICACION-LDAP.md).

---

## 2. Instalación local (paso a paso)

### Requisitos
- PHP 8.3 con extensiones `pdo_mysql`, `ldap`, `mbstring`, `xml`, `zip`, `gd`
- Composer 2 y Node.js 20+
- MySQL 8+

### Pasos
```bash
# 1. Instalar dependencias
composer install
npm install && npm run build

# 2. Configurar entorno local
cp .env.example .env
php artisan key:generate
# Editar .env con credenciales de MySQL (dejar LDAP_ENABLED=false en desarrollo)

# 3. Migrar y cargar datos de prueba (SOLO en desarrollo/QA; NUNCA ejecutar UsersSeeder en producción)
php artisan migrate:fresh --seed
php artisan storage:link

# 4. Levantar el servidor local
php artisan serve
```

Abrir el panel en `http://127.0.0.1:8000/admin`.

---

## 3. Pruebas automatizadas (entorno aislado)

Las pruebas usan `DatabaseTransactions`, pero deben ejecutarse contra una base dedicada para no bloquear ni contaminar la base compartida:

```bash
# 1. Crear una vez la base de pruebas en MySQL:
#    CREATE DATABASE transporte_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

# 2. Copiar la plantilla de entorno de pruebas (.env.testing NO se versiona en Git)
cp .env.testing.example .env.testing

# 3. OBLIGATORIO limpiar caché de config antes de usar --env=testing
#    (si existe bootstrap/cache/config.php, Laravel ignora .env.testing y usaría la BD real)
php artisan config:clear

# 4. Migrar la base de pruebas y ejecutar PHPUnit
php artisan migrate --env=testing
php artisan test --compact

# 5. Al terminar en un servidor, volver a cachear la configuración de producción:
php artisan config:cache
```

Para correr únicamente la suite de autenticación, LDAP y seguridad:
```bash
php artisan test --compact tests/Feature/AuthSecurityAndLdapTest.php
```

---

## 4. Despliegue en producción

Seguir el runbook oficial paso a paso en **[docs/DESPLIEGUE-SERVIDOR.md](docs/DESPLIEGUE-SERVIDOR.md)** (respaldo previo, `./deploy.sh`, permisos `www-data`, `.env` en `640`, recarga de PHP-FPM/OPcache, Supervisor/Reverb, checklist del cutover y rollback).

Resumen rápido:
1. Copiar `.env.production.example` a `.env` y completar base de datos, URLs, SMTP, CORS y bloque `LDAP_*`.
2. Ejecutar `./deploy.sh` (hace respaldo previo, despliega rama `transporte-backend` sin `route:cache`, levanta el sitio antes de `chown`, ajusta `.env` a `640`, recarga PHP-FPM y reinicia Supervisor).
3. Verificar la configuración cacheada **sin exponer contraseñas en pantalla**:
   ```bash
   php artisan config:show ldap | grep -E 'enabled|domain|hosts|port|use_tls|use_starttls'
   php artisan config:show cors
   ```
4. Cambiar la contraseña de la cuenta de contingencia `admin` (`super_admin`) antes de abrir acceso a usuarios.

---

## 5. Documentación del proyecto

Consulta el índice completo en [docs/README.md](docs/README.md):
- [docs/DESPLIEGUE-SERVIDOR.md](docs/DESPLIEGUE-SERVIDOR.md) — **Runbook oficial para el Administrador del Servidor** (respaldo, `deploy.sh`, permisos, PHP-FPM/Reverb, cutover y rollback).
- [docs/CAMBIOS-AUTENTICACION-LDAP.md](docs/CAMBIOS-AUTENTICACION-LDAP.md) — Guía paso a paso de LDAP, motoristas, despliegue y contingencia.
- [docs/BRIEF_SISTEMAS.md](docs/BRIEF_SISTEMAS.md) — Resumen de arquitectura, roles, API e integraciones.
- [docs/qa/Matriz-Casos-Prueba-Transporte.md](docs/qa/Matriz-Casos-Prueba-Transporte.md) y `.xlsx` — Matriz QA para Guillermo (178 casos).
