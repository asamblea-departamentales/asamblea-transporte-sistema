# Guía de cambios de autenticación, LDAP y seguridad

**Versión:** 2.0  
**Fecha:** 04/12/2026  
**Alcance:** Panel administrativo (`/admin`), API para los frontends (Solicitantes, Jefatura y App de Motoristas), reportes PDF/Excel/CSV y gestión de usuarios.  
**Audiencia:** Este documento está redactado paso a paso y en lenguaje claro para que cualquier ingeniero de soporte, infraestructura o QA pueda entender qué cambió, cómo funciona y cómo verificarlo sin necesidad de conocer Laravel ni Filament a profundidad.

---

## 1. En palabras simples: ¿cómo entra cada persona al sistema?

Cuando el sistema esté en producción (`LDAP_ENABLED=true`), la regla general es muy fácil de recordar:

> **Todos los empleados de oficina usan su usuario y contraseña de la computadora de la Asamblea (Active Directory / LDAP).**  
> **Solo existen dos excepciones locales (sin LDAP):**
> 1. **Los motoristas:** no tienen usuario de red. Activan su cuenta con **número de expediente + teléfono** y luego entran con su **teléfono + PIN de 4 dígitos**.
> 2. **El `super_admin` (`admin`):** conserva contraseña local como **llave de emergencia** por si algún día se cae el servidor de Active Directory.

| Dónde entra la persona | Qué rol tiene | Con qué entra (en producción con LDAP encendido) | Con qué entra en QA de diciembre (`LDAP_ENABLED=false`) |
|---|---|---|---|
| Panel administrativo (`/admin`) | `jefe`, `operativo`, `admin`, `liquidador`, `ti` | Usuario y contraseña de red (Active Directory) | Usuario y contraseña del seeder |
| Panel administrativo (`/admin`) | `super_admin` (`admin`) | Contraseña local de emergencia (cambiada antes de salir a producción) | `admin` / `admin123` |
| Frontend de Solicitantes | `solicitante` | Usuario y contraseña de red (Active Directory) | `julian.alvarez` / `solicitante123` |
| Frontend de Jefatura | `jefe` | Usuario y contraseña de red (Active Directory) | `jefe.transporte` / `boss123` |
| App de Motoristas | `motorista` | Teléfono (con o sin guiones) + PIN de 4 dígitos (local, nunca usa LDAP) | Teléfono de prueba (ej. `77000001`) + PIN |
| Activación de motorista | Expediente + teléfono | Validación local en base de datos (sin LDAP) | Igual (sin LDAP) |
| Cualquier pantalla | Cuenta marcada como inactiva (`activo = false`) | **Bloqueada de inmediato** (403) y sus sesiones previas se cierran | **Bloqueada de inmediato** (403) |

---

## 2. Resumen de todos los cambios realizados

### Bloque 1 — Arreglos base de LDAP y motoristas (A1, A2, A3, A5)

| Código | Qué estaba mal | Cómo quedó resuelto | Archivos |
|---|---|---|---|
| **A1** | El código leía `env('LDAP_ENABLED')` y `env('LDAP_HOSTS')` directamente. Al ejecutar `php artisan config:cache` (lo que hace `deploy.sh`), Laravel deja de leer `.env` y **LDAP se apagaba en silencio**. | Toda la configuración vive en `config/ldap.php` (`enabled`, `domain`, `hosts` separados por coma, `use_tls`, `use_starttls`, `use_sasl`) y el código siempre lee con `config()`. | `config/ldap.php`, `LdapAuthenticator.php`, `Login.php`, `TokenAuthController.php` |
| **A2** | En `POST /api/auth/login`, todos los usuarios que no eran `super_admin` se enviaban a LDAP, incluidos los **motoristas**, que no existen en Active Directory. | Los motoristas autentican siempre con su PIN local, aunque `LDAP_ENABLED=true`. Se valida tanto por rol `motorista` como por perfil asociado, y se acepta el teléfono con o sin guiones (`7700-0001` o `77000001`). | `TokenAuthController.php` |
| **A3** | `.env.production.example` tenía claves equivocadas (`LDAP_HOST` y `LDAP_SSL`) que el código no leía; `.env.example` no traía bloque LDAP. | Se corrigieron las claves reales (`LDAP_ENABLED`, `LDAP_DOMAIN`, `LDAP_HOSTS`, `LDAP_PORT`, `LDAP_TLS`, `LDAP_STARTTLS`) en ambos archivos. | `.env.production.example`, `.env.example` |
| **A4** | `MotoristaAuthController::activarCuenta()` aceptaba cualquier teléfono para un expediente existente, permitiendo que un tercero activara una cuenta ajena con su propio teléfono. | Ahora normaliza ambos teléfonos (`preg_replace('/\D/', '', ...)`) y exige coincidencia exacta contra `motoristas.telefono` antes de crear o renombrar el usuario. Si el motorista no tiene teléfono en BD o no coincide, responde `422` con mensaje genérico (sin revelar el número correcto). Mantiene `throttle:5,1`. | `app/Http/Controllers/Api/MotoristaAuthController.php` |
| **A5** | Un usuario o motorista desactivado podía seguir iniciando sesión en la API. | La API rechaza con `403` si `users.activo = false` o `motoristas.activo = false`. | `TokenAuthController.php` |

