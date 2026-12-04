# Índice de Documentación — Sistema de Transporte Institucional

**Asamblea Legislativa de El Salvador**  
**Última actualización:** 04/12/2026

Esta es la guía única para ubicar los documentos **vigentes** del sistema. Los archivos históricos o anteriores al modelo de autenticación LDAP fueron movidos a `docs/archive/` para evitar confusiones.

---

## 1. Documentación técnica y operativa vigente

| Documento | Para quién | Qué contiene |
|---|---|---|
| [../README.md](../README.md) | TI / Desarrollo | Descripción del proyecto, instalación local, variables `.env`, pruebas con `.env.testing` y despliegue. |
| [DESPLIEGUE-SERVIDOR.md](DESPLIEGUE-SERVIDOR.md) | **Administrador del Servidor** | **Runbook paso a paso:** respaldo, `deploy.sh`, permisos (`640`/`www-data`), recarga PHP-FPM/OPcache, Supervisor/Reverb, pruebas aisladas, cutover del 4 de enero y rollback. |
| [BRIEF_SISTEMAS.md](BRIEF_SISTEMAS.md) | Jefatura TI / Arquitectura | Resumen ejecutivo de arquitectura, roles, API, integraciones y seguridad. |
| [CAMBIOS-AUTENTICACION-LDAP.md](CAMBIOS-AUTENTICACION-LDAP.md) | TI / Soporte | Guía paso a paso del modelo LDAP/AD, motoristas con teléfono+PIN, verificación y contingencia. |
| [qa/Matriz-Casos-Prueba-Transporte.md](qa/Matriz-Casos-Prueba-Transporte.md) | **Guillermo (QA)** | Matriz completa de 178 casos de prueba (formato Markdown). *(Exclusivo QA)* |
| [qa/Matriz-Casos-Prueba-Transporte.xlsx](qa/Matriz-Casos-Prueba-Transporte.xlsx) | **Guillermo (QA)** | Hoja de cálculo ejecutable sincronizada con los 178 casos, fórmulas de avance y registro de defectos. *(Exclusivo QA)* |
| `diagramas/` | TI / Desarrollo | Diagrama ER (`er-base-datos.html`, `er-db.schema.json`) y flujos del panel (`super-admin-hub-flujo.html`, `rol-operativo-flujo.html`). |

---

## 2. Manuales de usuario (enlazados desde el menú del panel `/admin`)

Estos manuales de uso general (no confidenciales) son archivos PDF estáticos ubicados en `public/docs/` y enlazados desde el menú del panel `/admin`. Al estar en `public/docs/` son accesibles por URL directa sin inicio de sesión (no contienen credenciales ni arquitectura interna):

| Manual | Archivo PDF | Fuente HTML |
|---|---|---|
| Manual de Uso General | `public/docs/Manual_General_de_Uso.pdf` | `public/docs/manual_usuario.html` |
| Manual del Rol Operativo | `public/docs/manual_rol_operativo.pdf` | `public/docs/manual_operativo.html` |
| Roles y Accesos | `public/docs/Manual_Roles_Acceso.pdf` | `public/docs/manual_roles_acceso.html` |

---

## 3. Manuales internos confidenciales (solo `super_admin` y `ti`)

Están **fuera de `public/`** en `docs/internos/` para que nunca queden expuestos sin inicio de sesión (verificar que el `DocumentRoot` de Apache/Nginx en el servidor apunte estrictamente a `public/` y nunca a la raíz del proyecto). En el panel `/admin` se sirven únicamente a usuarios con rol `super_admin` o `ti` a través de `/manuales-internos/{manual}`:

| Manual | Archivo PDF | Fuente HTML | Ruta protegida |
|---|---|---|---|
| Manual del Rol Super Admin | `docs/internos/manual_super_admin.pdf` | `docs/internos/manual_super_admin.html` | `/manuales-internos/manual-super-admin` |
| Manual de Mantenimiento (TI) | `docs/internos/manual_mantenimiento.pdf` | `docs/internos/manual_mantenimiento.html` | `/manuales-internos/manual-mantenimiento` |

---

## 4. Documentos archivados (`docs/archive/`)

Archivos históricos conservados solo como referencia (NO usar como guía operativa actual):
- `CONTEXTUALIZACION_COMPLETA_SISTEMA.md` (anterior a LDAP y a rutas actuales)
- `MANUAL_DE_USO.md` (borrador técnico anterior)
- `MANUAL_USUARIO_ROLES_Y_ACCESOS.md` (reemplazado por `public/docs/manual_roles_acceso.pdf`)
- `cambios-frontend.md` / `cambios-frontend.html` (nota puntual de julio 2026)
- `Reporte de Actividades y Cambios Realizados.md` / `.pdf` (minuta de mayo 2026)
- `checklist-funciones-transporte.md` / `.html` (levantamiento de julio 2026)
