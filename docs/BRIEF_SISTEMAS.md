# Brief · Sistema Integral de Gestión de Solicitudes de Transporte, Mantenimiento y Combustible

**Asamblea Legislativa de El Salvador**
Versión del sistema: Laravel 12 · Filament 3 · PHP 8.3 · MySQL
Fecha del brief: diciembre 2026 (actualizado con modelo LDAP y seguridad)

---

## 1. Propósito y alcance

El sistema gestiona el ciclo de vida completo de **tres tipos de solicitudes** de una flota institucional:

1. **Solicitudes de Transporte** (`TR-AAAA-######`) — misiones oficiales con vehículo.
2. **Solicitudes de Combustible** (`CB-AAAA-######`) — asignación de cargas de combustible con contrato y serie (`SerieCarga`).
3. **Solicitudes de Mantenimiento** (`SM-AAAA-######`) — reparaciones, taller y llantas de la flota.

Cada solicitud recorre un **mismo conjunto de estados** (enum `EstadoSolicitudEnum`: `borrador → pendiente → en_revision → pre_aprobada → aprobada → asignada/programada → en_ejecucion → completada → liquidada`, más `rechazada` y `cancelada`). Todo cambio de estado queda trazado en `historial_estados` y cada acción en `bitacora_eventos`.

El sistema consta de **dos superficies**:

- **Back-office (panel Filament)** — operación interna: bandeja, aprobaciones del jefe, asignación de recursos/cargas, catálogos, reportes PDF (protegidos con `auth` + rol) y dashboard.
- **API REST (Laravel Sanctum)** — consumida por **tres aplicaciones React externas** (Solicitantes, Motoristas y Jefatura), configurables por dominio vía CORS (`*.asamblea.gob.sv` y Vercel para QA).

---

## 2. Arquitectura general

```
                  ┌──────────────────────────────┐  Vercel (externa, fuera del repo)
                  │ apps React                  │
                  │  • Frontend Solicitantes    │
                  │  • App Motoristas (PIN)     │        Jefe de unidad
                  │  • Frontend Jefatura        │        aprueba/decide
                  └──────┬──────────▲───────────┘
                         │ JSON      │ WebPush/Broadcast
                         │ (Bearer)  │ (suscripción)
                         ▼          └─┐
        ┌─────────────────────────────┴───────────────────────┐
        │  Aplicación Laravel 12  (este repositorio)          │
        │  Panel Filament /admin :  bandeja, aprobaciones,     │
        │        catálogos, reportes PDF, dashboard            │
        │  API /api · Sanctum      Servicios de dominio        │
        │  Domain Services: Solicitud*Service, Aprobaciones,   │
        │        Bandeja, Liquidaciones, Reportes              │
        └───────┬───────────┬───────────┬──────────┬───────────┘
                │           │           │          │
        ┌───────▼───┐ ┌─────▼─────┐ ┌───▼──────┐ ┌─▼────────────┐
        │ MySQL     │ │ LDAP/AD   │ │ Mail     │ │ Integración  │
        │ transporte│ │ ASAMBLEA\ │ │ Postmark │ │ Geoapify     │
        │ _asamblea │ │ username   │ │ ·SES     │ │ Web Push     │
        │ (65 tablas)│ │           │ │          │ │ Reverb(WS)   │
        └───────────┘ └───────────┘ └──────────┘ └──────────────┘
```

### Actores

| Rol | Superficie | Qué hace |
|-----|-----------|----------|
| **super_admin / admin / ti** | Panel | Configuración, gestión técnica, aprobaciones, auditoría |
| **jefe** | Panel + API | Aprueba, decide (con vista comparativa) y despacha |
| **operativo** | Panel | Bandeja, revisión, asignación de vehículo/motorista/vales |
| **liquidador** | Panel | Validación de comprobantes y liquidación |
| **solicitante** | Solo API (frontend React) | Crea, envía, cancela y finaliza solicitudes |
| **motorista** | Solo API (app React) | Activa cuenta con expediente + teléfono (sin LDAP) y entra con teléfono + PIN local; ejecuta el ciclo del viaje |

El acceso al panel Filament está restringido por `User::canAccessPanel()` (sin bypass en `local`): **solo** `super_admin`, `admin`, `jefe`, `operativo`, `liquidador` y `ti` (con `activo = true`). `solicitante` y `motorista` reciben `403` si intentan entrar.

---