### Bloque 2 — Correcciones críticas para capacitación y producción (P0)

| Código | Qué estaba mal | Cómo quedó resuelto | Archivos |
|---|---|---|---|
| **P0-1** | El límite de intentos de login (`throttle:login`) usaba `$request->input('email')`, pero el login envía `username`. Al quedar vacío, el límite de 5 intentos/minuto se aplicaba a **toda la IP compartida de la Asamblea** (al 6.º empleado que entrara en el mismo minuto le daba error 429). | Ahora limita 5 intentos/minuto por **`username` normalizado + IP**. Cada persona tiene su propio contador. | `app/Providers/AppServiceProvider.php` |
| **P0-2** | `User::canAccessPanel()` dejaba fuera a **`liquidador`** y **`ti`** en producción (dando error 403 al entrar a `/admin`), tenía nombres inconsistentes de super admin, y además dejaba pasar a **cualquier usuario** cuando `APP_ENV=local` (ocultando fallos en pruebas). | Se agregaron **`liquidador`** y **`ti`** a `canAccessPanel()`, se unificó la comprobación con `$user->isSuperAdmin()` y se **eliminó el bypass de `APP_ENV=local`**. Ahora local, QA y producción se comportan igual. | `app/Models/User.php`, `Login.php`, `TokenAuthController.php` |
| **P0-3** | `MotoristasSeeder` pre-creaba usuarios con `username = motorista_3500`, mientras los motoristas no tienen username administrable y la app usa su teléfono (`77000001`) + PIN. Además, **Generar PIN temporal** no renombraba usuarios viejos ni mostraba en pantalla el teléfono de acceso. | `MotoristasSeeder` ahora crea únicamente los 22 registros de `Motorista` (**sin crear `User` ni asignar `user_id`**). La cuenta técnica (con el teléfono sin guiones como identificador de login) se crea al presionar **Generar PIN temporal** (visible ahora para `super_admin`, `admin`, `ti` y **`operativo`**) o al activar desde la app; si encuentra un usuario viejo `motorista_*`, lo renombra al teléfono, cierra sesiones previas y muestra en la notificación tanto el **Teléfono de acceso** como el **PIN temporal**. | `database/seeders/MotoristasSeeder.php`, `app/Filament/Resources/MotoristaResource/Pages/ViewMotorista.php` |
| **P0-4** | Las rutas de reportes PDF/Excel/CSV y liquidaciones en `routes/web.php` no tenían protección de sesión ni de rol; `/reportes/lote-combustible/{lote}/pdf` estaba duplicada; y ambos controladores de liquidación tenían un error de tipos (`TypeError`) al llamar a `AuditoriaService::registrar()`. | Todas las rutas de reportes y liquidaciones quedaron protegidas con middleware `auth` + roles autorizados (`super_admin`, `admin`, `jefe`, `operativo`, `liquidador`, `ti`). Si alguien sin sesión abre un enlace, se redirige a `/admin/login`. Se eliminó la ruta duplicada y se corrigió la llamada a auditoría en combustible y mantenimiento. | `routes/web.php`, `LiquidacionCombustibleController.php`, `LiquidacionMantenimientoController.php` |
| **P0-5** | En el módulo **Usuarios** del panel no existía el campo de usuario de dominio (`username`), la unidad solicitante era obligatoria incluso para motoristas (impidiendo editarlos) y desactivar un usuario no borraba sus tokens de API. | Se agregó el campo **Usuario de dominio (AD)** solo para personal de oficina/LDAP (**oculto para motoristas**, que no tienen username administrable), la unidad solicitante ahora es opcional para motoristas, la contraseña se puede dejar vacía al crear usuarios cuando LDAP está activo, y al desactivar un usuario o motorista se **borran de inmediato sus tokens Sanctum**. | `app/Filament/Resources/UserResource.php`, `CreateUser.php`, `app/Models/User.php`, `app/Models/Motorista.php` |
| **P0-6** | Si un usuario ya había iniciado sesión antes de ser desactivado, su token seguía funcionando hasta 24 horas. | Se creó el middleware `EnsureAccountIsActive` (`cuenta.activa`) aplicado a todo el grupo `auth:sanctum` en `routes/api.php`. En la siguiente petición de una cuenta desactivada, corta el acceso con `403` y revoca todos sus tokens. | `app/Http/Middleware/EnsureAccountIsActive.php`, `bootstrap/app.php`, `routes/api.php` |

