# Backend Release Notes
## Sistema de Transporte Institucional

**Versión Backend:** 2.1.0  
**Fecha:** 20 Julio 2026

---

# Objetivo de esta actualización

Esta versión incluye mejoras de:

- rendimiento
- arquitectura
- seguridad
- infraestructura
- mantenibilidad
- pruebas automatizadas

El objetivo fue fortalecer el backend sin romper la integración existente con los clientes React.

---

# Nivel de impacto para Frontend

| Área | Impacto |
|-------|---------|
| API REST | 🟢 Bajo |
| Payload JSON | 🟢 Ninguno |
| Reportes | 🟢 Ninguno |
| Autenticación | 🟢 Ninguno |
| Nuevos Endpoints | 🟡 Sí |
| Cambio de URL | 🔴 Uno |

---

# Breaking Changes

## 1. Cambio de endpoint

### Antes

GET

/api/solicitudes/historial-jefatura

### Ahora

GET

/api/dashboard/historial-jefatura

La respuesta JSON es exactamente la misma.

Únicamente cambia la URL.

---

# Cambios recomendados

## Perfil del usuario autenticado

El endpoint

GET /api/user

fue eliminado por duplicidad.

Ahora debe utilizarse

GET /api/auth/me

La respuesta es equivalente.

---

# Nuevos endpoints

## Health Check

GET /api/health

Permite verificar:

- API disponible
- conexión a base de datos
- estado general del backend

Puede utilizarse para monitoreo o mostrar mensajes de mantenimiento.

---

# Cambios internos (sin impacto para Frontend)

Se realizaron múltiples refactorizaciones internas.

Entre ellas:

- eliminación de consultas N+1
- migración a Form Requests
- separación de lógica a Services
- Event Driven para historial
- Queue para correos
- optimización de paginación
- índices de base de datos
- mejoras de seguridad
- mejoras de CORS
- mejoras de Sanctum
- mejoras de CSRF
- manejo centralizado de excepciones
- logs estructurados
- pruebas automatizadas

Todo esto es transparente para el frontend.

No cambia:

- JSON
- nombres de propiedades
- códigos HTTP
- autenticación
- contratos REST

---

# Compatibilidad

| Componente | Compatible |
|------------|------------|
| Login | ✅ |
| Refresh Token | ✅ |
| Dashboard | ✅ |
| Solicitudes Transporte | ✅ |
| Solicitudes Combustible | ✅ |
| Solicitudes Mantenimiento | ✅ |
| Reportes PDF | ✅ |
| Exportaciones Excel | ✅ |
| Exportaciones CSV | ✅ |
| Historial | ✅ |

---

# QA recomendado

Antes de desplegar frontend validar:

- Login
- Logout
- Dashboard
- Historial Jefatura
- Crear Solicitud Transporte
- Crear Solicitud Combustible
- Crear Solicitud Mantenimiento
- Flujo Operativo
- Flujo Jefatura
- Liquidaciones
- Descarga PDF
- Exportaciones

---

# Checklist Frontend

- [ ] Actualizar endpoint historial-jefatura
- [ ] Cambiar /api/user por /api/auth/me (si aplica)
- [ ] Validar login
- [ ] Validar dashboard
- [ ] Validar solicitudes
- [ ] Validar reportes
- [ ] Validar exportaciones

---

# Resumen Ejecutivo

| Métrica | Valor |
|----------|------:|
| Archivos modificados | ~60 |
| Nuevos archivos | 15 |
| Tests agregados | 11 |
| Breaking Changes | 1 |
| Cambios JSON | 0 |
| Cambios en contratos REST | 1 |
| Cambios obligatorios Frontend | 1 |
| Cambios recomendados Frontend | 1 |

---

# Contacto

Si durante las pruebas encuentran diferencias entre el comportamiento esperado y la documentación, reportar:

- endpoint
- payload enviado
- payload recibido
- código HTTP
- pasos para reproducir