## 3. Cómo interactúa el sistema con cada actor externo

### 3.1 Frontend de Solicitantes (React · Vercel)
- **Crea y envía** solicitudes de los 3 tipos vía `POST /api/solicitudes-*`.
- Consulta catálogos en `GET /api/catalogos/*` (vehículos disponibles, marcas/modelos, tipos de mantenimiento, motoristas).
- **Finaliza** viajes y **cancela** solicitudes propias.
- Recibe **emails transaccionales** de aprobación/rechazo y notificaciones in-app.

### 3.2 App de Motoristas (React)
- **Activa su cuenta** una sola vez sin LDAP: `POST /api/auth/motorista/activar-cuenta` validando `numero_expediente` + coincidencia de `telefono` contra `motoristas.telefono`, genera PIN temporal y obliga a cambiar el PIN inicial (`cambiar-pin-inicial`). También se puede generar PIN temporal desde el panel (`ViewMotorista::generarPin`).
- Ejecuta el ciclo del viaje (rutas self-service bajo `/api/motoristas/me/`):
  `viajes → iniciar → llegada → retorno → finalizar`.
- Declara **estado** (disponible/ocupado/incapacitado…) en `me/estado`.
- Recibe **Web Push (VAPID)** y **eventos Reverb** por el canal `motorista.{id}`.
- Toda la superficie self-service exige el **rol `motorista`** además del token.

### 3.3 Frontend de Jefatura (React · Vercel)
- Módulo de **aprobaciones con decisión**: `pendientes-jefatura`, `comparativa` y `aprobar-con-decision` (los 3 tipos).
- **Historial unificado** de los 3 tipos (`dashboard/historial-jefatura`) y KPIs (`dashboard/summary`).
- Gestión de **motoristas** (estado/historial) y recuperación de solicitudes bloqueadas (`desbloquear`).
- Descarga **documentos oficiales PDF** emitidos por Laravel:
  - Transporte: `mision-oficial` y `documento-oficial`.
  - Mantenimiento: `orden-trabajo`.
  - Combustible: `documento-oficial`.
- Consumo restringido a roles `jefe|admin|ti|super_admin` por middleware `role:`.

### 3.4 Panel Back-office (Filament 3)
- **Única** superficie para: bandeja operativa, pre-aprobaciones, aprobaciones finales, asignación de recursos (vehículo+motorista), asignación de vales (contrato+serie), evaluación post-servicio, recepción/entrega de vehículos, ~10 reportes PDF y gestión completa de catálogos/usuarios/motoristas.

---

## 4. Autenticación y seguridad

| Aspecto | Mecanismo |
|---------|-----------|
| Panel Filament | Con `LDAP_ENABLED=true`: **LDAP/AD** (`ASAMBLEA\username`, normalizado desde `config/ldap.php`, sin fallback local). Única excepción local de contingencia: `super_admin`. |
| API (`POST /api/auth/login`) | **Laravel Sanctum** (token Bearer): valida contra **LDAP/AD** para Solicitantes y Jefatura; valida localmente para `super_admin` y **`motorista`** (teléfono + PIN de 4 dígitos, nunca usa LDAP). |
| Cuentas inactivas | Login devuelve `403`, desactivar usuario o motorista revoca sus tokens al instante y el middleware `cuenta.activa` (`EnsureAccountIsActive`) corta tokens previos en `auth:sanctum`. |
| Rate limiting | Login de token: **5/min por `username` normalizado + IP** (`throttle:login`); activación de cuenta: `5/min`. |
| Autorización | **Spatie Permission + Filament Shield**; middleware `role:` en rutas API, reportes PDF/Excel/CSV y manuales internos (`/manuales-internos/{manual}` solo `super_admin` y `ti`). |
| CORS | Configurable vía `CORS_ALLOWED_ORIGINS` / `FRONTEND_URL` + patrón `https://*.asamblea.gob.sv` (y orígenes Vercel/localhost para QA). |
| PIN motorista | PIN de 4 dígitos con hash, activación validada por expediente + teléfono registrado, cambio obligatorio tras activación. |
| PWA / Push | Suscripciones Web Push (VAPID) por usuario y por motorista |

---

## 5. Superficie API (mapa resumido)