### Bloque 3 — Endurecimiento de LDAP, CORS y errores web/API (P1)

| Código | Qué estaba mal | Cómo quedó resuelto | Archivos |
|---|---|---|---|
| **P1-8** | El dominio `ASAMBLEA\` estaba fijo en el código; escribir `ASAMBLEA\jperez` o `jperez@asamblea.gob.sv` fallaba; en el primer ingreso se autenticaba dos veces contra LDAP; y un correo duplicado lanzaba error 500. | `LdapAuthenticator::normalizeUsername()` limpia espacios, quita `ASAMBLEA\` y `@dominio` y pasa a minúsculas; `LDAP_DOMAIN` ahora es configurable en `.env`; se eliminó el doble bind en primer ingreso; y las colisiones de correo se registran en log sin error 500. | `config/ldap.php`, `LdapAuthenticator.php`, `Login.php`, `TokenAuthController.php` |
| **P1-9** | `config/cors.php` solo tenía dominios de Vercel y `localhost`, bloqueando frontends alojados en dominios institucionales. | Ahora lee `CORS_ALLOWED_ORIGINS`, `FRONTEND_URL` y `FRONTEND_MOTORISTAS_URL` desde `.env`, además de permitir `https://*.asamblea.gob.sv` (manteniendo Vercel/localhost para QA). | `config/cors.php`, `.env.production.example` |
| **P1-10** | `bootstrap/app.php` devolvía errores en formato JSON incluso para páginas web del panel Filament (por ejemplo, al recibir un 403). | Ahora solo devuelve JSON cuando la petición es hacia `/api/*` o solicita explícitamente JSON (excluyendo peticiones Livewire). El panel vuelve a mostrar pantallas web normales y redirige invitados a `/admin/login`. | `bootstrap/app.php` |

---

## 3. Cómo funciona el primer ingreso de un usuario nuevo (paso a paso)

### Caso A — Personal institucional (Solicitantes, Jefes, Operativos, Liquidadores, TI)

1. El empleado abre el frontend de Solicitudes (o el panel `/admin`) y escribe su usuario de red (puede escribir `jperez`, `ASAMBLEA\jperez` o `jperez@asamblea.gob.sv`) y su contraseña de Windows.
2. El sistema se conecta al Active Directory usando la cuenta de servicio (`LDAP_USERNAME` / `LDAP_PASSWORD`) y valida la contraseña del empleado.
3. Si el empleado nunca había entrado al sistema, el sistema **lo crea automáticamente** en la tabla `users` con:
   - Rol inicial: **`solicitante`**
   - Estado: **`activo = true`**
   - Unidad solicitante: **vacía (`null`)**
