# Matriz de casos de prueba – Sistema de Transporte

**Versión:** 1.3  
**Fecha:** 04/12/2026  
**Ejecuta:** Guillermo  
**Alcance:** Backoffice + frontend de Solicitudes + módulo de Aprobaciones de Jefatura + app de Motoristas.

## Cómo usar esta matriz

1. Preparar el ambiente según la sección **Preparación del ambiente**.
2. Abrir el archivo Excel y ubicar la hoja **Casos**.
3. Ejecutar un caso a la vez, en el orden de la tabla.
4. Marcar en la columna **Resultado**: `OK`, `Falla` o `Bloqueado`.
5. Guardar la evidencia con el nombre del caso (por ejemplo `TRA-01.png`).
6. Si un caso falla, registrarlo en la hoja **Defectos** del Excel.
7. No continuar con el siguiente flujo si un caso de severidad **Alta** quedó en Falla.

## Preparación del ambiente

1. Base limpia **(SOLO en ambiente QA de diciembre; NUNCA ejecutar con datos reales ni después del cutover del 2–3 de enero)**: `php artisan migrate:fresh --seed`.
2. Verificar los usuarios base de la sección **Datos de prueba**.
3. Crear el usuario `liquidador` (el seeder solo crea el rol).
4. Crear el usuario `ti` solo si se va a ejecutar ACC-06.
5. Confirmar que los contratos están vigentes hasta el 31/12/2027.
6. Confirmar que las series 44 y 45 están asociadas a los contratos 102 y 106.
7. Confirmar que los 22 motoristas tienen teléfono ficticio y expediente correcto.
8. Los casos ACC-04 a ACC-06 se comportan igual en ambiente local y en producción: `User::canAccessPanel()` ya no tiene bypass en `APP_ENV=local`, y permite el ingreso al panel únicamente a `super_admin`, `admin`, `jefe`, `operativo`, `liquidador` y `ti` (siempre que la cuenta esté activa).
9. Los casos de push requieren navegador con permiso de notificaciones.
10. Los reportes se ejecutan al final, cuando ya existan solicitudes creadas.
11. En diciembre se prueba con `LDAP_ENABLED=false`; los casos LDAP y F0 se ejecutan el 2 y 3 de enero con `LDAP_ENABLED=true`.
12. Antes de encender LDAP, verificar la cuenta de servicio `LDAP_USERNAME` / `LDAP_PASSWORD`: si falla, nadie puede entrar al panel ni a los frontends.
13. Los motoristas nunca usan LDAP: su login es local con teléfono y PIN.

## Credenciales por fase

| Fase | Superficie | Usuario | Credencial |
|---|---|---|---|
| Diciembre (QA, `LDAP_ENABLED=false`) | Panel | `admin` | `admin123` |
| Diciembre (QA) | Panel y frontends | `jefe.transporte` / `julian.alvarez` / `operativo` | `boss123` / `solicitante123` / `operativo123` |
| Diciembre (QA) | App Motoristas | Teléfono sin guiones (`77000001`…) | PIN definido en MOT-01 |
| Enero (producción, `LDAP_ENABLED=true`) | Panel | `admin` | Contraseña local cambiada antes del cutover |
| Enero (producción) | Panel, Solicitudes y Jefatura | Usuario de dominio | Contraseña del directorio activo |
| Enero (producción) | App Motoristas | Teléfono real sin guiones | PIN propio |

> `admin` (super_admin) conserva contraseña local como contingencia. Los usuarios que se crean automáticamente desde LDAP entran como `solicitante` y sin unidad hasta que el administrador les asigne rol y unidad (LDAP-03 y LDAP-04).

## Leyenda

- **(negativo)**: caso que debe ser rechazado por el sistema.
- **Severidad Alta**: bloquea la operación o afecta datos; debe corregirse antes de producción.
- **Severidad Media**: afecta una función secundaria; se puede corregir después del arranque.
- **Severidad Baja**: detalle visual o de texto.

## Resumen

| Flujo | Casos |
|---|---|
| ACC – Acceso y permisos | 13 |
| TRA – Transporte | 26 |
| COM – Combustible | 20 |
| MAN – Mantenimiento | 15 |
| MOT – App Motoristas | 20 |
| JEF – Aprobaciones | 16 |
| BO – Backoffice | 29 |
| NOT – Notificaciones | 9 |
| INT – Interacción | 12 |
| LDAP – Autenticación institucional | 6 |
| F0 – Smoke de arranque | 12 |
| **Total** | **178** |

## ACC - Acceso y permisos

> En diciembre, con `LDAP_ENABLED=false`, usar las contraseñas del seeder. En enero, con `LDAP_ENABLED=true`, los usuarios de dominio entran con su contraseña del AD; `admin` y los motoristas siguen usando credenciales locales. La regresión de motoristas se valida en LDAP-05.

### ACC-01 · Ingreso al panel como administrador

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Alta
- **Precondiciones:** Base sembrada con migrate:fresh --seed. Panel disponible en /admin.
- **Pasos:**  
  1. Abrir la URL del panel (/admin).  
  2. Escribir usuario admin y contraseña admin123.  
  3. Presionar Entrar.
- **Resultado esperado:** Ingresa al panel y muestra el Dashboard con los KPIs.
- **Evidencia:** Captura del Dashboard.
- **Referencia técnica:** `GET /admin`

### ACC-02 · Ingreso al panel como jefe

- **Sistema:** Backoffice
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Usuario jefe.transporte con contraseña boss123.
- **Pasos:**  
  1. Abrir /admin.  
  2. Ingresar jefe.transporte / boss123.  
  3. Entrar.
- **Resultado esperado:** Ingresa al panel. Puede ver Bandeja Operativa, Aprobaciones y Reportes según su rol.
- **Evidencia:** Captura del menú lateral.
- **Referencia técnica:** `GET /admin`

### ACC-03 · Ingreso al panel como operativo

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Usuario operativo con contraseña operativo123.
- **Pasos:**  
  1. Abrir /admin.  
  2. Ingresar operativo / operativo123.  
  3. Entrar.
- **Resultado esperado:** Ingresa al panel con acceso a Bandeja Operativa, asignaciones y catálogos.
- **Evidencia:** Captura del menú lateral.
- **Referencia técnica:** `GET /admin`

### ACC-04 · Solicitante no puede entrar al panel (negativo)

- **Sistema:** Backoffice
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Usuario julian.alvarez / solicitante123 con rol solicitante.
- **Pasos:**  
  1. Abrir la dirección del panel (`/admin`).  
  2. Escribir el usuario `julian.alvarez` y la contraseña `solicitante123`.  
  3. Presionar **Iniciar Sesión**.
- **Resultado esperado:** El sistema niega el acceso con pantalla web de error 403 (no autorizado) y no muestra el panel.
- **Evidencia:** Captura de la pantalla de denegación (403).
- **Referencia técnica:** `User::canAccessPanel`

### ACC-05 · Motorista no puede entrar al panel (negativo)

- **Sistema:** Backoffice
- **Rol:** motorista
- **Severidad:** Media
- **Precondiciones:** PIN generado para el motorista ALFREDO LOPEZ LOPEZ (MOT-01 o MOT-03). Nota: los motoristas no tienen usuario de red; usan su teléfono (ej. `77000001`) y su PIN de 4 dígitos.
- **Pasos:**  
  1. Abrir la dirección del panel (`/admin`).  
  2. Intentar ingresar con el teléfono del motorista (`77000001`) y su PIN.  
  3. Presionar **Iniciar Sesión**.
- **Resultado esperado:** El sistema niega el acceso (credenciales inválidas con LDAP encendido, o 403 con LDAP apagado). El motorista solo usa la app móvil.
- **Evidencia:** Captura del mensaje de denegación.
- **Referencia técnica:** `User::canAccessPanel`

### ACC-06 · Ingreso al panel como rol TI

- **Sistema:** Backoffice
- **Rol:** ti
- **Severidad:** Media
- **Precondiciones:** Entrar antes como `admin` a **Usuarios**, crear un usuario de prueba con rol `ti` (el seeder no lo crea) y asignarle una unidad solicitante.
- **Pasos:**  
  1. Cerrar la sesión de `admin`.  
  2. Abrir `/admin`.  
  3. Iniciar sesión con el usuario de prueba que tiene rol `ti`.
- **Resultado esperado:** El usuario `ti` ingresa correctamente al panel administrativo y visualiza los módulos permitidos para soporte/TI (Usuarios, Reportes, Bandeja, Catálogos).
- **Evidencia:** Captura del Dashboard y del menú lateral.
- **Referencia técnica:** `app/Models/User.php::canAccessPanel`

### ACC-07 · Credenciales incorrectas en el panel (negativo)

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Alta
- **Precondiciones:** Panel disponible.
- **Pasos:**  
  1. Abrir /admin.  
  2. Ingresar admin con contraseña incorrecta.  
  3. Entrar.
- **Resultado esperado:** Muestra mensaje de credenciales inválidas y no permite el acceso.
- **Evidencia:** Captura del mensaje.
- **Referencia técnica:** `POST /admin/login`

### ACC-08 · Login de API con usuario solicitante

- **Sistema:** API
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Usuario julian.alvarez / solicitante123.
- **Pasos:**  
  1. Enviar POST /api/auth/login con username julian.alvarez y password solicitante123.  
  2. Revisar la respuesta.
- **Resultado esperado:** Responde 200 con token, debe_cambiar_password=false, roles [solicitante] y datos de la unidad.
- **Evidencia:** Captura de la respuesta JSON.
- **Referencia técnica:** `POST /api/auth/login`

### ACC-09 · Login de API con credenciales inválidas (negativo)

- **Sistema:** API
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Usuario existente.
- **Pasos:**  
  1. Enviar POST /api/auth/login con contraseña incorrecta.  
  2. Revisar la respuesta.
- **Resultado esperado:** Responde 401 con mensaje de credenciales inválidas. No entrega token.
- **Evidencia:** Captura de la respuesta JSON.
- **Referencia técnica:** `POST /api/auth/login`

### ACC-10 · Consulta del perfil autenticado

- **Sistema:** API
- **Rol:** solicitante
- **Severidad:** Media
- **Precondiciones:** Token obtenido en ACC-08.
- **Pasos:**  
  1. Enviar GET /api/auth/me con el token Bearer.  
  2. Revisar la respuesta.
- **Resultado esperado:** Responde 200 con id, nombre, correo, usuario, roles y unidad del usuario.
- **Evidencia:** Captura de la respuesta JSON.
- **Referencia técnica:** `GET /api/auth/me`

### ACC-11 · Cierre de sesión de API

- **Sistema:** API
- **Rol:** solicitante
- **Severidad:** Media
- **Precondiciones:** Token activo de ACC-08.
- **Pasos:**  
  1. Enviar POST /api/auth/logout con el token.  
  2. Reutilizar el mismo token en GET /api/auth/me.
- **Resultado esperado:** El logout responde 200 y el token deja de ser válido (la segunda llamada responde 401).
- **Evidencia:** Capturas de ambas respuestas.
- **Referencia técnica:** `POST /api/auth/logout`

### ACC-12 · Límite de intentos de login (negativo)

- **Sistema:** API
- **Rol:** solicitante
- **Severidad:** Media
- **Precondiciones:** Usuario existente (`julian.alvarez`).
- **Pasos:**  
  1. Enviar 6 veces seguidas `POST /api/auth/login` con el mismo usuario y contraseña incorrecta en menos de un minuto.  
  2. Revisar la sexta respuesta.  
  3. Opcional: probar enseguida con otro usuario distinto (ej. `jefe.transporte`) desde la misma computadora.
- **Resultado esperado:** Al sexto intento del mismo usuario responde `429` (demasiadas solicitudes). Un usuario distinto en la misma red/IP institucional NO queda bloqueado.
- **Evidencia:** Captura de la respuesta 429.
- **Referencia técnica:** `RateLimiter login: 5 por minuto por username+IP`

### ACC-13 · Cuenta desactivada rechazada y sesión revocada (negativo)

- **Sistema:** API / Backoffice
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Usuario `julian.alvarez` activo. Tener acceso al panel `/admin` como `admin` en otra ventana o navegador.
- **Pasos:**  
  1. Iniciar sesión en el frontend de Solicitudes (o `POST /api/auth/login`) con `julian.alvarez` y guardar el token.  
  2. Verificar que `GET /api/auth/me` con ese token responde `200`.  
  3. En `/admin` (como `admin`), abrir **Administración → Usuarios**, buscar `julian.alvarez` y hacer clic en **Desactivar** (confirmar el aviso).  
  4. Sin cerrar sesión en el frontend, volver a llamar a `GET /api/auth/me` con el token anterior (o recargar el frontend).  
  5. Intentar iniciar sesión de nuevo en `POST /api/auth/login` con `julian.alvarez` y su contraseña correcta.  
  6. Volver a `/admin`, hacer clic en **Activar** sobre `julian.alvarez` y probar de nuevo `POST /api/auth/login` con su contraseña correcta.
- **Resultado esperado:** Al desactivar, el token anterior queda rechazado de inmediato (`401` o `403`) y el login responde `403` con *"La cuenta está desactivada. Contacte al administrador."* Tras reactivar la cuenta (paso 6), el login vuelve a responder `200 OK` con un token nuevo.
- **Evidencia:** Captura del botón Desactivar, del rechazo del token viejo, del 403 en login y del 200 OK tras reactivar.
- **Referencia técnica:** `TokenAuthController::login` + middleware `cuenta.activa` + `User::booted`

## TRA – Transporte