| Área | Endpoints |
|------|-----------|
| Auth token | `POST /auth/login` · `GET /auth/me` · `POST /auth/logout` |
| Auth motorista | `POST /auth/motorista/activar-cuenta` · `POST /auth/motorista/cambiar-pin-inicial` |
| Transporte | `index/store/show` + `enviar`, `finalizar`, `cancelar`, `observacion`, `asignar-recursos`, `programar`, `destino-adicional`, `reasignar`, `desbloquear` (aprobación: `aprobar`, `rechazar`, `comparativa`, `aprobar-con-decision`) |
| Mantenimiento | `index/store/show` + `enviar`, `finalizar`, `cancelar`, `observacion`, `pre-aprobar`, `aprobar`, `rechazar`, `en-ejecucion`, `evaluar`, `orden-trabajo` |
| Combustible | `index/store/show` + `enviar`, `finalizar`, `cancelar`, `observacion`, `pre-aprobar`, `aprobar`, `rechazar`, `asignar-carga`, `asignar-vales`, `desbloquear`, `comparativa`, `aprobar-con-decision`, `documento-oficial` |
| Jefatura | `dashboard/summary` · `solicitudes/recientes` · `solicitudes/pendientes-jefatura` · `dashboard/historial-jefatura` |
| Motorista self-service | `me/estado`, `me/historial`, `me/viajes` (+`iniciar/llegada/retorno/finalizar`), `me/notificaciones`, `me/push-*` |
| Motorista (administrativo) | `GET /motoristas`, `{id}/estado`, `{id}/historial` |
| Catálogos | `vehiculos[/disponibles]`, `vehiculos/{id}/detalle`, `motoristas[/disponibles]`, `marcas`, `modelos`, `tipos-mantenimiento` |
| Push | `me/push-public-key`, `me/push-subscribe`, `me/push-unsubscribe` |
| Health | `GET /api/health` (público) |

---

## 6. Integraciones externas

| Servicio | Uso | Método |
|----------|-----|--------|
| **LDAP / Active Directory** | Identidad institucional (`ASAMBLEA\username`) | Bind sobre `config/ldap.php` |
| **Postmark / SES / Resend** | Correos de aprobación/rechazo/decisión | SMTP (driver configurable) |
| **Geoapify** | Mapas estáticos de rutas (bandeja/dashboard) | HTTP `Http::` (única llamada a terceros) |
| **Web Push (VAPID)** | Notificaciones push a navegadores PWA | Suscripciones persistidas en `push_subscriptions` |
| **Reverb** | Broadcast WebSocket por el canal `motorista.{id}` | Laravel Reverb + Echo |

---

## 7. Persistencia y reglas críticas

- **MySQL `transporte_asamblea`**: 65 tablas y **86 relaciones foráneas** (ver `er-base-datos.html`).
- **Códigos correlativos** únicos por año y tipo (cálculo: conteo del año + 1).
- **Asignación de vales**: valida contrato activo, serie activa y perteneciente, saldo del contrato y correlativos disponibles; avanza `serie.correlativo_actual` y descuenta `contrato.monto_disponible` en la **misma transacción**.
- **Asignación vehículo–motorista**: cierra la asignación vigente previa y crea una nueva (`vigente=true`), uno a la vez.
- **Auditoría**: `historial_estados` (transiciones) y `bitacora_eventos` (acciones con `datos_extras` JSON), ambas polimórficas sobre las 3 solicitudes.
- **Liquidaciones**: polimórficas (`liquidable_type/liquidable_id`) sobre combustible y mantenimiento.

---

## 8. Documentos relacionados

- `docs/README.md` — índice canónico de documentación vigente y archivada.
- `docs/CAMBIOS-AUTENTICACION-LDAP.md` — guía completa de autenticación LDAP, motoristas, despliegue y contingencia.
- `docs/qa/Matriz-Casos-Prueba-Transporte.md` y `.xlsx` — matriz QA (178 casos).
- `docs/diagramas/er-db.schema.json` + `docs/diagramas/er-base-datos.html` — ER completo con columnas y FK.
- `public/docs/Manual_General_de_Uso.pdf`, `manual_rol_operativo.pdf`, `Manual_Roles_Acceso.pdf` — manuales públicos del panel.
- `docs/internos/manual_super_admin.pdf` y `manual_mantenimiento.pdf` — manuales confidenciales servidos por `/manuales-internos/{manual}` (solo `super_admin` y `ti`).
- `docs/diagramas/super-admin-hub-flujo.html` / `rol-operativo-flujo.html` — flujos del panel.