4. **¿Qué debe hacer el administrador del sistema?**
   - Entrar a `/admin` → menú **Administración** → **Usuarios**.
   - Buscar al empleado por nombre, correo o **Usuario / Teléfono**.
   - Hacer clic en **Editar**.
   - Asignarle su **Unidad solicitante** (obligatorio para oficina).
   - Si esa persona es `jefe`, `operativo`, `liquidador`, `ti` o `admin`, agregarle el rol correspondiente en el campo **Roles** y presionar **Guardar**.
   - Listo: la persona conserva su misma contraseña de Windows y ya verá las pantallas de su rol.

### Caso B — Motoristas (NUNCA usan LDAP)

1. **Prerrequisito:** el motorista debe existir en `/admin` → **Motoristas** con su **N° de Empleado (expediente)**, su **Teléfono** y marcado como **Activo**.
2. **Opción 1 (el motorista activa desde su celular):**
   - Abre la App de Motoristas → **Activar cuenta**.
   - Ingresa su **número de expediente** y su **número de teléfono**.
   - El sistema genera un **PIN temporal de 4 dígitos** y deja su teléfono (sin guiones) como identificador de acceso.
3. **Opción 2 (soporte o admin le genera un PIN desde el panel):**
   - En `/admin` → **Motoristas** → clic en **Ver** (ícono del ojo) → botón verde **Generar PIN temporal**.
   - En pantalla aparece una notificación persistente con el **Teléfono de acceso** y el **PIN temporal de 4 dígitos** (anotarlo porque solo se muestra una vez).
4. El motorista inicia sesión en la app con su **teléfono** y el **PIN temporal**. La app le pedirá inmediatamente definir su **PIN propio de 4 dígitos**, y a partir de ese momento entra siempre con su teléfono y su PIN propio.

---

## 4. Guía paso a paso para poner en marcha el servidor de producción

Siga estos pasos en orden el día de la puesta en marcha (2–3 de enero):

### Paso 1. Preparar el archivo `.env`
1. Copiar `.env.production.example` a `.env` en el servidor.
2. Completar las variables de base de datos, URL del sistema (`APP_URL`, `FRONTEND_URL`, `FRONTEND_MOTORISTAS_URL`) y correo.
3. En el bloque **LDAP**, configurar los valores reales entregados por Infraestructura/TI:
   ```dotenv
   LDAP_ENABLED=true
   LDAP_DOMAIN=ASAMBLEA
   LDAP_HOSTS=172.19.10.7,172.19.10.8
   LDAP_PORT=636
   LDAP_BASE_DN=OU=Empleados,DC=asamblea,DC=gob,DC=sv
   LDAP_USERNAME=CUENTA_DE_SERVICIO_REAL
   LDAP_PASSWORD=CLAVE_DE_SERVICIO_REAL
   LDAP_TLS=true
   LDAP_STARTTLS=false
   ```
   > **Nota sobre puerto y cifrado:**
   > - Si Infraestructura usa **LDAPS (puerto 636)**: dejar `LDAP_TLS=true` y `LDAP_STARTTLS=false`.
   > - Si Infraestructura usa **LDAP con StartTLS (puerto 389)**: dejar `LDAP_PORT=389`, `LDAP_TLS=false` y `LDAP_STARTTLS=true`.
   > - Si en pruebas internas usan **LDAP sin cifrado (puerto 389)**: dejar ambos en `false`.