### TRA-01 · Crear solicitud de transporte en borrador

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Sesión de julian.alvarez. Catálogos de unidades y tipos de vehículo cargados.
- **Pasos:**  
  1. Entrar al módulo de Transporte.  
  2. Presionar Nueva solicitud.  
  3. Completar unidad solicitante, tipo de vehículo, motivo, origen, destino, fecha de salida y retorno.  
  4. Guardar.
- **Resultado esperado:** La solicitud se guarda en estado Borrador con un código único (TR-AAAA-####) y aparece en Mis solicitudes.
- **Evidencia:** Captura del código generado y del listado.
- **Referencia técnica:** `POST /api/solicitudes-transporte`

### TRA-02 · Validación de campos obligatorios (negativo)

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Sesión de solicitante.
- **Pasos:**  
  1. Abrir Nueva solicitud de transporte.  
  2. Dejar vacíos tipo de vehículo, motivo y destino.  
  3. Intentar guardar.
- **Resultado esperado:** No crea la solicitud y muestra los errores en los campos obligatorios.
- **Evidencia:** Captura de los mensajes de validación.
- **Referencia técnica:** `POST /api/solicitudes-transporte`

### TRA-03 · Enviar solicitud a revisión

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Solicitud en borrador (TRA-01).
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Enviar.  
  3. Confirmar la acción.
- **Resultado esperado:** La solicitud pasa a estado Pendiente. Genera notificación in-app a jefatura y registra el evento en el historial.
- **Evidencia:** Captura del estado y de la notificación.
- **Referencia técnica:** `POST /api/solicitudes-transporte/{solicitud}/enviar`

### TRA-04 · Editar solicitud antes de enviarla

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Media
- **Precondiciones:** Solicitud en borrador.
- **Pasos:**  
  1. Abrir la solicitud en borrador.  
  2. Modificar el motivo y el destino.  
  3. Guardar cambios.
- **Resultado esperado:** Si el frontend permite editar, los cambios se guardan y se reflejan al reabrir; el código no cambia. La API no expone endpoint de actualización: si no hay forma de editar, registrar hallazgo para definir si se implementa.
- **Evidencia:** Captura del antes y después.
- **Referencia técnica:** `Sin endpoint de actualización en la API (verificar la edición en el frontend de Solicitudes)`

### TRA-05 · Observar una solicitud

- **Sistema:** Backoffice
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud en estado Pendiente.
- **Pasos:**  
  1. Entrar a Bandeja Operativa o Aprobaciones.  
  2. Abrir la solicitud.  
  3. Presionar Observar y escribir un comentario.  
  4. Confirmar.
- **Resultado esperado:** La solicitud pasa a En revisión y el comentario queda visible para el solicitante.
- **Evidencia:** Captura del estado y del comentario.
- **Referencia técnica:** `POST /api/solicitudes-transporte/{solicitud}/observacion`

### TRA-06 · Pre-aprobar una solicitud

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Solicitud en revisión o pendiente.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Pre-aprobar.  
  3. Confirmar.
- **Resultado esperado:** La solicitud pasa a Pre-aprobada y aparece en el listado de pendientes de jefatura.
- **Evidencia:** Captura del estado y del listado de jefatura.
- **Referencia técnica:** `POST /api/solicitudes-transporte/{solicitud}/pre-aprobar`

### TRA-07 · Ver comparativa de asignación

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Pre-aprobada con sugerencia de vehículo y motorista.
- **Pasos:**  
  1. Abrir la solicitud en Pendientes de Jefatura.  
  2. Entrar a Comparativa.  
  3. Revisar sugerencia y opciones manuales.
- **Resultado esperado:** Muestra la sugerencia del sistema y permite elegir vehículo y motorista manualmente, con disponibilidad visible.
- **Evidencia:** Captura de la pantalla comparativa.
- **Referencia técnica:** `GET /api/solicitudes-transporte/{solicitud}/comparativa`

### TRA-08 · Aprobar solicitud (aprobación simple)

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Pendiente o En revisión.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Aprobar.  
  3. Confirmar.
- **Resultado esperado:** La solicitud pasa a Aprobada. El solicitante y el motorista asignado reciben notificación.
- **Evidencia:** Captura del estado y de las notificaciones.
- **Referencia técnica:** `POST /api/solicitudes-transporte/{solicitud}/aprobar`

### TRA-09 · Aprobar con decisión sugerida

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Pre-aprobada con sugerencia generada.
- **Pasos:**  
  1. Abrir Comparativa.  
  2. Elegir la opción sugerida.  
  3. Escribir comentario y confirmar la decisión.
- **Resultado esperado:** La solicitud queda aprobada con el vehículo y motorista sugeridos, y la decisión se guarda con fecha y usuario.
- **Evidencia:** Captura de la decisión y del detalle.
- **Referencia técnica:** `POST /api/solicitudes-transporte/{solicitud}/aprobar-con-decision`

### TRA-10 · Aprobar con decisión manual

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Pre-aprobada.
- **Pasos:**  
  1. Abrir Comparativa.  
  2. Elegir vehículo y motorista manualmente.  
  3. Escribir comentario y confirmar.
- **Resultado esperado:** La solicitud queda aprobada con los recursos elegidos. Si había recursos previos, se liberan.
- **Evidencia:** Captura de la decisión.
- **Referencia técnica:** `POST /api/solicitudes-transporte/{solicitud}/aprobar-con-decision`

### TRA-11 · Rechazar solicitud con motivo

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Pre-aprobada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Rechazar.  
  3. Escribir el motivo y confirmar.
- **Resultado esperado:** La solicitud pasa a Rechazada. El motivo queda visible y el solicitante recibe notificación y correo.
- **Evidencia:** Captura del estado, motivo y notificación.
- **Referencia técnica:** `POST /api/solicitudes-transporte/{solicitud}/rechazar`

### TRA-12 · Desbloquear solicitud rechazada o aprobada

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Solicitud en estado Aprobada, Pre-aprobada o Rechazada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Desbloquear.  
  3. Confirmar.
- **Resultado esperado:** La solicitud vuelve a Pendiente y puede reenviarse o corregirse.
- **Evidencia:** Captura del estado anterior y posterior.
- **Referencia técnica:** `POST /api/solicitudes-transporte/{solicitud}/desbloquear`

### TRA-13 · Programar una solicitud pre-aprobada

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Solicitud en Pre-aprobada con decisión aprobada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Programar.  
  3. Confirmar la fecha de programación.
- **Resultado esperado:** La solicitud pasa a Programada y genera la notificación ViajeProgramado al motorista (no ViajeAsignado).
- **Evidencia:** Captura del estado y de la notificación.
- **Referencia técnica:** `POST /api/solicitudes-transporte/{solicitud}/programar`

### TRA-14 · Asignar vehículo y motorista desde operaciones

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Revisión o Pre-aprobada. Vehículo P42697 y motorista 3500 disponibles.
- **Pasos:**  
  1. Entrar a Bandeja Operativa.  
  2. Abrir la solicitud.  
  3. Seleccionar vehículo y motorista.  
  4. Justificar si hay cambio respecto de la sugerencia y confirmar.
- **Resultado esperado:** Guarda la asignación, deja la solicitud en Pre-aprobada y registra el cambio detectado en la bitácora.
- **Evidencia:** Captura de la asignación y del historial.
- **Referencia técnica:** `POST /api/solicitudes-transporte/{solicitud}/asignar-recursos`

### TRA-15 · Reasignar vehículo y motorista

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Solicitud con recursos asignados.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Reasignar.  
  3. Elegir otro vehículo y otro motorista.  
  4. Escribir el motivo y confirmar.
- **Resultado esperado:** Actualiza la asignación, notifica al motorista anterior y al nuevo, y guarda el motivo.
- **Evidencia:** Captura de la asignación y de ambas notificaciones.
- **Referencia técnica:** `PUT /api/solicitudes-transporte/{solicitud}/reasignar`

### TRA-16 · Reasignar a motorista con viaje solapado (negativo)

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Dos solicitudes con fechas que se cruzan y el mismo motorista en la primera.
- **Pasos:**  
  1. Abrir la segunda solicitud.  
  2. Intentar reasignar al motorista ocupado en ese horario.  
  3. Confirmar.
- **Resultado esperado:** El sistema rechaza la reasignación con mensaje de solapamiento. No modifica la asignación.
- **Evidencia:** Captura del mensaje de error.
- **Referencia técnica:** `POST /api/solicitudes-transporte/{solicitud}/reasignar`

### TRA-17 · Reasignar a motorista con licencia vencida (negativo)

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Motorista con fecha_vencimiento_licencia anterior a la fecha del viaje (editar en su ficha).
- **Pasos:**  
  1. Abrir una solicitud vigente.  
  2. Intentar asignar o reasignar a ese motorista.  
  3. Confirmar.
- **Resultado esperado:** El sistema rechaza la asignación indicando licencia vencida. No guarda cambios.
- **Evidencia:** Captura del mensaje de error.
- **Referencia técnica:** `Validación de licencia en asignación`

### TRA-18 · Asignar vehículo no disponible (negativo)

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Vehículo marcado como no disponible o en mantenimiento.
- **Pasos:**  
  1. Abrir una solicitud en revisión.  
  2. Elegir el vehículo no disponible.  
  3. Confirmar la asignación.
- **Resultado esperado:** El sistema rechaza la asignación con mensaje de vehículo no disponible. No guarda cambios.
- **Evidencia:** Captura del mensaje de error.
- **Referencia técnica:** `POST /api/solicitudes-transporte/{solicitud}/asignar-recursos`

### TRA-19 · Agregar destino adicional

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Media
- **Precondiciones:** Solicitud aprobada o en ejecución.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Agregar un destino adicional con motivo.  
  3. Guardar.
- **Resultado esperado:** El destino adicional se guarda y aparece en el detalle, en el PDF de misión y en la app del motorista.
- **Evidencia:** Captura del detalle y del PDF.
- **Referencia técnica:** `PATCH /api/solicitudes-transporte/{solicitud}/destino-adicional`

### TRA-20 · Cancelar solicitud en borrador o pendiente

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Borrador o Pendiente.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Cancelar.  
  3. Escribir el motivo y confirmar.
- **Resultado esperado:** La solicitud pasa a Cancelada, guarda el motivo y deja de aparecer en pendientes.
- **Evidencia:** Captura del estado y del motivo.
- **Referencia técnica:** `POST /api/solicitudes-transporte/{solicitud}/cancelar`

### TRA-21 · Cancelar en estado no permitido (negativo)

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Media
- **Precondiciones:** Solicitud en estado Aprobada o En ejecución.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Intentar cancelar.
- **Resultado esperado:** El sistema muestra que solo se puede cancelar en Borrador o Pendiente. No cambia el estado.
- **Evidencia:** Captura del mensaje.
- **Referencia técnica:** `POST /api/solicitudes-transporte/{solicitud}/cancelar`

### TRA-22 · Autoaprobación de solicitud propia (negativo)

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Usuario con rol jefe que además creó la solicitud.
- **Pasos:**  
  1. Iniciar sesión como jefe creador.  
  2. Intentar aprobar su propia solicitud.
- **Resultado esperado:** El sistema rechaza la aprobación con mensaje de que no puede aprobar su propia solicitud.
- **Evidencia:** Captura del mensaje.
- **Referencia técnica:** `Validación solicitante_id === jefeId`

### TRA-23 · Descargar documento oficial de transporte

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud de transporte en estado Programada o Completada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Documento oficial.  
  3. Abrir el PDF descargado.
- **Resultado esperado:** Descarga un PDF con encabezado institucional, datos de la solicitud, vehículo, motorista y firmas. Sin campos de valor ni monto.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `GET /api/solicitudes-transporte/{solicitud}/documento-oficial`

### TRA-24 · Descargar misión oficial de transporte

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud de transporte aprobada con vehículo y motorista.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Misión oficial.  
  3. Revisar el PDF.
- **Resultado esperado:** El PDF incluye el texto de misión, placas, vehículo, motorista, ruta y destinos adicionales.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `GET /api/solicitudes-transporte/{solicitud}/mision-oficial`

### TRA-25 · Documento oficial en estado no permitido (negativo)

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Solicitud en Borrador o Rechazada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Intentar descargar el documento oficial.
- **Resultado esperado:** El sistema rechaza la descarga con mensaje de estado no permitido.
- **Evidencia:** Captura del mensaje.
- **Referencia técnica:** `GET /api/solicitudes-transporte/{solicitud}/documento-oficial`

### TRA-26 · Historial de estados y bitácora de la solicitud

- **Sistema:** Backoffice
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Solicitud recorrida por varios estados.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Entrar a Historial de estados.  
  3. Revisar Bitácora de eventos.
- **Resultado esperado:** Se ven todas las transiciones en orden, con usuario, fecha y comentario; y cada acción registrada en bitácora.
- **Evidencia:** Captura del historial y la bitácora.
- **Referencia técnica:** `HistorialEstadoResource / BitacoraEventoResource`

## COM – Combustible

### COM-01 · Crear solicitud de combustible en borrador

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Vehículo P42697 con asignación vigente de motorista (crearla antes en Asignación Vehículo-Motorista si no existe).
- **Pasos:**  
  1. Entrar al módulo de Combustible.  
  2. Presionar Nueva solicitud.  
  3. Elegir vehículo, cantidad de galones, motivo y destino.  
  4. Guardar.
- **Resultado esperado:** Se crea en estado Borrador con código CB-AAAA-####. El motorista se toma automáticamente de la asignación vigente.
- **Evidencia:** Captura del código y del listado.
- **Referencia técnica:** `POST /api/solicitudes-combustible`

### COM-02 · Crear combustible con vehículo sin motorista (negativo)

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Vehículo activo sin asignación vigente de motorista.
- **Pasos:**  
  1. Abrir Nueva solicitud de combustible.  
  2. Elegir ese vehículo.  
  3. Completar el resto y guardar.
- **Resultado esperado:** El sistema rechaza la creación indicando que el vehículo no tiene motorista asignado.
- **Evidencia:** Captura del mensaje de error.
- **Referencia técnica:** `SolicitudCombustibleService::crear`

### COM-03 · Validación de campos obligatorios de combustible (negativo)

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Media
- **Precondiciones:** Sesión de solicitante.
- **Pasos:**  
  1. Abrir Nueva solicitud de combustible.  
  2. Dejar vacíos vehículo y cantidad.  
  3. Intentar guardar.
- **Resultado esperado:** No crea la solicitud y muestra los errores en los campos obligatorios.
- **Evidencia:** Captura de los mensajes.
- **Referencia técnica:** `POST /api/solicitudes-combustible`

### COM-04 · Enviar solicitud de combustible

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Solicitud de combustible en borrador.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Enviar.  
  3. Confirmar.
- **Resultado esperado:** Pasa a Pendiente y notifica a jefatura.
- **Evidencia:** Captura del estado y de la notificación.
- **Referencia técnica:** `POST /api/solicitudes-combustible/{solicitud}/enviar`

### COM-05 · Observar solicitud de combustible

- **Sistema:** Backoffice
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Solicitud en Pendiente.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Observar.  
  3. Escribir comentario y confirmar.
- **Resultado esperado:** Pasa a En revisión con el comentario visible.
- **Evidencia:** Captura del estado y comentario.
- **Referencia técnica:** `POST /api/solicitudes-combustible/{solicitud}/observacion`

### COM-06 · Pre-aprobar solicitud de combustible

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Solicitud en revisión o pendiente.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Pre-aprobar.  
  3. Confirmar.
- **Resultado esperado:** Pasa a Pre-aprobada y aparece en pendientes de jefatura.
- **Evidencia:** Captura del estado.
- **Referencia técnica:** `POST /api/solicitudes-combustible/{solicitud}/pre-aprobar`

### COM-07 · Aprobar solicitud de combustible

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Pre-aprobada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Aprobar.  
  3. Confirmar.
- **Resultado esperado:** Pasa a Aprobada. El solicitante recibe notificación. Queda habilitada para asignar vales.
- **Evidencia:** Captura del estado y notificación.
- **Referencia técnica:** `POST /api/solicitudes-combustible/{solicitud}/aprobar`

### COM-08 · Rechazar solicitud de combustible

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Pre-aprobada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Rechazar.  
  3. Escribir motivo y confirmar.
- **Resultado esperado:** Pasa a Rechazada con motivo visible; el solicitante recibe notificación y correo.
- **Evidencia:** Captura del estado, motivo y notificación.
- **Referencia técnica:** `POST /api/solicitudes-combustible/{solicitud}/rechazar`

### COM-09 · Ver comparativa de combustible

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Solicitud en Pre-aprobada.
- **Pasos:**  
  1. Abrir la solicitud en Pendientes de Jefatura.  
  2. Entrar a Comparativa.  
  3. Revisar los datos.
- **Resultado esperado:** Muestra la información de la solicitud y del vehículo/motorista para decidir.
- **Evidencia:** Captura de la comparativa.
- **Referencia técnica:** `GET /api/solicitudes-combustible/{solicitud}/comparativa`

### COM-10 · Aprobar combustible con decisión

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Pre-aprobada.
- **Pasos:**  
  1. Abrir Comparativa.  
  2. Elegir la decisión.  
  3. Escribir comentario y confirmar.
- **Resultado esperado:** La solicitud queda aprobada con la decisión registrada (usuario, fecha y comentario).
- **Evidencia:** Captura de la decisión.
- **Referencia técnica:** `POST /api/solicitudes-combustible/{solicitud}/aprobar-con-decision`

### COM-11 · Asignar vales de combustible

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Aprobada. Contrato 102 activo con saldo. Serie 44 activa con correlativos.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Asignar vales.  
  3. Elegir contrato 102, serie 44 y cantidad de vales.  
  4. Confirmar.
- **Resultado esperado:** Pasa a Asignada, guarda rango de correlativos y monto, descuenta el saldo del contrato y avanza el correlativo de la serie.
- **Evidencia:** Captura del rango asignado y del saldo antes/después.
- **Referencia técnica:** `POST /api/solicitudes-combustible/{solicitud}/asignar-vales`

### COM-12 · Asignar carga por lote

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Aprobada. Lote de carga configurado.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Asignar carga.  
  3. Elegir el lote y confirmar.
- **Resultado esperado:** La solicitud pasa a Asignada una sola vez, con una sola notificación al solicitante y un solo registro en historial.
- **Evidencia:** Captura del estado, notificación e historial.
- **Referencia técnica:** `POST /api/solicitudes-combustible/{solicitud}/asignar-carga`

### COM-13 · Asignar vales sin saldo suficiente (negativo)

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Contrato con saldo menor al monto solicitado (o en cero).
- **Pasos:**  
  1. Abrir una solicitud aprobada.  
  2. Elegir ese contrato y una cantidad que supere el saldo.  
  3. Confirmar.
- **Resultado esperado:** El sistema rechaza la asignación con mensaje de presupuesto insuficiente. No descuenta saldo ni avanza correlativos.
- **Evidencia:** Captura del mensaje y del saldo intacto.
- **Referencia técnica:** `Pendiente: validación monto_disponible`

### COM-14 · Asignar serie de otro contrato (negativo)

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Contrato 102 con serie 45 (pertenece al contrato 106).
- **Pasos:**  
  1. Abrir una solicitud aprobada.  
  2. Elegir contrato 102 y serie 45.  
  3. Confirmar.
- **Resultado esperado:** El sistema rechaza indicando que la serie no pertenece al contrato.
- **Evidencia:** Captura del mensaje.
- **Referencia técnica:** `Validación serie.contrato_id === contrato.id`

### COM-15 · Asignar vales sin correlativos disponibles (negativo)

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Media
- **Precondiciones:** Serie con correlativo_actual mayor a correlativo_fin.
- **Pasos:**  
  1. Abrir una solicitud aprobada.  
  2. Elegir esa serie y cantidad de vales.  
  3. Confirmar.
- **Resultado esperado:** El sistema rechaza indicando que la serie no tiene cargas disponibles.
- **Evidencia:** Captura del mensaje.
- **Referencia técnica:** `Validación de correlativos`

### COM-16 · Finalizar solicitud con comprobantes

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Asignada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Adjuntar comprobantes (imagen o PDF).  
  3. Presionar Finalizar.
- **Resultado esperado:** Pasa a Completada y queda disponible para liquidación.
- **Evidencia:** Captura del estado y de los comprobantes.
- **Referencia técnica:** `POST /api/solicitudes-combustible/{solicitud}/finalizar`

### COM-17 · Liquidar solicitud de combustible

- **Sistema:** Backoffice
- **Rol:** liquidador
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Completada. Usuario con rol liquidador creado.
- **Pasos:**  
  1. Entrar a Listado de Solicitudes (menú Listado de Solicitudes).  
  2. Abrir la solicitud en estado Completada.  
  3. Presionar Liquidar.  
  4. Revisar comprobantes y montos.  
  5. Confirmar la liquidación.
- **Resultado esperado:** Pasa a Liquidada y se crea el registro de liquidación con el usuario y la fecha.
- **Evidencia:** Captura del estado y de la liquidación.
- **Referencia técnica:** `PanelLiquidaciones::abrirModalLiquidar (tipo combustible) / LiquidacionCombustibleResource`

### COM-18 · Descargar documento oficial de combustible

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Asignada o Completada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Documento oficial.  
  3. Revisar el PDF.
- **Resultado esperado:** Descarga el PDF con datos de la solicitud, vales y firmas. Sin campos de valor ni monto.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `GET /api/solicitudes-combustible/{solicitud}/documento-oficial`

### COM-19 · Desbloquear solicitud de combustible

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Solicitud en estado Aprobada o Rechazada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Desbloquear.  
  3. Confirmar.
- **Resultado esperado:** La solicitud vuelve a Pendiente y permite corregirse.
- **Evidencia:** Captura del estado anterior y posterior.
- **Referencia técnica:** `POST /api/solicitudes-combustible/{solicitud}/desbloquear`

### COM-20 · Historial y bitácora de combustible

- **Sistema:** Backoffice
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Solicitud con envío, aprobación y asignación de vales.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Revisar Historial de estados.  
  3. Revisar Bitácora de eventos.
- **Resultado esperado:** Se ven todas las transiciones en orden y el descuento de saldo coincide con lo asignado.
- **Evidencia:** Captura del historial y del saldo del contrato.
- **Referencia técnica:** `HistorialEstadoResource / BitacoraEventoResource`

## MAN – Mantenimiento

### MAN-01 · Crear solicitud de mantenimiento en borrador

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Vehículo activo y catálogos de tipo de mantenimiento cargados.
- **Pasos:**  
  1. Entrar al módulo de Mantenimiento.  
  2. Presionar Nueva solicitud.  
  3. Elegir vehículo, tipo de mantenimiento, motivo y taller/proveedor.  
  4. Guardar.
- **Resultado esperado:** Se crea en estado Borrador con código MT-AAAA-#### y aparece en Mis solicitudes.
- **Evidencia:** Captura del código y del listado.
- **Referencia técnica:** `POST /api/solicitudes-mantenimiento`

### MAN-02 · Validación de campos obligatorios de mantenimiento (negativo)

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Media
- **Precondiciones:** Sesión de solicitante.
- **Pasos:**  
  1. Abrir Nueva solicitud de mantenimiento.  
  2. Dejar vacíos vehículo y motivo.  
  3. Intentar guardar.
- **Resultado esperado:** No crea la solicitud y muestra los errores en los campos obligatorios.
- **Evidencia:** Captura de los mensajes.
- **Referencia técnica:** `POST /api/solicitudes-mantenimiento`

### MAN-03 · Enviar solicitud de mantenimiento

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Solicitud en borrador.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Enviar.  
  3. Confirmar.
- **Resultado esperado:** Pasa a Pendiente y notifica a jefatura.
- **Evidencia:** Captura del estado y notificación.
- **Referencia técnica:** `POST /api/solicitudes-mantenimiento/{solicitud}/enviar`

### MAN-04 · Observar solicitud de mantenimiento

- **Sistema:** Backoffice
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Solicitud en Pendiente.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Observar.  
  3. Escribir comentario y confirmar.
- **Resultado esperado:** Pasa a En revisión con el comentario visible.
- **Evidencia:** Captura del estado y comentario.
- **Referencia técnica:** `POST /api/solicitudes-mantenimiento/{solicitud}/observacion`

### MAN-05 · Pre-aprobar solicitud de mantenimiento

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Solicitud en revisión o pendiente.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Pre-aprobar.  
  3. Confirmar.
- **Resultado esperado:** Pasa a Pre-aprobada y aparece en pendientes de jefatura.
- **Evidencia:** Captura del estado.
- **Referencia técnica:** `POST /api/solicitudes-mantenimiento/{solicitud}/pre-aprobar`

### MAN-06 · Aprobar solicitud de mantenimiento

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Pre-aprobada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Aprobar.  
  3. Confirmar.
- **Resultado esperado:** Pasa a Aprobada y el solicitante recibe notificación.
- **Evidencia:** Captura del estado y notificación.
- **Referencia técnica:** `POST /api/solicitudes-mantenimiento/{solicitud}/aprobar`

### MAN-07 · Rechazar solicitud de mantenimiento

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Pre-aprobada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Rechazar.  
  3. Escribir motivo y confirmar.
- **Resultado esperado:** Pasa a Rechazada con motivo visible; el solicitante recibe notificación y correo.
- **Evidencia:** Captura del estado, motivo y notificación.
- **Referencia técnica:** `POST /api/solicitudes-mantenimiento/{solicitud}/rechazar`

### MAN-08 · Pasar solicitud a ejecución

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Aprobada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar En ejecución.  
  3. Confirmar.
- **Resultado esperado:** Pasa a En ejecución y queda registrada la fecha de inicio.
- **Evidencia:** Captura del estado.
- **Referencia técnica:** `POST /api/solicitudes-mantenimiento/{solicitud}/en-ejecucion`

### MAN-09 · Finalizar solicitud de mantenimiento

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Solicitud en En ejecución.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Registrar costo y observaciones.  
  3. Presionar Finalizar.
- **Resultado esperado:** Pasa a Completada y queda disponible para liquidación y evaluación.
- **Evidencia:** Captura del estado y del costo.
- **Referencia técnica:** `POST /api/solicitudes-mantenimiento/{solicitud}/finalizar`

### MAN-10 · Evaluar servicio de mantenimiento

- **Sistema:** Backoffice
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Solicitud en Completada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Entrar a Evaluar.  
  3. Calificar el servicio y guardar.
- **Resultado esperado:** La evaluación queda guardada. El estado de la solicitud no cambia.
- **Evidencia:** Captura de la evaluación.
- **Referencia técnica:** `POST /api/solicitudes-mantenimiento/{solicitud}/evaluar`

### MAN-11 · Liquidar solicitud de mantenimiento

- **Sistema:** Backoffice
- **Rol:** liquidador
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Completada.
- **Pasos:**  
  1. Entrar a Listado de Solicitudes (menú Listado de Solicitudes).  
  2. Abrir la solicitud en estado Completada.  
  3. Presionar Liquidar.  
  4. Revisar montos y confirmar.
- **Resultado esperado:** Pasa a Liquidada y se crea el registro de liquidación.
- **Evidencia:** Captura del estado y de la liquidación.
- **Referencia técnica:** `PanelLiquidaciones::abrirModalLiquidar (tipo mantenimiento)`

### MAN-12 · Descargar orden de trabajo

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud en En ejecución o Aprobada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Orden de trabajo.  
  3. Revisar el PDF.
- **Resultado esperado:** Descarga el PDF con datos del vehículo, taller, trabajo solicitado y firmas.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `GET /api/solicitudes-mantenimiento/{solicitud}/orden-trabajo`

### MAN-13 · Orden de trabajo en estado no permitido (negativo)

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Solicitud en Borrador.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Intentar descargar la orden de trabajo.
- **Resultado esperado:** El sistema rechaza la descarga con mensaje de estado no permitido.
- **Evidencia:** Captura del mensaje.
- **Referencia técnica:** `GET /api/solicitudes-mantenimiento/{solicitud}/orden-trabajo`

### MAN-14 · Historial y bitácora de mantenimiento

- **Sistema:** Backoffice
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Solicitud con envío, aprobación y ejecución.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Revisar Historial de estados.  
  3. Revisar Bitácora de eventos.
- **Resultado esperado:** Se ven todas las transiciones en orden, con usuario y fecha.
- **Evidencia:** Captura del historial y la bitácora.
- **Referencia técnica:** `HistorialEstadoResource / BitacoraEventoResource`

### MAN-15 · Editar solicitud de mantenimiento en borrador

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Media
- **Precondiciones:** Solicitud en Borrador.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Cambiar el motivo y el taller.  
  3. Guardar.
- **Resultado esperado:** Si el frontend permite editar, los cambios se guardan y se reflejan al reabrir; el código no cambia. La API no expone endpoint de actualización: si no hay forma de editar, registrar hallazgo.
- **Evidencia:** Captura del antes y después.
- **Referencia técnica:** `Sin endpoint de actualización en la API (verificar la edición en el frontend de Solicitudes)`

## MOT - App Motoristas

> Estos casos no dependen de LDAP. Con `LDAP_ENABLED=true` deben seguir funcionando con PIN local; la regresión se valida en LDAP-05.

### MOT-01 · Generar PIN temporal desde el panel

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Alta
- **Precondiciones:** Motorista ALFREDO LOPEZ LOPEZ (expediente 3500) activo y con teléfono 7700-0001. Nota: los motoristas no tienen usuario de red; ingresan con su teléfono y PIN.
- **Pasos:**  
  1. Entrar a **Motoristas** en el panel (`/admin`).  
  2. Buscar el expediente `3500`.  
  3. Presionar **Ver** (ícono del ojo).  
  4. Presionar el botón verde **Generar PIN temporal**.  
  5. Anotar el **Teléfono de acceso** (`77000001`) y el **PIN temporal** de 4 dígitos que aparecen en la notificación.
- **Resultado esperado:** Muestra una notificación persistente con el **Teléfono de acceso** (`77000001`) y un **PIN temporal** de 4 dígitos. El PIN queda guardado cifrado y no se puede volver a consultar.
- **Evidencia:** Captura de la notificación con el teléfono de acceso y el PIN.
- **Referencia técnica:** `ViewMotorista::generarPin`

### MOT-02 · Regenerar PIN invalida el anterior

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Alta
- **Precondiciones:** PIN generado en MOT-01 (anotado).
- **Pasos:**  
  1. Volver a la ficha del mismo motorista.  
  2. Presionar Generar PIN temporal otra vez.  
  3. Anotar el nuevo PIN.  
  4. Probar en la app el PIN anterior.
- **Resultado esperado:** Sale un PIN nuevo. El PIN anterior deja de funcionar y solo sirve el más reciente.
- **Evidencia:** Captura de ambos PIN y del intento fallido.
- **Referencia técnica:** `ViewMotorista::generarPin`

### MOT-03 · Activar cuenta desde la app

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** Motorista 3500 con usuario pendiente de activación. Teléfono de prueba 7700-0001.
- **Pasos:**  
  1. Abrir la app de motoristas.  
  2. Entrar a Activar cuenta.  
  3. Escribir expediente 3500 y teléfono 7700-0001.  
  4. Confirmar.
- **Resultado esperado:** Devuelve un PIN temporal y deja el usuario = teléfono (77000001). La cuenta queda pendiente de cambiar PIN.
- **Evidencia:** Captura del PIN y del usuario mostrado.
- **Referencia técnica:** `POST /api/auth/motorista/activar-cuenta`

### MOT-04 · Activar con expediente inexistente (negativo)

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** App disponible.
- **Pasos:**  
  1. Entrar a Activar cuenta.  
  2. Escribir expediente 999999 y un teléfono.  
  3. Confirmar.
- **Resultado esperado:** Muestra el mensaje de que el número de expediente no fue encontrado. No crea usuario.
- **Evidencia:** Captura del mensaje.
- **Referencia técnica:** `POST /api/auth/motorista/activar-cuenta`

### MOT-05 · Activar una cuenta ya activada (negativo)

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Media
- **Precondiciones:** Cuenta ya activada y con PIN definitivo (MOT-08).
- **Pasos:**  
  1. Entrar a Activar cuenta.  
  2. Escribir el mismo expediente y teléfono.  
  3. Confirmar.
- **Resultado esperado:** Muestra que la cuenta ya fue activada e indica iniciar sesión directamente.
- **Evidencia:** Captura del mensaje.
- **Referencia técnica:** `POST /api/auth/motorista/activar-cuenta`

### MOT-06 · Iniciar sesión en la app con teléfono y PIN

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** PIN temporal vigente del motorista (obtenido en MOT-01 o MOT-03).
- **Pasos:**  
  1. Abrir la app de Motoristas.  
  2. Escribir el teléfono `77000001` (también funciona si se escribe con guion `7700-0001`) y el PIN temporal de 4 dígitos.  
  3. Presionar **Entrar**.
- **Resultado esperado:** Ingresa y la app solicita elegir su propio PIN definitivo por ser el primer acceso.
- **Evidencia:** Captura de la pantalla de cambio de PIN.
- **Referencia técnica:** `POST /api/auth/login`

### MOT-07 · Iniciar sesión con PIN incorrecto (negativo)

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** Usuario de motorista activo.
- **Pasos:**  
  1. Abrir la app.  
  2. Escribir el usuario y un PIN incorrecto.  
  3. Entrar.
- **Resultado esperado:** Muestra credenciales inválidas y no permite el acceso.
- **Evidencia:** Captura del mensaje.
- **Referencia técnica:** `POST /api/auth/login`

### MOT-08 · Cambiar el PIN inicial por uno propio

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** Sesión iniciada con PIN temporal (MOT-06).
- **Pasos:**  
  1. En la pantalla de cambio de PIN, escribir 1234 y confirmarlo.  
  2. Guardar.
- **Resultado esperado:** Confirma que el PIN quedó configurado y ya no vuelve a pedir el cambio.
- **Evidencia:** Captura de la confirmación.
- **Referencia técnica:** `POST /api/auth/motorista/cambiar-pin-inicial`

### MOT-09 · Validación del nuevo PIN (negativo)

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Media
- **Precondiciones:** Sesión iniciada con PIN temporal.
- **Pasos:**  
  1. Intentar guardar un PIN de 3 dígitos.  
  2. Intentar guardar un PIN cuya confirmación no coincide.
- **Resultado esperado:** En ambos casos muestra error de validación y no guarda cambios.
- **Evidencia:** Captura de los mensajes.
- **Referencia técnica:** `Regla: 4 dígitos y confirmación igual`

### MOT-10 · Iniciar sesión con el PIN nuevo

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** PIN definitivo configurado (MOT-08).
- **Pasos:**  
  1. Cerrar sesión.  
  2. Entrar con usuario 77000001 y el PIN nuevo.
- **Resultado esperado:** Ingresa directamente al inicio sin pedir cambio de PIN.
- **Evidencia:** Captura del inicio de la app.
- **Referencia técnica:** `POST /api/auth/login`

### MOT-11 · Marcarse como no disponible

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** Sesión de motorista activa.
- **Pasos:**  
  1. Entrar a Mi estado.  
  2. Elegir No disponible.  
  3. Escribir el motivo (y adjuntar evidencia si aplica).  
  4. Guardar.
- **Resultado esperado:** El estado cambia a No disponible, se registra en el historial y se envía correo a los jefes.
- **Evidencia:** Captura del estado y del historial.
- **Referencia técnica:** `POST /api/motoristas/me/estado`

### MOT-12 · Marcarse como disponible

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Media
- **Precondiciones:** Motorista marcado como no disponible.
- **Pasos:**  
  1. Entrar a Mi estado.  
  2. Elegir Disponible.  
  3. Guardar.
- **Resultado esperado:** El estado vuelve a Disponible y aparece como disponible para asignaciones.
- **Evidencia:** Captura del estado.
- **Referencia técnica:** `POST /api/motoristas/me/estado`

### MOT-13 · Ver historial propio de estados

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Media
- **Precondiciones:** Al menos un cambio de estado registrado.
- **Pasos:**  
  1. Entrar a Historial.  
  2. Revisar los registros.
- **Resultado esperado:** Lista los cambios con fecha, estado y motivo, del más reciente al más antiguo.
- **Evidencia:** Captura del historial.
- **Referencia técnica:** `GET /api/motoristas/me/historial`

### MOT-14 · Ver listado de viajes asignados

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** Solicitud de transporte aprobada o asignada al motorista 3500.
- **Pasos:**  
  1. Entrar a Mis viajes.  
  2. Revisar el listado.
- **Resultado esperado:** Aparecen los viajes del motorista con código, destino, fecha y estado.
- **Evidencia:** Captura del listado.
- **Referencia técnica:** `GET /api/motoristas/me/viajes`

### MOT-15 · Ver detalle de un viaje

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Media
- **Precondiciones:** Viaje asignado visible en MOT-14.
- **Pasos:**  
  1. Abrir el viaje.  
  2. Revisar datos del vehículo, ruta y horarios.
- **Resultado esperado:** Muestra el detalle completo y las acciones permitidas según el estado.
- **Evidencia:** Captura del detalle.
- **Referencia técnica:** `GET /api/motoristas/me/viajes/{solicitud}`

### MOT-16 · Iniciar viaje desde la app

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** Viaje en estado Asignada, Aprobada o Programada.
- **Pasos:**  
  1. Abrir el viaje.  
  2. Presionar Iniciar viaje.  
  3. Confirmar.
- **Resultado esperado:** El viaje pasa a En ejecución, registra la hora de inicio y el vehículo/motorista quedan ocupados.
- **Evidencia:** Captura del estado y de la hora.
- **Referencia técnica:** `POST /api/motoristas/me/viajes/{solicitud}/iniciar`

### MOT-17 · Registrar llegada a destino

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** Viaje en En ejecución.
- **Pasos:**  
  1. Abrir el viaje.  
  2. Presionar Llegada a destino.  
  3. Confirmar.
- **Resultado esperado:** Registra la hora de llegada al destino sin cambiar el estado del viaje.
- **Evidencia:** Captura de la hora registrada.
- **Referencia técnica:** `POST /api/motoristas/me/viajes/{solicitud}/llegada`

### MOT-18 · Iniciar retorno y finalizar viaje

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** Viaje en En ejecución con llegada registrada.
- **Pasos:**  
  1. Presionar Iniciar retorno y confirmar.  
  2. Presionar Finalizar viaje y confirmar.
- **Resultado esperado:** Registra la hora de retorno, el viaje pasa a Completada y el vehículo/motorista vuelven a estar disponibles.
- **Evidencia:** Captura del estado final y de las horas.
- **Referencia técnica:** `POST /api/motoristas/me/viajes/{solicitud}/retorno y /finalizar`

### MOT-19 · Motorista desactivado no puede operar en la app (negativo)

- **Sistema:** App Motoristas / Backoffice
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** Motorista `3500` (teléfono `77000001`) activo y con sesión iniciada en la app de Motoristas (MOT-10). Tener acceso a `/admin` como `admin`.
- **Pasos:**  
  1. En la app de Motoristas, comprobar que **Mis viajes** carga normalmente con el motorista `3500`.  
  2. En `/admin` (como `admin`), abrir **Motoristas**, buscar el expediente `3500`, hacer clic en **Editar**, desmarcar la casilla **Activo** y presionar **Guardar**.  
  3. Volver a la app de Motoristas e intentar actualizar **Mis viajes** (o consultar `GET /api/motoristas/me/viajes`).  
  4. Cerrar sesión e intentar entrar de nuevo con teléfono `77000001` y su PIN correcto.  
  5. Volver a `/admin`, marcar nuevamente al motorista `3500` como **Activo**, guardar y probar otra vez el login en la app con teléfono `77000001` y su PIN.
- **Resultado esperado:** Al desactivar, la sesión previa queda rechazada de inmediato (`401` o `403`) y el login responde `403` indicando que la cuenta está desactivada. Tras reactivar al motorista (paso 5), el login vuelve a responder `200 OK` y carga la app normalmente.
- **Evidencia:** Captura del motorista desactivado en `/admin`, del rechazo en la app, del 403 en login y del acceso OK tras reactivar.
- **Referencia técnica:** `TokenAuthController::login` + middleware `cuenta.activa` + `Motorista::booted`

### MOT-20 · Activar cuenta con teléfono que no coincide (negativo)

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** Motorista `8766` (ANGEL ORLANDO ZAPATA RAMIREZ) activo con teléfono registrado `7700-0002` y cuenta aún sin activar.
- **Pasos:**  
  1. Abrir la app de Motoristas y entrar a **Activar cuenta**.  
  2. Escribir el expediente `8766` y un teléfono distinto al registrado (por ejemplo `7999-9999`).  
  3. Presionar **Confirmar**.
- **Resultado esperado:** El sistema rechaza la activación con error `422` y el mensaje genérico *"El teléfono no coincide con nuestros registros. Contacte al administrador."* (sin revelar cuál es el teléfono correcto). No crea usuario ni devuelve PIN temporal.
- **Evidencia:** Captura del mensaje de rechazo en la app (o respuesta JSON `422`).
- **Referencia técnica:** `POST /api/auth/motorista/activar-cuenta` (validación contra `motoristas.telefono`)

## JEF – Aprobaciones

### JEF-01 · Ver pendientes de jefatura de los 3 tipos

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Al menos una solicitud pre-aprobada de transporte, una de combustible y una de mantenimiento.
- **Pasos:**  
  1. Iniciar sesión en el frontend de jefatura.  
  2. Entrar a Pendientes.  
  3. Revisar la lista.
- **Resultado esperado:** Se muestran las tres solicitudes juntas, identificando el tipo y el código de cada una.
- **Evidencia:** Captura del listado.
- **Referencia técnica:** `GET /api/solicitudes/pendientes-jefatura`

### JEF-02 · Filtrar pendientes por tipo

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Pendientes de los 3 tipos (JEF-01).
- **Pasos:**  
  1. En Pendientes, aplicar el filtro Transporte.  
  2. Luego aplicar Combustible.  
  3. Luego Mantenimiento.
- **Resultado esperado:** Cada filtro muestra solo las solicitudes del tipo seleccionado.
- **Evidencia:** Captura de cada filtro.
- **Referencia técnica:** `GET /api/solicitudes/pendientes-jefatura`

### JEF-03 · Comparativa de transporte en jefatura

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud de transporte pre-aprobada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Entrar a Comparativa.  
  3. Revisar la sugerencia y las opciones.
- **Resultado esperado:** Muestra vehículo y motorista sugeridos, disponibilidad y opción de elegir manualmente.
- **Evidencia:** Captura de la comparativa.
- **Referencia técnica:** `GET /api/solicitudes-transporte/{solicitud}/comparativa`

### JEF-04 · Comparativa de combustible en jefatura

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Solicitud de combustible pre-aprobada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Entrar a Comparativa.  
  3. Revisar los datos.
- **Resultado esperado:** Muestra la información necesaria para decidir (vehículo, motorista, cantidad solicitada).
- **Evidencia:** Captura de la comparativa.
- **Referencia técnica:** `GET /api/solicitudes-combustible/{solicitud}/comparativa`

### JEF-05 · Aprobar transporte con decisión

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud de transporte pre-aprobada.
- **Pasos:**  
  1. Abrir la comparativa.  
  2. Elegir la decisión.  
  3. Escribir el comentario y confirmar.
- **Resultado esperado:** La solicitud queda aprobada, sale de pendientes y el solicitante y el motorista reciben notificación.
- **Evidencia:** Captura de la decisión y de las notificaciones.
- **Referencia técnica:** `POST /api/solicitudes-transporte/{solicitud}/aprobar-con-decision`

### JEF-06 · Aprobar combustible con decisión

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud de combustible pre-aprobada.
- **Pasos:**  
  1. Abrir la comparativa.  
  2. Elegir la decisión.  
  3. Escribir comentario y confirmar.
- **Resultado esperado:** La solicitud queda aprobada, sale de pendientes y se notifica al solicitante.
- **Evidencia:** Captura de la decisión y de la notificación.
- **Referencia técnica:** `POST /api/solicitudes-combustible/{solicitud}/aprobar-con-decision`

### JEF-07 · Rechazar desde jefatura

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud pre-aprobada de cualquiera de los 3 tipos.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Rechazar.  
  3. Escribir el motivo y confirmar.
- **Resultado esperado:** Pasa a Rechazada, sale de pendientes y el motivo queda visible para el solicitante.
- **Evidencia:** Captura del estado y del motivo.
- **Referencia técnica:** `POST /api/solicitudes-*/{solicitud}/rechazar`

### JEF-08 · Historial unificado de jefatura

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitudes de los 3 tipos con distintos estados.
- **Pasos:**  
  1. Entrar a Historial.  
  2. Revisar la lista combinada.
- **Resultado esperado:** Se ven las solicitudes de los 3 tipos con código, tipo, estado, unidad y fechas.
- **Evidencia:** Captura del historial.
- **Referencia técnica:** `GET /api/dashboard/historial-jefatura`

### JEF-09 · Filtros del historial de jefatura

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Historial con datos (JEF-08).
- **Pasos:**  
  1. Aplicar filtro por tipo.  
  2. Aplicar filtro por rango de fechas.  
  3. Limpiar filtros.
- **Resultado esperado:** El listado se ajusta a cada filtro y vuelve completo al limpiarlos.
- **Evidencia:** Captura de cada resultado.
- **Referencia técnica:** `GET /api/dashboard/historial-jefatura`

### JEF-10 · KPIs del dashboard de jefatura

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Solicitudes en distintos estados.
- **Pasos:**  
  1. Entrar al Dashboard.  
  2. Comparar los KPIs con los listados.
- **Resultado esperado:** Los conteos de pendientes, aprobadas, rechazadas y completadas coinciden con las solicitudes visibles.
- **Evidencia:** Captura del dashboard y del listado.
- **Referencia técnica:** `GET /api/dashboard/summary`

### JEF-11 · Documento oficial de transporte desde jefatura

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud de transporte asignada o completada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Documento oficial.  
  3. Revisar el PDF.
- **Resultado esperado:** El PDF descarga correctamente y contiene los datos actualizados de la solicitud.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `GET /api/solicitudes-transporte/{solicitud}/documento-oficial`

### JEF-12 · Misión oficial desde jefatura

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud de transporte aprobada con recursos.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Misión oficial.  
  3. Revisar el PDF.
- **Resultado esperado:** El PDF incluye placas, vehículo, motorista, ruta y destinos adicionales.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `GET /api/solicitudes-transporte/{solicitud}/mision-oficial`

### JEF-13 · Documento oficial de combustible desde jefatura

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Solicitud de combustible asignada o completada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Documento oficial.  
  3. Revisar el PDF.
- **Resultado esperado:** El PDF descarga correctamente con los vales asignados y las firmas.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `GET /api/solicitudes-combustible/{solicitud}/documento-oficial`

### JEF-14 · Orden de trabajo desde jefatura

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Solicitud de mantenimiento en ejecución o aprobada.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Presionar Orden de trabajo.  
  3. Revisar el PDF.
- **Resultado esperado:** El PDF descarga correctamente con los datos del vehículo y del trabajo.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `GET /api/solicitudes-mantenimiento/{solicitud}/orden-trabajo`

### JEF-15 · Solicitante no puede descargar documentos de jefatura (negativo)

- **Sistema:** Jefatura
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Token de solicitante válido.
- **Pasos:**  
  1. Intentar descargar el documento oficial de una solicitud propia usando la API.  
  2. Revisar la respuesta.
- **Resultado esperado:** El sistema responde 403 y no entrega el PDF.
- **Evidencia:** Captura de la respuesta.
- **Referencia técnica:** `Rutas con role:jefe|admin|ti|super_admin`

### JEF-16 · Motorista no accede a endpoints de jefatura (negativo)

- **Sistema:** Jefatura
- **Rol:** motorista
- **Severidad:** Media
- **Precondiciones:** Token de motorista válido.
- **Pasos:**  
  1. Intentar consultar pendientes de jefatura con el token del motorista.  
  2. Intentar aprobar una solicitud.
- **Resultado esperado:** Ambas llamadas responden 403. El motorista solo puede usar sus rutas me/*.
- **Evidencia:** Captura de las respuestas.
- **Referencia técnica:** `Middleware role:jefe|admin|ti|super_admin`

## BO – Backoffice

### BO-01 · Dashboard del panel con KPIs

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Alta
- **Precondiciones:** Base con solicitudes en distintos estados.
- **Pasos:**  
  1. Entrar al panel.  
  2. Abrir Dashboard.  
  3. Revisar los widgets de transporte, mantenimiento y combustible.
- **Resultado esperado:** Los conteos y montos coinciden con los listados de cada módulo.
- **Evidencia:** Captura del dashboard.
- **Referencia técnica:** `Dashboard`

### BO-02 · Bandeja operativa unificada

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Solicitudes de los 3 tipos en distintos estados.
- **Pasos:**  
  1. Entrar a Bandeja Operativa.  
  2. Revisar las columnas y los filtros.  
  3. Abrir una solicitud de cada tipo.
- **Resultado esperado:** Se ven las solicitudes de los 3 tipos con su estado, prioridad y datos principales; el detalle abre correctamente.
- **Evidencia:** Captura del listado y de un detalle.
- **Referencia técnica:** `BandejaOperativa`

### BO-03 · Tomar solicitud para revisión

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Media
- **Precondiciones:** Solicitud en Pendiente.
- **Pasos:**  
  1. Abrir la solicitud en Bandeja.  
  2. Presionar Tomar para revisión.  
  3. Confirmar.
- **Resultado esperado:** La solicitud queda en revisión y asignada al usuario que la tomó.
- **Evidencia:** Captura del estado y del responsable.
- **Referencia técnica:** `BandejaOperativaService::tomarParaRevision`

### BO-04 · Cambiar prioridad de una solicitud

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Media
- **Precondiciones:** Solicitud en Bandeja.
- **Pasos:**  
  1. Abrir la solicitud.  
  2. Cambiar la prioridad.  
  3. Guardar.
- **Resultado esperado:** La nueva prioridad se guarda, se ordena en la bandeja y queda en bitácora.
- **Evidencia:** Captura de la prioridad y del orden.
- **Referencia técnica:** `BandejaOperativaService::actualizarPrioridad`

### BO-05 · Crear asignación vigente vehículo-motorista

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Vehículo P42697 y motorista 3500 disponibles.
- **Pasos:**  
  1. Entrar a Asignación Vehículo-Motorista.  
  2. Crear una asignación con ese vehículo y motorista.  
  3. Guardar.
- **Resultado esperado:** Se crea la asignación vigente. Si había otra vigente para el vehículo o el motorista, se cierra automáticamente.
- **Evidencia:** Captura de la asignación y de la anterior cerrada.
- **Referencia técnica:** `AsignacionVehiculoMotoristaResource`

### BO-06 · Asignar recursos desde Gestión Operativa

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Solicitud de transporte en revisión o pre-aprobada.
- **Pasos:**  
  1. Entrar a Gestión Operativa.  
  2. Abrir la solicitud.  
  3. Elegir vehículo y motorista.  
  4. Confirmar.
- **Resultado esperado:** La asignación se guarda y se refleja en la solicitud y en el historial.
- **Evidencia:** Captura de la asignación.
- **Referencia técnica:** `GestionOperativaSolicitudes`

### BO-07 · Asignar vales desde Gestión Operativa

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Solicitud de combustible aprobada. Contrato y serie activos.
- **Pasos:**  
  1. Entrar a Gestión Operativa.  
  2. Abrir la solicitud.  
  3. Elegir contrato, serie y cantidad de vales.  
  4. Confirmar.
- **Resultado esperado:** La solicitud pasa a Asignada con su rango de correlativos y el saldo del contrato se descuenta.
- **Evidencia:** Captura del rango y del saldo.
- **Referencia técnica:** `GestionOperativaSolicitudes`

### BO-08 · Asignar carga por lote

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Lote de combustible configurado con solicitudes aprobadas.
- **Pasos:**  
  1. Entrar a Asignación de Combustible por Lote.  
  2. Crear o abrir un lote.  
  3. Agregar solicitudes.  
  4. Completar el lote.
- **Resultado esperado:** Las solicitudes del lote pasan a Asignada y se notifica una sola vez a cada solicitante.
- **Evidencia:** Captura del lote y de las notificaciones.
- **Referencia técnica:** `AsignacionCombustibleLoteResource`

### BO-09 · Recepción y entrega de vehículo

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Media
- **Precondiciones:** Vehículo activo con asignación vigente.
- **Pasos:**  
  1. Entrar a Recepción/Entrega de Vehículo.  
  2. Registrar una entrega con kilometraje y accesorios.  
  3. Guardar.  
  4. Registrar la recepción posterior.
- **Resultado esperado:** Se guardan ambos registros con fecha, usuario y kilometraje; el último aparece en el detalle del vehículo.
- **Evidencia:** Captura de entrega y recepción.
- **Referencia técnica:** `RecepcionEntregaVehiculoResource`

### BO-10 · Planificación de flota

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Media
- **Precondiciones:** Vehículos y motoristas disponibles.
- **Pasos:**  
  1. Entrar a Planificación de Flota.  
  2. Asignar recursos a una fecha futura.  
  3. Guardar.
- **Resultado esperado:** La planificación se guarda y se refleja en el calendario.
- **Evidencia:** Captura de la planificación.
- **Referencia técnica:** `PlanificacionFlotaResource`

### BO-11 · Calendario de flota

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Media
- **Precondiciones:** Solicitudes programadas y planificación de flota.
- **Pasos:**  
  1. Entrar a Calendario de Flota.  
  2. Revisar la semana actual y la siguiente.  
  3. Abrir un evento.
- **Resultado esperado:** Los eventos aparecen en la fecha correcta y el detalle coincide con la solicitud.
- **Evidencia:** Captura del calendario.
- **Referencia técnica:** `CalendarioFlota`

### BO-12 · Registrar una incidencia

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Media
- **Precondiciones:** Vehículo o solicitud existente.
- **Pasos:**  
  1. Entrar a Incidencias.  
  2. Crear una incidencia.  
  3. Elegir tipo, severidad, vehículo y descripción.  
  4. Guardar.
- **Resultado esperado:** La incidencia se crea en estado abierto y aparece en el listado.
- **Evidencia:** Captura de la incidencia.
- **Referencia técnica:** `IncidenciaResource`

### BO-13 · Cerrar una incidencia

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Media
- **Precondiciones:** Incidencia abierta (BO-12).
- **Pasos:**  
  1. Abrir la incidencia.  
  2. Cambiar el estado a cerrada.  
  3. Escribir la resolución y guardar.
- **Resultado esperado:** La incidencia queda cerrada con fecha y responsable.
- **Evidencia:** Captura del cierre.
- **Referencia técnica:** `IncidenciaService`

### BO-14 · Panel de liquidaciones

- **Sistema:** Backoffice
- **Rol:** liquidador
- **Severidad:** Alta
- **Precondiciones:** Solicitudes de combustible y mantenimiento en Completada.
- **Pasos:**  
  1. Entrar a Listado de Solicitudes (menú Listado de Solicitudes).  
  2. Revisar el listado y los filtros (tipo y estado).  
  3. Abrir una solicitud en estado Completada.
- **Resultado esperado:** Se ven las solicitudes de combustible y mantenimiento pendientes de liquidar, con sus montos y comprobantes.
- **Evidencia:** Captura del panel.
- **Referencia técnica:** `PanelLiquidaciones`

### BO-15 · Liquidar combustible desde el panel

- **Sistema:** Backoffice
- **Rol:** liquidador
- **Severidad:** Alta
- **Precondiciones:** Solicitud de combustible completada.
- **Pasos:**  
  1. Abrir la solicitud completada.  
  2. Presionar Liquidar.  
  3. Revisar comprobantes y montos.  
  4. Confirmar la liquidación.
- **Resultado esperado:** La solicitud pasa a Liquidada y se crea el registro con usuario y fecha.
- **Evidencia:** Captura de la liquidación.
- **Referencia técnica:** `PanelLiquidaciones::abrirModalLiquidar (tipo combustible) / LiquidacionCombustibleResource`

### BO-16 · Liquidar mantenimiento desde el panel

- **Sistema:** Backoffice
- **Rol:** liquidador
- **Severidad:** Alta
- **Precondiciones:** Solicitud de mantenimiento completada.
- **Pasos:**  
  1. Abrir la solicitud completada.  
  2. Presionar Liquidar.  
  3. Revisar montos y confirmar.
- **Resultado esperado:** La solicitud pasa a Liquidada y se registra la liquidación con usuario y fecha.
- **Evidencia:** Captura de la liquidación.
- **Referencia técnica:** `PanelLiquidaciones::abrirModalLiquidar (tipo mantenimiento)`

### BO-17 · Reporte de solicitudes de transporte

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Alta
- **Precondiciones:** Solicitudes de transporte en varios estados y fechas.
- **Pasos:**  
  1. Entrar a Reportes.  
  2. Abrir Solicitudes de Transporte.  
  3. Aplicar filtros de fecha y generar el PDF.
- **Resultado esperado:** El PDF incluye el encabezado institucional, los filtros aplicados y las filas correctas.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `ReporteSolicitudesTransporte`

### BO-18 · Reporte de solicitudes de combustible

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Alta
- **Precondiciones:** Solicitudes de combustible con vales asignados.
- **Pasos:**  
  1. Abrir el reporte de Combustible.  
  2. Aplicar filtros.  
  3. Generar el PDF.
- **Resultado esperado:** El PDF muestra vales, montos y totales correctos.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `ReporteSolicitudesCombustible`

### BO-19 · Reporte de solicitudes de mantenimiento

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Alta
- **Precondiciones:** Solicitudes de mantenimiento en varios estados.
- **Pasos:**  
  1. Abrir el reporte de Mantenimiento.  
  2. Aplicar filtros.  
  3. Generar el PDF.
- **Resultado esperado:** El PDF muestra las solicitudes filtradas con sus datos y costos.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `ReporteSolicitudesMantenimiento`

### BO-20 · Reporte de plan diario

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Media
- **Precondiciones:** Viajes programados para una fecha.
- **Pasos:**  
  1. Abrir el reporte Plan Diario.  
  2. Elegir la fecha.  
  3. Generar el PDF.
- **Resultado esperado:** El PDF lista los viajes del día con vehículo, motorista y destino.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `ReportePlanDiario`

### BO-21 · Reporte de flota vehicular

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Media
- **Precondiciones:** Vehículos cargados.
- **Pasos:**  
  1. Abrir el reporte de Flota Vehicular.  
  2. Generar el PDF.
- **Resultado esperado:** El PDF muestra el inventario de vehículos con sus datos principales.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `ReporteFlotaVehicular`

### BO-22 · Reporte de registro de vehículos

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Media
- **Precondiciones:** Vehículos cargados.
- **Pasos:**  
  1. Abrir el reporte Registro de Vehículos.  
  2. Aplicar filtros.  
  3. Generar el PDF.
- **Resultado esperado:** El PDF muestra los vehículos filtrados con sus datos.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `ReporteRegistroVehiculos`

### BO-23 · Reporte general de servicios

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Media
- **Precondiciones:** Solicitudes de los 3 tipos en el período.
- **Pasos:**  
  1. Abrir el reporte General de Servicios.  
  2. Elegir el período.  
  3. Generar el PDF.
- **Resultado esperado:** El PDF consolida los servicios del período con totales correctos.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `ReporteGeneralServicios`

### BO-24 · Reporte de control mensual de combustible

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Media
- **Precondiciones:** Consumos de combustible del mes.
- **Pasos:**  
  1. Abrir el reporte Control Mensual.  
  2. Elegir el mes.  
  3. Generar el PDF.
- **Resultado esperado:** El PDF muestra consumos y montos del mes seleccionado.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `ReporteControlMensualCombustible`

### BO-25 · Reporte de distribución de cargas

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Media
- **Precondiciones:** Cargas y vales asignados.
- **Pasos:**  
  1. Abrir el reporte Distribución de Cargas.  
  2. Aplicar filtros.  
  3. Generar el PDF.
- **Resultado esperado:** El PDF muestra la distribución de cargas por unidad y período.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `ReporteDistribucionCargasCombustible`

### BO-26 · Reporte de misión oficial

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Media
- **Precondiciones:** Solicitudes de transporte aprobadas.
- **Pasos:**  
  1. Abrir el reporte Misión Oficial.  
  2. Aplicar filtros.  
  3. Generar el PDF.
- **Resultado esperado:** El PDF se genera con formato institucional y los datos de las solicitudes.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `ReporteMisionOficial`

### BO-27 · Reporte de orden de trabajo

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Media
- **Precondiciones:** Solicitudes de mantenimiento aprobadas.
- **Pasos:**  
  1. Abrir el reporte Orden de Trabajo.  
  2. Aplicar filtros.  
  3. Generar el PDF.
- **Resultado esperado:** El PDF se genera con los datos del vehículo, taller y trabajo.
- **Evidencia:** PDF descargado.
- **Referencia técnica:** `ReporteOrdenTrabajo`

### BO-28 · Gestión de catálogos

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Media
- **Precondiciones:** Sesión de administrador.
- **Pasos:**  
  1. Crear un vehículo nuevo.  
  2. Crear un motorista nuevo.  
  3. Crear un proveedor nuevo.  
  4. Crear un contrato y una serie de vales.  
  5. Editarlos y desactivarlos.
- **Resultado esperado:** Los registros se crean, aparecen en los listados, se pueden editar y desactivar sin errores.
- **Evidencia:** Captura de cada registro.
- **Referencia técnica:** `Recursos de catálogos`

### BO-29 · Gestión de usuarios y roles

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Alta
- **Precondiciones:** Sesión de administrador.
- **Pasos:**  
  1. Crear un usuario de prueba.  
  2. Asignarle el rol operativo.  
  3. Cambiarle la contraseña.  
  4. Iniciar sesión con él.  
  5. Desactivarlo.
- **Resultado esperado:** El usuario se crea, entra con el rol asignado y al desactivarlo ya no puede ingresar.
- **Evidencia:** Captura del usuario y del intento de acceso.
- **Referencia técnica:** `UserResource / RoleResource`

## NOT – Notificaciones

### NOT-01 · Notificación in-app al aprobar una solicitud

- **Sistema:** API
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Solicitud pendiente y jefe disponible.
- **Pasos:**  
  1. Aprobar la solicitud desde jefatura.  
  2. Entrar como solicitante.  
  3. Revisar la campana de notificaciones.
- **Resultado esperado:** El solicitante recibe una notificación con el código de la solicitud y su nuevo estado.
- **Evidencia:** Captura de la notificación.
- **Referencia técnica:** `GET /api/me/notificaciones`

### NOT-02 · Notificación in-app a jefatura al pre-aprobar

- **Sistema:** API
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud pendiente.
- **Pasos:**  
  1. Pre-aprobar la solicitud.  
  2. Entrar como jefe.  
  3. Revisar las notificaciones.
- **Resultado esperado:** Jefatura recibe la notificación de que hay una solicitud por aprobar.
- **Evidencia:** Captura de la notificación.
- **Referencia técnica:** `NotificarJefaturaInApp`

### NOT-03 · Notificación al motorista por viaje asignado

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** Solicitud aprobada con motorista asignado.
- **Pasos:**  
  1. Aprobar la solicitud.  
  2. Entrar a la app del motorista.  
  3. Revisar las notificaciones.
- **Resultado esperado:** El motorista recibe la notificación de viaje asignado. Si la solicitud se programa, recibe viaje programado (no asignado).
- **Evidencia:** Captura de la notificación.
- **Referencia técnica:** `NotificarMotoristaInApp`

### NOT-04 · Marcar una notificación como leída

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Media
- **Precondiciones:** Notificación sin leer.
- **Pasos:**  
  1. Abrir la notificación.  
  2. Presionar Marcar como leída.
- **Resultado esperado:** La notificación deja de aparecer como no leída y el contador disminuye.
- **Evidencia:** Captura del antes y después.
- **Referencia técnica:** `PUT /api/motoristas/me/notificaciones/{notification}/leer`

### NOT-05 · Marcar todas las notificaciones como leídas

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Media
- **Precondiciones:** Varias notificaciones sin leer.
- **Pasos:**  
  1. Entrar a Notificaciones.  
  2. Presionar Marcar todas como leídas.
- **Resultado esperado:** Todas quedan como leídas y el contador queda en cero.
- **Evidencia:** Captura del listado.
- **Referencia técnica:** `PUT /api/motoristas/me/notificaciones/marcar-todas`

### NOT-06 · Suscripción push de un usuario

- **Sistema:** Backoffice
- **Rol:** jefe
- **Severidad:** Media
- **Precondiciones:** Navegador con permiso de notificaciones.
- **Pasos:**  
  1. Entrar al panel o frontend de jefatura.  
  2. Aceptar el permiso de notificaciones.  
  3. Verificar que se registra la suscripción.
- **Resultado esperado:** La suscripción queda guardada asociada al usuario. La clave pública VAPID se obtiene sin error.
- **Evidencia:** Captura del permiso y de la respuesta de suscripción.
- **Referencia técnica:** `POST /api/me/push-subscribe`

### NOT-07 · Suscripción push de un motorista

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Media
- **Precondiciones:** Sesión de motorista y navegador con permiso.
- **Pasos:**  
  1. Entrar a la app.  
  2. Aceptar el permiso de notificaciones.  
  3. Verificar la suscripción.
- **Resultado esperado:** La suscripción queda asociada al motorista.
- **Evidencia:** Captura de la respuesta.
- **Referencia técnica:** `POST /api/motoristas/me/push-subscribe`

### NOT-08 · Recibir una notificación push real

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** Suscripción push activa (NOT-07). Navegador cerrado o en segundo plano.
- **Pasos:**  
  1. Asignar un viaje al motorista.  
  2. Esperar la notificación del navegador.  
  3. Abrirla.
- **Resultado esperado:** Llega la notificación push con el texto del viaje y abre la pantalla correspondiente.
- **Evidencia:** Captura de la notificación del sistema.
- **Referencia técnica:** `Web Push VAPID`

### NOT-09 · Correo de aprobación y rechazo

- **Sistema:** API
- **Rol:** solicitante
- **Severidad:** Media
- **Precondiciones:** Correo configurado en el ambiente (Mailtrap o similar).
- **Pasos:**  
  1. Aprobar una solicitud.  
  2. Revisar el buzón del solicitante.  
  3. Rechazar otra solicitud.  
  4. Revisar el buzón.
- **Resultado esperado:** Llegan ambos correos con el código, estado y motivo del rechazo.
- **Evidencia:** Captura de los correos.
- **Referencia técnica:** `NotificacionEventMail`

## INT – Interacción

### INT-01 · El código de la solicitud es el mismo en todos los sistemas

- **Sistema:** Solicitudes / Jefatura
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Solicitud creada en el frontend de Solicitudes y enviada.
- **Pasos:**  
  1. Anotar el código generado en Solicitudes.  
  2. Buscar la solicitud en Pendientes de Jefatura.  
  3. Buscar la solicitud en la Bandeja del Backoffice.
- **Resultado esperado:** El mismo código aparece en los tres lugares, con el mismo estado y los mismos datos.
- **Evidencia:** Captura de los tres listados con el código visible.
- **Referencia técnica:** `Trazabilidad por código`

### INT-02 · La aprobación de Jefatura se refleja en los demás sistemas

- **Sistema:** Jefatura / Backoffice / Solicitudes
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud pre-aprobada.
- **Pasos:**  
  1. Aprobar desde Jefatura.  
  2. Revisar la solicitud en Backoffice.  
  3. Revisar la solicitud en Solicitudes.
- **Resultado esperado:** Los tres sistemas muestran el estado Aprobada sin necesidad de reiniciar sesión.
- **Evidencia:** Captura de los tres estados.
- **Referencia técnica:** `Cambio de estado compartido`

### INT-03 · La asignación del Backoffice llega a la app del motorista

- **Sistema:** Backoffice / App Motoristas
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** Solicitud aprobada sin motorista.
- **Pasos:**  
  1. Asignar vehículo y motorista desde el Backoffice.  
  2. Entrar a la app con el motorista asignado.  
  3. Revisar Mis viajes.
- **Resultado esperado:** El viaje aparece en la app del motorista con el vehículo y la ruta correctos.
- **Evidencia:** Captura de la asignación y de la app.
- **Referencia técnica:** `Asignación + me/viajes`

### INT-04 · El inicio del viaje en la app se ve en los tres sistemas

- **Sistema:** App Motoristas / Backoffice / Jefatura
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** Viaje asignado.
- **Pasos:**  
  1. Iniciar el viaje desde la app.  
  2. Revisar el estado en Backoffice.  
  3. Revisar el estado en Jefatura.
- **Resultado esperado:** Los tres muestran En ejecución y la hora de inicio coincide.
- **Evidencia:** Captura de los tres estados.
- **Referencia técnica:** `MotoristaViajeController::iniciar`

### INT-05 · La finalización del viaje se ve en los tres sistemas

- **Sistema:** App Motoristas / Backoffice / Jefatura
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** Viaje en ejecución.
- **Pasos:**  
  1. Finalizar el viaje desde la app.  
  2. Revisar el estado en Backoffice.  
  3. Revisar el estado en Jefatura.  
  4. Verificar la disponibilidad del vehículo y del motorista.
- **Resultado esperado:** Los tres muestran Completada y los recursos vuelven a estar disponibles.
- **Evidencia:** Captura de los estados y de la disponibilidad.
- **Referencia técnica:** `MotoristaViajeController::finalizar`

### INT-06 · El PDF de jefatura coincide con lo creado en Solicitudes

- **Sistema:** Solicitudes / Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Solicitud creada en el frontend y aprobada con recursos.
- **Pasos:**  
  1. Descargar el documento oficial desde Jefatura.  
  2. Comparar con los datos de la solicitud en Solicitudes.
- **Resultado esperado:** Código, unidad, motivo, ruta, fechas, vehículo y motorista coinciden exactamente.
- **Evidencia:** PDF y captura de la solicitud.
- **Referencia técnica:** `documento-oficial`

### INT-07 · El reporte del panel incluye la solicitud creada en el frontend

- **Sistema:** Solicitudes / Backoffice
- **Rol:** admin
- **Severidad:** Alta
- **Precondiciones:** Solicitud creada por el frontend en el período del reporte.
- **Pasos:**  
  1. Generar el reporte de solicitudes de transporte.  
  2. Buscar el código de la solicitud.
- **Resultado esperado:** La solicitud aparece en el reporte con los datos correctos.
- **Evidencia:** PDF y captura de la solicitud.
- **Referencia técnica:** `ReporteSolicitudesTransporte`

### INT-08 · La notificación llega al rol correcto en cada salto

- **Sistema:** Solicitudes / Jefatura / App Motoristas
- **Rol:** todos
- **Severidad:** Alta
- **Precondiciones:** Solicitud nueva.
- **Pasos:**  
  1. Enviar la solicitud.  
  2. Verificar la notificación de jefatura.  
  3. Pre-aprobar.  
  4. Verificar la notificación del solicitante.  
  5. Asignar motorista.  
  6. Verificar la notificación del motorista.
- **Resultado esperado:** Cada notificación llega solo al rol que corresponde y con el código correcto.
- **Evidencia:** Captura de las tres notificaciones.
- **Referencia técnica:** `Listeners de notificación`

### INT-09 · Un cambio en el panel se ve al recargar el frontend

- **Sistema:** Backoffice / Solicitudes
- **Rol:** operativo
- **Severidad:** Media
- **Precondiciones:** Solicitud abierta en el frontend.
- **Pasos:**  
  1. Cambiar el estado desde el panel.  
  2. Recargar el frontend de Solicitudes.
- **Resultado esperado:** El frontend muestra el nuevo estado sin errores ni datos en caché.
- **Evidencia:** Captura del antes y después.
- **Referencia técnica:** `Consistencia de datos`

### INT-10 · Permisos cruzados por rol

- **Sistema:** Todos
- **Rol:** todos
- **Severidad:** Alta
- **Precondiciones:** Usuarios con roles solicitante, jefe, operativo y motorista.
- **Pasos:**  
  1. Entrar como solicitante y verificar que no accede a tareas de jefe ni de operativo.  
  2. Entrar como motorista y verificar que solo ve sus viajes.  
  3. Entrar como operativo y verificar que no aprueba decisiones finales.
- **Resultado esperado:** Cada rol ve y ejecuta solo lo que le corresponde; las acciones no permitidas se bloquean.
- **Evidencia:** Captura de cada restricción.
- **Referencia técnica:** `Middlewares role:`

### INT-11 · La cancelación en el frontend se refleja en todos

- **Sistema:** Solicitudes / Jefatura / Backoffice
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Solicitud en Borrador o Pendiente.
- **Pasos:**  
  1. Cancelar desde Solicitudes.  
  2. Revisar Pendientes de Jefatura.  
  3. Revisar la Bandeja del Backoffice.
- **Resultado esperado:** La solicitud desaparece de pendientes y aparece como Cancelada en los tres sistemas.
- **Evidencia:** Captura de los tres estados.
- **Referencia técnica:** `cancelar`

### INT-12 · Los datos de vehículo y motorista coinciden entre catálogo y ficha

- **Sistema:** Solicitudes / Backoffice
- **Rol:** solicitante
- **Severidad:** Media
- **Precondiciones:** Vehículo y motorista con datos completos.
- **Pasos:**  
  1. Revisar el vehículo en el catálogo del frontend.  
  2. Revisar la ficha del vehículo en el panel.  
  3. Repetir con un motorista.
- **Resultado esperado:** Placa, marca, modelo, motorista asignado y datos del motorista coinciden en ambos lados.
- **Evidencia:** Captura de ambos lados.
- **Referencia técnica:** `GET /api/catalogos/vehiculos`

## LDAP – Autenticación institucional

> Estos casos se ejecutan con `LDAP_ENABLED=true` el 2 y 3 de enero, después de cargar los datos reales y antes del arranque del 4 de enero.

### LDAP-01 · Ingreso al panel con usuario de dominio válido

- **Sistema:** Backoffice
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** `LDAP_ENABLED=true`. Usuario de dominio existente y con rol jefe u operativo ya asignado en el sistema. Panel disponible en `/admin`.
- **Pasos:**  
  1. Abrir `/admin`.  
  2. Ingresar el usuario de dominio (ej. `jperez`; si la persona escribe `ASAMBLEA\jperez` o `jperez@asamblea.gob.sv`, el sistema también lo normaliza automáticamente) y su contraseña del directorio activo.  
  3. Presionar **Iniciar Sesión**.
- **Resultado esperado:** Ingresa al panel con el rol asignado y ve las opciones que le corresponden.
- **Evidencia:** Captura del Dashboard y del menú lateral.
- **Referencia técnica:** `app/Filament/Pages/Auth/Login.php::authenticate` + `LdapAuthenticator`

### LDAP-02 · Contraseña de dominio incorrecta en el panel (negativo)

- **Sistema:** Backoffice
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** `LDAP_ENABLED=true`. Usuario de dominio existente con rol asignado.
- **Pasos:**  
  1. Abrir `/admin`.  
  2. Ingresar el usuario de dominio con una contraseña incorrecta.  
  3. Presionar Entrar.
- **Resultado esperado:** Muestra un mensaje de credenciales inválidas y no crea la sesión. El log registra `LDAP credenciales invalidas`.
- **Evidencia:** Captura del mensaje y línea del log.
- **Referencia técnica:** `LdapAuthenticator::authenticate` (BindException)

### LDAP-03 · Primer ingreso de un usuario de dominio nuevo (auto-registro)

- **Sistema:** API
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** `LDAP_ENABLED=true`. Usuario de dominio que no existe en la tabla `users`. Frontend de Solicitudes apuntando a la API.
- **Pasos:**  
  1. Iniciar sesión en el frontend de Solicitudes con el usuario de dominio.  
  2. Revisar la respuesta de `POST /api/auth/login`.  
  3. Buscar el usuario en el panel (Usuarios).
- **Resultado esperado:** Se crea el usuario con rol `solicitante`, `activo=true` y `unidad=null`. El login devuelve token. Queda pendiente asignar la unidad.
- **Evidencia:** Captura del login y de la ficha del usuario creado.
- **Referencia técnica:** `TokenAuthController::attemptLdapAndCreateUser`

### LDAP-04 · Asignación de rol y unidad a un usuario auto-creado

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Alta
- **Precondiciones:** LDAP-03 ejecutado: usuario de dominio creado como solicitante y sin unidad.
- **Pasos:**  
  1. Entrar al panel como `admin`.  
  2. Abrir Usuarios y editar el usuario creado por LDAP.  
  3. Asignar el rol correcto (jefe, operativo, liquidador o ti) y la unidad solicitante.  
  4. Guardar y cerrar sesión.  
  5. Volver a entrar con ese usuario en el frontend o panel que corresponda.
- **Resultado esperado:** El usuario conserva su contraseña de dominio, recibe el nuevo rol y unidad, y accede a las pantallas del rol.
- **Evidencia:** Capturas de la ficha del usuario y del menú resultante.
- **Referencia técnica:** `UserResource` + `User::canAccessPanel`

### LDAP-05 · Login de motorista con LDAP encendido (regresión)

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** `LDAP_ENABLED=true`. Motorista con cuenta activada (MOT-01) y PIN propio.
- **Pasos:**  
  1. Abrir la app de Motoristas.  
  2. Ingresar el teléfono sin guiones como usuario y el PIN.  
  3. Presionar Entrar.
- **Resultado esperado:** El motorista entra con su PIN local, sin pasar por LDAP. Si falla, es un bloqueo de arranque para el 4 de enero.
- **Evidencia:** Captura del inicio de sesión y del viaje asignado.
- **Referencia técnica:** `TokenAuthController::login` (rama local motorista)

### LDAP-06 · Contingencia con LDAP caído

- **Sistema:** Todos
- **Rol:** todos
- **Severidad:** Alta
- **Precondiciones:** `LDAP_ENABLED=true`. Simular la caída del AD en un ambiente de pruebas (host o puerto incorrecto, o servicio detenido).
- **Pasos:**  
  1. Intentar entrar al panel con un usuario de dominio.  
  2. Intentar entrar al frontend de Solicitudes con un usuario de dominio.  
  3. Intentar entrar a la app de Motoristas con teléfono y PIN.  
  4. Entrar al panel con `admin` y su contraseña local.
- **Resultado esperado:** Panel y frontends rechazan el login de dominio con error controlado (no 500). La app de Motoristas sigue funcionando. `admin` entra como contingencia.
- **Evidencia:** Capturas de los cuatro intentos y del log.
- **Referencia técnica:** `LdapAuthenticator` + `TokenAuthController`

## F0 – Smoke de arranque

> Esta sección se ejecuta el 3 de enero sobre la base limpia con datos reales, no sobre los datos de prueba de diciembre. Es la última validación antes del arranque del 4 de enero.

### F0-01 · Login del administrador local

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Alta
- **Precondiciones:** Servidor de producción con `LDAP_ENABLED=true`. Contraseña de `admin` cambiada antes del cutover.
- **Pasos:**  
  1. Abrir `/admin`.  
  2. Ingresar `admin` y la contraseña local definida para producción.  
  3. Presionar Entrar.
- **Resultado esperado:** Ingresa al Dashboard. Es la llave de contingencia si LDAP falla.
- **Evidencia:** Captura del Dashboard.
- **Referencia técnica:** `GET /admin`

### F0-02 · Login de un usuario de dominio en el panel

- **Sistema:** Backoffice
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** Usuario de dominio con rol jefe u operativo asignado en el sistema.
- **Pasos:**  
  1. Abrir `/admin`.  
  2. Ingresar el usuario de dominio y su contraseña del AD.  
  3. Presionar Entrar.
- **Resultado esperado:** Ingresa al panel con su rol y ve las opciones correspondientes.
- **Evidencia:** Captura del menú lateral.
- **Referencia técnica:** `GET /admin`

### F0-03 · Login del solicitante en el frontend

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Usuario de dominio con rol solicitante y unidad asignada. Frontend apuntando a la API de producción.
- **Pasos:**  
  1. Abrir el frontend de Solicitudes.  
  2. Ingresar el usuario de dominio y su contraseña del AD.  
  3. Verificar que cargue la pantalla principal.
- **Resultado esperado:** Obtiene token válido y la unidad aparece correctamente. Puede abrir el formulario de nueva solicitud.
- **Evidencia:** Captura de la pantalla principal y del formulario.
- **Referencia técnica:** `POST /api/auth/login`

### F0-04 · Login del motorista en la app

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** Motorista con teléfono real cargado y PIN definido.
- **Pasos:**  
  1. Abrir la app de Motoristas.  
  2. Ingresar el teléfono real sin guiones y el PIN.  
  3. Presionar Entrar.
- **Resultado esperado:** Ingresa y ve el viaje asignado o la pantalla de espera. No usa LDAP.
- **Evidencia:** Captura del inicio de sesión.
- **Referencia técnica:** `POST /api/auth/login` (rama local motorista)

### F0-05 · Crear una solicitud de transporte real

- **Sistema:** Solicitudes
- **Rol:** solicitante
- **Severidad:** Alta
- **Precondiciones:** Catálogos cargados. Unidad con permiso para solicitar transporte. Usuario de dominio con rol solicitante.
- **Pasos:**  
  1. Abrir el formulario de nueva solicitud de transporte.  
  2. Completar motivo, origen, destino, fechas, cantidad de personas y encargado con datos reales.  
  3. Enviar la solicitud.
- **Resultado esperado:** Se genera el código de solicitud y queda en estado Pendiente. Se ve en Jefatura y en el panel.
- **Evidencia:** Captura del código generado y del listado.
- **Referencia técnica:** `POST /api/solicitudes-transporte`

### F0-06 · Aprobar la solicitud desde Jefatura

- **Sistema:** Jefatura
- **Rol:** jefe
- **Severidad:** Alta
- **Precondiciones:** F0-05 ejecutado: solicitud en estado Pendiente.
- **Pasos:**  
  1. Abrir el módulo de Aprobaciones de Jefatura.  
  2. Abrir la solicitud creada en F0-05.  
  3. Aprobar y confirmar.
- **Resultado esperado:** La solicitud queda aprobada y el cambio se refleja en Solicitudes y en el panel. Se genera la notificación.
- **Evidencia:** Captura del estado aprobado en los tres sistemas.
- **Referencia técnica:** `POST /api/solicitudes-transporte/{solicitud:codigo}/aprobar`

### F0-07 · Asignar vehículo, motorista y vales

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** F0-06 ejecutado. Vehículo y motorista reales activos. Contrato y serie de vales vigentes.
- **Pasos:**  
  1. Abrir la Bandeja Operativa.  
  2. Seleccionar la solicitud aprobada.  
  3. Asignar vehículo, motorista y vales.  
  4. Confirmar la asignación.
- **Resultado esperado:** La asignación queda guardada. El vale toma el correlativo real de la serie y descuenta el saldo del contrato. El viaje aparece en la app del motorista.
- **Evidencia:** Captura de la asignación y del vale generado.
- **Referencia técnica:** Bandeja Operativa / asignación de recursos

### F0-08 · Iniciar el viaje en la app

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** F0-07 ejecutado: viaje asignado al motorista.
- **Pasos:**  
  1. Abrir el viaje asignado en la app.  
  2. Presionar Iniciar viaje.  
  3. Confirmar la acción.
- **Resultado esperado:** El viaje queda En curso y el estado se ve en el panel y en Jefatura.
- **Evidencia:** Captura del estado en la app y en el panel.
- **Referencia técnica:** `POST /api/motoristas/me/viajes/{solicitud}/iniciar`

### F0-09 · Finalizar el viaje en la app

- **Sistema:** App Motoristas
- **Rol:** motorista
- **Severidad:** Alta
- **Precondiciones:** F0-08 ejecutado: viaje En curso.
- **Pasos:**  
  1. Abrir el viaje en curso.  
  2. Presionar Finalizar viaje.  
  3. Confirmar la acción.
- **Resultado esperado:** El viaje queda Finalizado y la solicitud se cierra. El cambio se refleja en los tres sistemas.
- **Evidencia:** Captura del estado final y del listado.
- **Referencia técnica:** `POST /api/motoristas/me/viajes/{solicitud}/finalizar`

### F0-10 · Verificar correlativo y saldo del vale emitido

- **Sistema:** Backoffice
- **Rol:** operativo
- **Severidad:** Alta
- **Precondiciones:** F0-07 generó al menos un vale. Conocer el último correlativo real de la serie y el saldo previo del contrato.
- **Pasos:**  
  1. Abrir el vale generado en F0-07.  
  2. Comparar el correlativo con el último correlativo real de la serie.  
  3. Consultar el saldo del contrato asociado.
- **Resultado esperado:** El correlativo es consecutivo, sin saltos. El saldo del contrato es igual al saldo previo menos el monto del vale.
- **Evidencia:** Captura del vale y del saldo del contrato.
- **Referencia técnica:** `SerieCargas` / `ContratoCombustible`

### F0-11 · Generar un reporte operativo

- **Sistema:** Backoffice
- **Rol:** admin
- **Severidad:** Media
- **Precondiciones:** F0-05 a F0-10 ejecutados: existen solicitudes, viajes y vales del día.
- **Pasos:**  
  1. Abrir el módulo de Reportes.  
  2. Seleccionar un reporte operativo y el rango del día.  
  3. Generar y descargar.
- **Resultado esperado:** El reporte incluye las solicitudes, viajes y vales creados en el smoke test, y descarga sin error.
- **Evidencia:** Archivo descargado y captura del listado.
- **Referencia técnica:** Reportes del panel

### F0-12 · Registrar una liquidación

- **Sistema:** Backoffice
- **Rol:** liquidador
- **Severidad:** Alta
- **Precondiciones:** F0-09 ejecutado: viaje finalizado. Usuario liquidador creado y activo.
- **Pasos:**  
  1. Entrar al panel con el usuario liquidador.  
  2. Abrir `PanelLiquidaciones`.  
  3. Crear la liquidación del viaje finalizado.  
  4. Guardar.
- **Resultado esperado:** La liquidación queda asociada al viaje y visible en el listado.
- **Evidencia:** Captura de la liquidación guardada.
- **Referencia técnica:** `PanelLiquidaciones`

## Datos de prueba

### Usuarios

| Usuario | Contraseña | Rol | Nota |
|---|---|---|---|
| admin | admin123 | super_admin | Acceso total al panel. |
| jefe.transporte | boss123 | jefe | Aprueba, decide y descarga documentos de jefatura. |
| julian.alvarez | solicitante123 | solicitante | Crea y envía solicitudes desde el frontend. |
| operativo | operativo123 | operativo | Bandeja, revisión y asignación de recursos. |
| (crear) | (definir) | liquidador | El seeder no crea usuario liquidador: crearlo antes de BO-14 a BO-16. |
| (crear) | (definir) | ti | El seeder no crea usuario ti: crearlo para ACC-06. |

> En diciembre estas credenciales se usan con `LDAP_ENABLED=false`. En enero, con `LDAP_ENABLED=true`, jefes, operativos y solicitantes usan su usuario y contraseña de dominio; `admin` y los motoristas mantienen credenciales locales. Ver **Credenciales por fase** al inicio del documento.

### Motoristas

| Expediente | Nombre | Teléfono (usuario) |
|---|---|---|
| 3500 | ALFREDO LOPEZ LOPEZ | 7700-0001 |
| 8766 | ANGEL ORLANDO ZAPATA RAMIREZ | 7700-0002 |
| 7870 | BRANDON ADONAY GOMEZ RODAS | 7700-0003 |
| 187 | CARLOS ERNESTO VILLACORTA PANAMEÑO | 7700-0004 |
| 8762 | CARLOS ROBERTO ROSALES PEREZ | 7700-0005 |
| 1187 | JAIME EDGARDO CARRANZA DIMAS | 7700-0006 |
| 481 | JORGE HUMBERTO INTERIANO AGUILAR | 7700-0007 |
| 7655 | JOSE ANTONIO BATRES JAIMES | 7700-0008 |
| 209 | LUIS ANTONIO RECINOS MONGE | 7700-0009 |
| 1544 | LUIS OSMIN TAMACAS HUEZO | 7700-0010 |
| 6952 | MARVIN ISAAC SOLIS BENAVIDES | 7700-0011 |
| 880 | MIGUEL ANGEL MENJIVAR | 7700-0012 |
| 7764 | NEFTALY AMILCAR RAMIREZ ORELLANA | 7700-0013 |
| 2793 | NELSON EDGARDO COLORADO | 7700-0014 |
| 4344 | OSCAR ERNESTO TOBAR ARGUETA | 7700-0015 |
| 8767 | OSCAR RENE RIVERA REYES | 7700-0016 |
| 4369 | RICARDO HERRERA MERCADO | 7700-0017 |
| 7156 | ROBERTO ALEXANDER RIVERA VILLEDA | 7700-0018 |
| 7158 | ROBERTO CARLOS SARAVIA | 7700-0019 |
| 4699 | RUBEN ALCIDES POSADA LEMUS | 7700-0020 |
| 5589 | TOMAS VARELA ALFARO | 7700-0021 |
| 8014 | VICTOR EMILIO ALVAREZ COLINDRES | 7700-0022 |

### Contratos y series

| Contrato | Número | Tipo | Monto | Vigente hasta |
|---|---|---|---|---|
| 102 | 13/2025-ID102 | Combustible – tarjetas electrónicas | 110,005.00 | 31/12/2027 |
| 106 | 13/2025-ID106 | Combustible – segundo suministro | 69,995.00 | 31/12/2027 |
| 107 | 17/2026 | Mantenimiento preventivo y correctivo | 209,000.00 | 31/12/2027 |

| Serie | Nombre | Contrato | Correlativos | Valor | Vigente hasta |
|---|---|---|---|---|---|
| 44 | Tarjetas electrónicas 2025 | 102 | 1 – 110,005 | $1.00 | 31/12/2027 |
| 45 | Segundo suministro de recargas | 106 | 1 – 69,995 | $1.00 | 31/12/2027 |

## Pruebas automáticas de respaldo

Ejecutar con `php artisan test --compact`.

| Archivo | Pruebas | Qué cubre | Casos manuales |
|---|---|---|---|
| tests/Feature/AuthSecurityAndLdapTest.php | 16 | Rate limiter por username, canAccessPanel (todos los roles sin bypass local), motorista con LDAP encendido, validación de teléfono en activarCuenta, 403/revocación/reactivación de inactivos, normalización LDAP sin doble bind, protección de reportes web y manuales internos. | ACC-04 a ACC-06, ACC-12, ACC-13, MOT-19, MOT-20, LDAP-01 a LDAP-05 |
| tests/Feature/SolicitudTransporteTest.php | 3 | Crear solicitud (ok y sin campos) y aprobar por jefe. | TRA-01, TRA-02, TRA-08 |
| tests/Feature/SolicitudCombustibleTest.php | 2 | Crear solicitud de combustible y validar campos. | COM-01, COM-03 |
| tests/Feature/SolicitudMantenimientoTest.php | 2 | Crear solicitud de mantenimiento y validar campos. | MAN-01, MAN-02 |
| tests/Feature/DocumentosJefaturaApiTest.php | 14 | PDFs de jefatura: permisos y estados permitidos/rechazados. | TRA-23 a TRA-25, COM-18, MAN-12, MAN-13, JEF-11 a JEF-15 |
| tests/Feature/NotificacionesInAppTest.php | 6 | Notificaciones al aprobar, pre-aprobar, listar y marcar leídas. | NOT-01 a NOT-05 |
| tests/Feature/ReasignacionTest.php | 5 | Solape de viajes, licencia vencida, notificación a motoristas y payload push. | TRA-15 a TRA-17, NOT-03 |
| tests/Feature/LoteCombustibleNotificacionTest.php | 4 | Lote completo, una sola notificación y un solo historial. | COM-05, COM-12 |
| tests/Feature/DisponibilidadTest.php | 1 | Rechazo de asignación con vehículo no disponible. | TRA-18 |
| tests/Feature/PushSubscriptionTest.php | 4 | Suscripción push de usuario y motorista, y baja. | NOT-06, NOT-07 |
| tests/Feature/DashboardTest.php | 2 | Resumen y solicitudes recientes del dashboard. | BO-01, JEF-10 |
| tests/Unit/RolesSeederTest.php | 2 | Rol admin con permisos completos e idempotencia del seeder. | ACC-06, BO-29 |
| tests/Unit/SistemaGruposPrioridadesTest.php | 0 | Archivo vacío: no contiene pruebas actualmente. | BO-04 |
| tests/Feature/ExampleTest.php | 1 | Prueba de ejemplo del esqueleto de Laravel (no cubre el sistema). | — |
| tests/Unit/ExampleTest.php | 1 | Prueba de ejemplo del esqueleto de Laravel (no cubre el sistema). | — |

## Criterio de aceptación

- Todos los casos de severidad Alta deben quedar en `OK` o con defecto corregido y revalidado.
- Los casos de severidad Media pueden quedar con defecto documentado y plan de corrección.
- La interacción entre sistemas (flujo INT) debe quedar 100% en `OK`.
- Los flujos LDAP y F0 deben quedar 100% en `OK` antes del 4 de enero; un fallo en LDAP-05 o F0-04 bloquea el arranque de la app de Motoristas.
- El smoke F0 se ejecuta sobre la base limpia con datos reales, no sobre los datos de prueba de diciembre.
- Guillermo firma la hoja **Resumen** al cerrar la capacitación.