### Paso 2. Verificar DocumentRoot, cachear y comprobar la configuración
1. Confirmar en Apache/Nginx que el **DocumentRoot apunta estrictamente a la carpeta `public/`** (nunca a la raíz del proyecto), para que `.env` y `docs/internos/` nunca queden expuestos por HTTP.
2. Confirmar que las extensiones PHP estén instaladas (`php -m | grep -E 'ldap|pdo_mysql|mbstring|xml|zip|gd'`) y proteger `.env` con permisos `640` y grupo del servidor web (`sudo chown USUARIO_DEPLOY:www-data .env && sudo chmod 640 .env`). *(Para el runbook completo de servidor, permisos, recarga de PHP-FPM/OPcache, Supervisor/Reverb y rollback, ver [DESPLIEGUE-SERVIDOR.md](DESPLIEGUE-SERVIDOR.md).)*
3. Ejecutar en el servidor (filtrando la salida para **no imprimir `LDAP_PASSWORD` en pantalla**):
```bash
php artisan config:cache
php artisan config:show ldap | grep -E 'enabled|domain|hosts|port|use_tls|use_starttls'
```
> **Importante si corre pruebas PHPUnit en este servidor:** ejecute siempre `php artisan config:clear` antes de `php artisan migrate --env=testing` / `php artisan test` (de lo contrario la caché ignora `.env.testing` y apuntaría a la BD real), y vuelva a correr `php artisan config:cache` al terminar.
**Qué debe ver en pantalla:**
- `enabled` en `true`
- `domain` en `ASAMBLEA`
- `connections ⇁ default ⇁ hosts ⇁ 0` y `1` separados en líneas distintas (nunca ambos pegados en un solo texto)
- `port`, `use_tls` y `use_starttls` con los valores exactos de su `.env`

### Paso 3. Asegurar la cuenta de emergencia (`super_admin`)
1. Confirmar que el usuario `admin` tiene el rol `super_admin`.
2. **Cambiar la contraseña de `admin`** por una clave robusta (nunca dejar `admin123`) y resguardarla en el gestor de contraseñas de TI.
3. **Importante:** nunca ejecutar `UsersSeeder` en producción (ese seeder borra todos los usuarios con `User::truncate()`).

### Paso 4. Probar la cuenta de servicio LDAP y los 5 accesos clave
Realizar estas 5 pruebas rápidas en orden:
1. **Panel como `admin` (llave de emergencia):** abrir `/admin` e iniciar sesión con `admin` y su contraseña local nueva. Debe abrir el Dashboard.
2. **Panel como usuario de dominio:** abrir `/admin` e iniciar sesión con un usuario real de Active Directory que ya tenga rol `jefe`, `operativo`, `liquidador` o `ti`. Debe entrar a su menú.
3. **Frontend de Solicitantes:** iniciar sesión con un empleado real de Active Directory. Debe entregar token y cargar la pantalla.
4. **App de Motoristas:** iniciar sesión con el teléfono y PIN de un motorista activo. Debe entrar **sin tocar LDAP**.
5. **Seguridad de reportes:** abrir una ventana de incógnito (sin sesión) e intentar abrir `/reportes/flota-vehicular/pdf`. Debe redirigir a `/admin/login` (nunca mostrar el PDF).

### Paso 5. Qué revisar si algo falla
- Revisar el archivo `storage/logs/laravel.log`:
  - `LDAP credenciales invalidas`: el servidor de Active Directory respondió, pero el usuario o la contraseña son incorrectos (o la cuenta está bloqueada/expirada en Windows).
  - `LDAP error general`: no hubo comunicación con los controladores de dominio, el certificado TLS falló, o la cuenta de servicio (`LDAP_USERNAME` / `LDAP_PASSWORD`) expiró o es inválida.
  - `LDAP colision de correo al auto-crear usuario`: ya existe un registro en la tabla `users` con el mismo correo bajo otro `username`; revisar en `/admin` → **Usuarios**.
- **Si el Active Directory institucional se cae:** los usuarios de oficina no podrán entrar al panel ni a los frontends hasta que AD vuelva, **pero los motoristas siguen trabajando con normalidad** y TI puede entrar al panel usando `admin` (contraseña local).

---

## 5. Estado de pendientes (qué ya quedó cerrado y qué sigue abierto)

### Ya cerrados en esta tanda
- **A4 (Resuelto):** `MotoristaAuthController::activarCuenta()` ahora valida que el teléfono ingresado (normalizado sin guiones ni espacios) coincida con `motoristas.telefono`, cerrando el riesgo de activación por terceros.
- **C1 (Resuelto):** Se agregaron `ti` y `liquidador` a `User::canAccessPanel()`.
- **C2 (Resuelto):** Se eliminó el bypass de `APP_ENV=local` en `User::canAccessPanel()`.
- **A5 completo (Resuelto):** Además del `403` en login, ahora se revocan los tokens al desactivar usuario o motorista y el middleware `EnsureAccountIsActive` (`cuenta.activa`) bloquea cualquier token previo.
- **P1-11 (Resuelto):** Eliminado `app/Http/Controllers/Api/AuthController.php` (código legacy sin rutas).
- **Manuales internos protegidos (Resuelto):** `manual_super_admin` y `manual_mantenimiento` salieron de `public/docs/` a `docs/internos/` y se sirven únicamente mediante `/manuales-internos/{manual}` con `auth` + `role:super_admin|ti` y lista blanca.

### Pendientes fuera de esta tanda

| Código | Pendiente | Motivo / Cuándo se hace |
|---|---|---|
| **A6** | Asignación automática de unidad solicitante desde atributo `department` del AD | Falta confirmar con TI si los nombres de `department` en AD coinciden con el catálogo `unidad_solicitantes`, o si se mantiene asignación manual por el administrador. |
| **B1–B2** | Separar seeders de catálogo vs. demo y reiniciar correlativos/saldos | Cutover (2–3 de enero), justo antes de activar producción. |
| **C3** | Cambiar la contraseña de `admin` en producción | Tarea operativa en el servidor de producción (Paso 3). |
| **D2–D3** | Token diferenciado por frontend y sincronización periódica de nombre/correo desde AD | Mejoras no bloqueantes para después del arranque. |

---

## 6. Verificación y pruebas automatizadas

Se agregó la suite [tests/Feature/AuthSecurityAndLdapTest.php](../tests/Feature/AuthSecurityAndLdapTest.php) (**16 pruebas**) y la plantilla [.env.testing.example](../.env.testing.example) (base MySQL dedicada `transporte_testing`) para validar automáticamente:
- Rate limiter de login separado por `username` en la misma IP compartida.
- `User::canAccessPanel()` para todos los roles (`super_admin`, `admin`, `jefe`, `operativo`, `liquidador`, `ti` permitidos; `solicitante`, `motorista` e inactivos rechazados incluso en ambiente `local`).
- Login local de motorista con `LDAP_ENABLED=true` (incluyendo ingreso con guiones `7700-0001`).
- Validación de teléfono en `activarCuenta` (rechaza teléfono distinto con `422` sin revelar el registrado, rechaza si no tiene teléfono en BD, acepta con/sin guiones si coincide).
- Rechazo `403` en login, corte inmediato de tokens activos (`cuenta.activa`) y reactivación exitosa (`200 OK`) de usuario y motorista.
- Normalización de `username` LDAP (`ASAMBLEA\usuario`, `usuario@asamblea.gob.sv`, espacios/mayúsculas), ausencia de doble bind en primer ingreso y manejo controlado de colisión de correo.
- Protección de rutas de reportes, liquidaciones y manuales internos (`/manuales-internos/{manual}` exclusivo de `super_admin` y `ti`).

---

## 7. Cómo revertir si fuera necesario (Rollback)

Si se necesitara revertir en el servidor:
```bash
git status
# Revisar los cambios antes de revertir y volver al commit anterior conocido:
git checkout -- config/ldap.php config/cors.php bootstrap/app.php \
  routes/web.php routes/api.php \
  app/Providers/AppServiceProvider.php \
  app/Models/User.php app/Models/Motorista.php \
  app/Domain/Solicitudes/Services/LdapAuthenticator.php \
  app/Filament/Pages/Auth/Login.php \
  app/Filament/Resources/UserResource.php \
  app/Filament/Resources/UserResource/Pages/CreateUser.php \
  app/Filament/Resources/MotoristaResource/Pages/ViewMotorista.php \
  app/Http/Controllers/Api/TokenAuthController.php \
  app/Http/Controllers/LiquidacionCombustibleController.php \
  app/Http/Controllers/LiquidacionMantenimientoController.php \
  .env.example .env.production.example
php artisan config:clear
php artisan route:clear
```
> **Advertencia:** revertir **A1** vuelve a dejar LDAP inoperante después de `php artisan config:cache`. Nunca revierta sin apagar `LDAP_ENABLED=false` primero.
