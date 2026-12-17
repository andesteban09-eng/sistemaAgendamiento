
<p align="center">
  <img src="public/img/logo-SIGAC.png" alt="SIGAC — Sistema de Agendamiento de Citas Médicas" width="360">
</p>

# SIGAC — Sistema Integral Web de Gestión, Automatización y Agendamiento de Citas

**Aplicación web y backend centralizado para la gestión administrativa, automatización de procesos y agendamiento de citas médicas, con integración mediante API REST para SIGAC Móvil.**

![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-Backend-777BB4?logo=php&logoColor=white)
![Oracle](https://img.shields.io/badge/Oracle-Database-F80000)
![Livewire](https://img.shields.io/badge/Livewire-Volt-FB70A9)
![Bootstrap 5](https://img.shields.io/badge/Bootstrap-5-7952B3?logo=bootstrap&logoColor=white)
![API REST](https://img.shields.io/badge/API-REST%20v1-087E98)
![Endpoints](https://img.shields.io/badge/Endpoints-37-087E98)
![Pruebas](https://img.shields.io/badge/Pruebas-1116%20aprobadas-22863A)
![Docker](https://img.shields.io/badge/Docker-Compose-2496ED?logo=docker&logoColor=white)
![Firebase](https://img.shields.io/badge/Firebase-Cloud%20Messaging-FFCA28)
![Estado](https://img.shields.io/badge/Estado-En%20desarrollo-087E98)

**Estado:** consolidación funcional de SIGAC Web y su API REST v1, integración con SIGAC Móvil, automatización operativa, notificaciones transaccionales y servicios contenerizados mediante Docker.

**Último hito de desarrollo — 17 de diciembre de 2026:** integración de 37 rutas REST, servicios de negocio compartidos, operaciones móviles para pacientes y profesionales, notificaciones persistentes, Firebase Cloud Messaging, recordatorios automáticos y consolidación de las ramas de desarrollo en `main`.

**Versión objetivo:** SIGAC 1.0 — diciembre de 2026. Todavía no corresponde a una versión liberada para producción.

**Origen:** proyecto formativo del Tecnólogo en Análisis y Desarrollo de Software (ADSO), SENA.

## Contenido

- [Descripción y alcance](#descripción-y-alcance)
- [Ecosistema SIGAC](#ecosistema-sigac)
- [Funcionalidades por rol](#funcionalidades-por-rol)
- [Autenticación y seguridad](#autenticación-y-seguridad)
- [API REST v1](#api-rest-v1)
- [Reglas del negocio](#reglas-del-negocio)
- [Arquitectura y organización](#arquitectura-y-organización)
- [Modelo de datos](#modelo-de-datos)
- [Tecnologías](#tecnologías)
- [Instalación local](#instalación-local)
- [Ejecución con Docker](#ejecución-con-docker)
- [Pruebas y calidad](#pruebas-y-calidad)
- [Estado y hoja de ruta](#estado-y-hoja-de-ruta)
- [Documentación y autoría](#documentación-y-autoría)

## Descripción y alcance

SIGAC busca reducir la fragmentación de los procesos administrativos de agendamiento mediante una plataforma que relaciona pacientes, profesionales de salud, servicios, sedes, agendas y citas.

El paciente puede consultar disponibilidades y gestionar sus reservas, mientras que los perfiles internos administran los recursos y las operaciones que les corresponden.

El sistema propone una alternativa a los procesos manuales y a la coordinación dispersa de solicitudes mediante:

- Un modelo relacional centralizado.
- Reglas de negocio explícitas.
- Validación y autorización del lado del servidor.
- Control de concurrencia sobre Oracle Database.
- Automatización de tareas operativas.
- Interfaces web adaptables.
- Una API REST versionada.
- Integración con un cliente móvil independiente.
- Notificaciones por correo electrónico y Firebase Cloud Messaging.

La aplicación web y la API comparten los mismos servicios de negocio, evitando replicar reglas críticas en el cliente móvil.

### Origen y contexto

El proyecto surgió de un ejercicio académico de investigación y diagnóstico en el contexto de Laboratorios Carvajal IPS S.A.S. Este antecedente constituye un caso de estudio, no una relación comercial, contractual o institucional vigente.

SIGAC es un proyecto independiente, adaptable a diferentes organizaciones que gestionen citas. No representa a dicha IPS, no es su producto oficial ni se desarrolla actualmente por encargo de una institución prestadora de salud.

El alcance actual es administrativo y operativo. No sustituye una historia clínica electrónica, un sistema de resultados diagnósticos, un ERP ni una plataforma contable.

La API REST v1 permite actualmente operaciones de autenticación, perfiles, consulta de servicios, disponibilidad, agendamiento, gestión de citas, agendas profesionales y notificaciones para el cliente móvil.

Las integraciones comerciales externas, la arquitectura multiinquilino y otros módulos empresariales permanecen como posibilidades de evolución.

## Ecosistema SIGAC

SIGAC está compuesto por dos aplicaciones independientes que comparten un backend centralizado.

| Proyecto | Responsabilidad | Repositorio |
|---|---|---|
| **SIGAC Web y API REST** | Gestión administrativa, interfaces web, reglas de negocio, autorización, persistencia, automatización, notificaciones y API REST. | [SIGAC Web](https://github.com/andesteban09-eng/sistemaAgendamiento) |
| **SIGAC Móvil** | Aplicación Flutter para pacientes y profesionales de salud, integrada con la API REST y Firebase Cloud Messaging. | [SIGAC Móvil](https://github.com/andesteban09-eng/sigac-mobile) |

### Distribución de responsabilidades

**SIGAC Web** permite utilizar el sistema desde el navegador y proporciona las interfaces correspondientes a los cuatro roles:

- Administrador.
- Auxiliar.
- Profesional de salud.
- Paciente.

**SIGAC Móvil** proporciona interfaces específicas para:

- Pacientes.
- Profesionales de salud.

El cliente móvil consume la API mediante HTTP y JSON. No establece conexiones directas con Oracle Database ni ejecuta reglas críticas de agendamiento por su cuenta.

Laravel mantiene la responsabilidad de autenticar usuarios, autorizar operaciones, validar restricciones y persistir cambios de manera consistente.

### Arquitectura del ecosistema

```mermaid
flowchart TD
    U[Usuarios web] --> WEB[SIGAC Web]
    M[Pacientes y profesionales] --> FL[Flutter - SIGAC Móvil]

    WEB --> NG[Nginx]
    FL --> NG

    NG --> L[Laravel 13]

    L --> W[Controladores Web y Livewire]
    L --> A[API REST v1 - Sanctum]

    W --> S[Servicios de aplicación]
    A --> S

    S --> DB[(Oracle Database XE 21c)]
    S --> Q[Cola de trabajos]

    SCH[Laravel Scheduler] --> S

    Q --> WK[Queue Worker]

    WK --> MAIL[Mailtrap Email Sending]
    WK --> FCM[Firebase Cloud Messaging]

    FCM --> FL
```

La arquitectura constituye un backend monolítico modular organizado por responsabilidades, acompañado de un cliente Flutter independiente.

No se presenta como una arquitectura de microservicios.

## Funcionalidades por rol

| Rol | Funcionalidades desarrolladas |
|---|---|
| **Administrador** | Panel de indicadores y actividad de citas; gestión de pacientes, profesionales, auxiliares, tipos de servicio y servicios; registro, listado, consulta, edición y gestión de estados de sedes; activación y desactivación de cuentas; gestión del estado operativo de profesionales; asignación de servicios a profesionales; consulta y gestión administrativa de citas. |
| **Auxiliar** | Panel operativo; creación, consulta y eliminación autorizada de agendas y disponibilidades; consulta y filtrado de citas; búsqueda por documento del paciente; consulta de información del paciente y confirmación de citas pendientes. |
| **Profesional de salud** | Panel de actividad diaria; calendario mensual, semanal y diario; consulta de citas asignadas, próxima cita y pacientes por atender; registro de una cita confirmada como realizada; acceso móvil al panel, agenda y citas mediante API. |
| **Paciente** | Registro autónomo, verificación de correo y creación del perfil personal; panel personal; selección de tipo de servicio y servicio; consulta de horarios disponibles; agendamiento, historial y detalle de citas; modificación de observaciones, reprogramación y cancelación conforme a las reglas del negocio; acceso móvil a las mismas operaciones mediante API. |

Los cuatro roles cuentan con acceso a su perfil, controles de autenticación y permisos correspondientes.

Las operaciones administrativas y de auxiliares permanecen disponibles a través de SIGAC Web. Los flujos móviles implementados corresponden a pacientes y profesionales de salud.

### Gestión administrativa de sedes

El módulo de sedes permite al administrador registrar ubicaciones de atención, consultar su información, filtrar por nombre, ciudad, dirección y estado, y actualizar sus datos.

El listado incorpora indicadores y paginación; la consulta individual muestra la cantidad de horarios asociados.

La edición reutiliza el formulario de registro, precarga los valores existentes y conserva los datos ingresados cuando se produce un error de validación.

El acceso se realiza desde el listado o la vista de detalle.

La gestión de estados de sedes incorpora solicitudes de desactivación, bloqueo de nuevas disponibilidades, procesamiento de cierres pendientes, cancelación de citas elegibles y reactivación sin restauración de reservas canceladas.

La lógica se concentra en servicios de aplicación y se complementa con tareas programadas.

### Registro y gestión de perfiles

El registro público crea una cuenta de paciente.

Después de verificar su correo mediante OTP, el usuario puede completar su perfil desde el formulario de información personal, sin intervención administrativa.

Se validan:

- Tipo de documento.
- Número de documento.
- Teléfono.
- Dirección.
- Ciudad.
- Atributos permitidos para su rol.

El documento debe ser único y no puede modificarse desde el perfil una vez registrado.

El rol, el estado de cuenta y el correo no son modificables mediante este formulario.

La API REST incorpora operaciones de consulta y actualización del perfil personal para los clientes móviles autorizados.

### Experiencia de usuario

- Identidad visual SIGAC y sistema de diseño basado en variables CSS.
- Portal público renovado con carrusel principal, accesos rápidos, catálogo visual de servicios e imágenes WebP.
- Componentes Blade reutilizables para tarjetas, métricas, estados, alertas, módulos y encabezados.
- Layouts y recursos compartidos.
- Separación de estilos por responsabilidad.
- Interfaces responsive para los cuatro roles.
- Calendario interactivo del profesional con FullCalendar.
- Agendamiento con selectores dependientes.
- Consulta asíncrona de disponibilidades.
- Selección visual de horarios.
- Integración de servicios de backend reutilizados por el cliente móvil.

El cliente Flutter desarrolla su propio sistema de navegación y presentación, manteniendo la identidad de SIGAC mediante componentes, colores y recursos visuales adaptados a dispositivos móviles.

## Autenticación y seguridad

SIGAC utiliza autenticación por correo electrónico y contraseña, sesiones de Laravel para la aplicación web y tokens personales de Laravel Sanctum para la API.

Los controles de autorización se implementan en el backend y están asociados al rol, el estado de cuenta y las reglas propias de cada operación.

La seguridad incorpora códigos de un solo uso (OTP) para la verificación del correo electrónico, la recuperación de contraseña y el cambio de contraseña autenticado.

### Mecanismos desarrollados

| Área | Implementación |
|---|---|
| Identidad | Verificación de correo electrónico mediante OTP y controles de estado de cuenta. |
| Recuperación | Restablecimiento de contraseña mediante OTP, con respuestas orientadas a evitar la enumeración de cuentas. |
| Cambio de contraseña | Validación de credenciales y confirmación mediante OTP. |
| Protección de OTP | Códigos de seis dígitos, HMAC-SHA-256, expiración, uso único y vinculación al propósito y a la sesión. |
| Límites de uso | Control de frecuencia de solicitudes, intentos de verificación y tiempos de espera entre envíos. |
| Sesiones web | Invalidación de sesiones, protección CSRF y controles sobre el cierre de sesión. |
| API | Laravel Sanctum, autenticación Bearer, expiración y revocación de tokens personales. |
| Estado de cuenta | Middleware para impedir el acceso de cuentas inactivas. |
| Roles | Restricciones para administrador, auxiliar, paciente y profesional. |
| Cabeceras | Middleware de seguridad para contenido, marcos, política de referencia y permisos del navegador. |
| Persistencia | Desafíos e intentos OTP, transacciones y bloqueos en operaciones críticas. |
| Dispositivos móviles | Registro y desvinculación de tokens FCM asociados a sesiones autenticadas. |
| Protección de datos | Validación del lado servidor, escape de contenido, controles de titularidad y respuestas privadas sin caché cuando corresponde. |

Los OTP tienen una vigencia de cinco minutos y un intervalo de reenvío de 60 segundos, además de límites de solicitudes e intentos por cuenta e IP.

Los códigos no se almacenan en texto plano.

### Gestión de credenciales y sesiones

La desactivación de cuentas y los cambios de credenciales revocan sesiones, tokens de acceso y desafíos pendientes según el flujo correspondiente.

El estado de acceso de una cuenta profesional se mantiene separado de su estado operativo.

Los tokens personales utilizados por la API tienen una vigencia prevista de siete días.

El endpoint de cierre de sesión permite revocar el token actualmente utilizado.

Los dispositivos móviles registran un token FCM asociado a la sesión autenticada. Ese token no sustituye al token Sanctum y no constituye una credencial de autorización para consumir la API.

El backend utiliza credenciales administrativas de Firebase exclusivamente en el servidor.

### Protección de datos y límites

La configuración de correo, OTP, base de datos y Firebase se mantiene separada del código mediante archivos privados y variables de entorno.

No deben publicarse:

- Contraseñas de base de datos.
- Tokens de autenticación.
- Credenciales administrativas Firebase.
- Claves privadas.
- Códigos OTP.
- Datos personales reales.
- Credenciales del proveedor de correo.
- Archivos de configuración privada del entorno.

Estos mecanismos no constituyen una auditoría de seguridad, una certificación ni una garantía de cumplimiento normativo.

La revisión de autorización, concurrencia, sesiones y protección de datos sigue siendo una prioridad antes de cualquier despliegue de producción.

## API REST v1

SIGAC dispone de una API REST versionada bajo el prefijo `/api/v1`, desarrollada con Laravel 13 y Laravel Sanctum.

La API permite integrar clientes autorizados con los servicios del sistema, reutilizando las mismas reglas de negocio que utiliza la aplicación web.

Actualmente expone **37 rutas**, organizadas por autenticación, gestión de cuentas, perfiles, servicios, disponibilidad, citas, agendas profesionales, dispositivos y notificaciones.

Las rutas utilizan controladores especializados, clases Form Request, recursos JSON, servicios de aplicación y middleware de autenticación y autorización.

### Autenticación y gestión de cuentas

| Método | Endpoint | Descripción |
|---|---|---|
| GET | `/api/v1/health` | Verificar el funcionamiento de la API. |
| POST | `/api/v1/register` | Registrar un nuevo paciente. |
| POST | `/api/v1/tokens` | Autenticar y generar un token de acceso. |
| GET | `/api/v1/me` | Consultar los datos del usuario autenticado. |
| DELETE | `/api/v1/tokens/current` | Revocar el token actual. |
| POST | `/api/v1/email/verification/request` | Solicitar un código OTP de verificación. |
| POST | `/api/v1/email/verification/verify` | Verificar el correo electrónico. |

### Recuperación y cambio de contraseña

| Método | Endpoint | Descripción |
|---|---|---|
| POST | `/api/v1/password/reset/request` | Solicitar recuperación de contraseña. |
| POST | `/api/v1/password/reset/verify` | Verificar el código de recuperación. |
| POST | `/api/v1/password/reset/confirm` | Establecer una nueva contraseña. |
| POST | `/api/v1/password/change/request` | Solicitar cambio de contraseña autenticado. |
| POST | `/api/v1/password/change/verify` | Verificar el OTP del cambio. |
| POST | `/api/v1/password/change/confirm` | Confirmar el cambio de contraseña. |

### Perfiles de usuario

| Método | Endpoint | Descripción |
|---|---|---|
| GET | `/api/v1/profile` | Consultar el perfil personal. |
| PUT | `/api/v1/profile` | Actualizar la información permitida. |
| GET | `/api/v1/profile/document-types` | Consultar tipos de documento. |

### Pacientes

| Método | Endpoint | Descripción |
|---|---|---|
| GET | `/api/v1/paciente/dashboard` | Obtener indicadores del paciente. |
| GET | `/api/v1/paciente/tipos-servicio` | Consultar tipos de servicio. |
| GET | `/api/v1/paciente/tipos-servicio/{idtiposervicio}/servicios` | Consultar servicios de un tipo. |
| GET | `/api/v1/paciente/servicios/{idservicio}/disponibilidad` | Consultar disponibilidad. |
| GET | `/api/v1/paciente/citas` | Consultar citas del paciente. |
| POST | `/api/v1/paciente/citas` | Agendar una cita. |
| GET | `/api/v1/paciente/citas/{idcita}` | Consultar el detalle de una cita. |
| PATCH | `/api/v1/paciente/citas/{idcita}` | Reprogramar una cita o actualizar observaciones. |
| GET | `/api/v1/paciente/citas/{idcita}/disponibilidad` | Consultar opciones de reprogramación. |
| PATCH | `/api/v1/paciente/citas/{idcita}/cancelar` | Cancelar una cita. |

Las operaciones del paciente requieren autorización y, cuando corresponde, un perfil personal completo.

Las modificaciones y cancelaciones continúan sujetas a las restricciones implementadas en los servicios de negocio de SIGAC.

### Profesionales de salud

| Método | Endpoint | Descripción |
|---|---|---|
| GET | `/api/v1/profesional/dashboard` | Obtener indicadores del profesional. |
| GET | `/api/v1/profesional/agenda` | Consultar la agenda profesional. |
| GET | `/api/v1/profesional/citas` | Consultar citas asignadas. |
| GET | `/api/v1/profesional/citas/{idcita}` | Consultar el detalle de una cita asignada. |
| PATCH | `/api/v1/profesional/citas/{idcita}/realizar` | Registrar una cita como realizada. |

### Dispositivos móviles y notificaciones

| Método | Endpoint | Descripción |
|---|---|---|
| PUT | `/api/v1/dispositivos/actual` | Registrar o actualizar el dispositivo asociado a la sesión. |
| DELETE | `/api/v1/dispositivos/actual` | Desvincular el dispositivo. |
| GET | `/api/v1/notificaciones` | Consultar el historial de notificaciones. |
| GET | `/api/v1/notificaciones/no-leidas` | Consultar las notificaciones pendientes. |
| PATCH | `/api/v1/notificaciones/leer-todas` | Marcar todas las notificaciones como leídas. |
| PATCH | `/api/v1/notificaciones/{id}/leer` | Marcar una notificación como leída. |

### Autenticación y autorización

La API utiliza Laravel Sanctum y tokens Bearer para identificar a los usuarios autenticados.

Las rutas protegidas validan el estado de cuenta, los permisos del rol y las condiciones específicas de cada operación.

El registro de dispositivos, las notificaciones y los perfiles móviles se encuentran habilitados para pacientes y profesionales.

Los módulos de administración y auxiliares mantienen sus interfaces principales dentro del sistema web.

### Límites de solicitudes

La API implementa grupos de limitación de frecuencia para solicitudes públicas, autenticación, registro y operaciones autenticadas.

La configuración previamente documentada contempla:

| Grupo | Límite de referencia |
|---|---|
| Público | 60 solicitudes por minuto por IP. |
| Autenticación | 30 por minuto por IP y 5 por minuto por combinación de correo e IP. |
| Autenticado | 60 por minuto por usuario. |

Los límites efectivos dependen de la configuración vigente del código y de la identificación del cliente detrás del proxy. El grupo de registro tiene su propia configuración.

La API no se presenta todavía como un servicio comercial, una plataforma multiinquilino ni un sistema clínico.

La política CORS, los límites detrás de proxies y las cabeceras de seguridad requieren validación adicional antes de un despliegue público permanente.

## Reglas del negocio

### Agendamiento y disponibilidad

1. El paciente selecciona un tipo de servicio, un servicio y una disponibilidad.
2. El profesional debe estar habilitado para prestar el servicio solicitado mediante la relación `PERFILSERVICIO`.
3. La disponibilidad debe cumplir las condiciones de fecha, servicio, profesional y ocupación definidas por el sistema.
4. La cita conserva la relación con la agenda, de la cual se obtiene la información del profesional, sede y consultorio.
5. La sede, el profesional, el servicio y su asignación deben estar habilitados; los horarios vencidos u ocupados no se ofrecen como disponibles.
6. Las operaciones críticas utilizan transacciones, bloqueos y una nueva comprobación de disponibilidad antes de persistir la reserva.
7. Oracle incorpora restricciones únicas para impedir la doble ocupación de horarios y la duplicación de agendas de un profesional en la misma fecha y hora de inicio.
8. Los horarios de agenda no se editan: se crean o eliminan conforme a las restricciones de ocupación y estado.

Estas reglas se aplican tanto a las solicitudes originadas desde SIGAC Web como a las operaciones realizadas mediante la API REST.

### Modificación y cancelación por el paciente

- Solo pueden modificarse o cancelarse citas en estado `Pendiente`, con al menos 24 horas de anticipación.
- Se permiten como máximo tres reprogramaciones por cita.
- `NUMREPROGRAMACIONES` aumenta únicamente al cambiar la disponibilidad asignada.
- Modificar exclusivamente las observaciones no consume una reprogramación.
- Las cancelaciones conservan el registro y su historial mediante un cambio de estado.
- Las modificaciones se realizan sobre citas pertenecientes al paciente autenticado.

### Flujo operativo de citas

```mermaid
flowchart LR
    A[Pendiente] -->|Confirmación por auxiliar| B[Confirmada]
    B -->|Registro por profesional asignado| C[Realizada]
    A -->|Cancelación autorizada| D[Cancelada]
    A -->|Vencimiento sin confirmación| E[No asistió]
```

El flujo principal utiliza los estados `Pendiente`, `Confirmada`, `Realizada`, `Cancelada` y `NoAsistio` (No asistió en la interfaz).

Las citas pendientes vencidas sin confirmación se procesan automáticamente.

Las citas canceladas liberan el horario; los demás estados conservan su ocupación.

Las transiciones se someten a las reglas y autorizaciones de cada operación.

### Gestión de sedes

- Las operaciones administrativas de sedes se reservan al rol `administrador`.
- Una sede nueva se registra con estado `Activo`.
- El registro y la edición comparten las mismas validaciones del lado servidor: nombre (80 caracteres), ciudad (100), dirección (60) y detalles (150), todos obligatorios.
- La actualización admite únicamente estos cuatro atributos.
- El identificador `idsede`, el estado `estadosede` y las relaciones con las agendas existentes se conservan.
- La edición se destina a corregir o actualizar la información de la ubicación.
- Como las citas consultan la sede relacionada con la agenda, cambiar la dirección puede modificar la información visible de citas históricas y futuras.
- Para un traslado físico se recomienda registrar una nueva sede.
- Los estados operativos son `Activo`, `Pendiente` e `Inactivo`.
- Una solicitud de cierre bloquea nuevas reservas y disponibilidades en la sede.
- Las citas confirmadas y las pendientes próximas que no cumplen el plazo de 24 horas impiden finalizar el cierre mientras sigan siendo bloqueantes.
- Las citas pendientes elegibles se cancelan cuando procede la desactivación definitiva.
- La reactivación no restaura citas canceladas; el paciente debe gestionar una nueva reserva.

### Gestión de profesionales y cuentas

- El estado operativo del profesional (`Activo`, `Pendiente`, `Inactivo`) es independiente del estado de acceso de su cuenta.
- Un profesional pendiente de desactivación no recibe nuevas reservas ni agendas.
- Puede finalizar citas confirmadas si conserva acceso autorizado.
- El cierre definitivo espera la resolución de citas bloqueantes y cancela las pendientes elegibles conforme al plazo de 24 horas.
- La reactivación conserva las asignaciones de servicios y no restaura citas canceladas.
- La desactivación de una cuenta revoca sus credenciales; no equivale por sí misma a cancelar sus citas.

### Automatización y notificaciones

La automatización utiliza Laravel Scheduler, comandos Artisan y una cola de trabajos persistente en base de datos.

El sistema incorpora tres comandos programados:

| Comando | Responsabilidad |
|---|---|
| `sigac:citas-inasistencias` | Procesa citas pendientes vencidas sin confirmación. |
| `sigac:procesar-desactivaciones` | Revisa solicitudes pendientes de cierre de sedes y profesionales. |
| `sigac:citas-recordatorios` | Identifica y procesa recordatorios de citas elegibles. |

Los tres comandos están programados cada minuto con protección frente a ejecuciones solapadas.

Las cancelaciones derivadas de cierres generan trabajos de notificación en la cola `notificaciones`, persistidos en la misma transacción de base de datos que el cambio de estado.

El trabajador procesa las notificaciones de forma asíncrona, con reintentos ante fallos.

El agendamiento genera trabajos independientes para el paciente y el profesional asignado. Los mensajes incluyen los datos necesarios para identificar la programación.

La reprogramación con el mismo profesional genera avisos para el paciente y el profesional.

Si cambia el profesional asignado, también se notifica al profesional anterior sobre la retirada de la cita de su agenda.

El paciente recibe información sobre su programación anterior y nueva, así como el número de reprogramaciones realizadas y disponibles.

Editar únicamente observaciones no genera avisos de reprogramación.

Los trabajos de agendamiento y reprogramación se persisten en la misma transacción que la cita mediante la cola de base de datos en la misma conexión.

Un fallo al registrar los trabajos revierte la operación; un fallo posterior del transporte no revierte la cita.

Los trabajos comprueban la vigencia de la asignación y las condiciones del destinatario antes de enviar.

No se garantiza una entrega exactamente una vez ni se elimina por completo la posibilidad de cambios concurrentes durante el envío.

### Notificaciones push con Firebase Cloud Messaging

SIGAC integra Firebase Cloud Messaging para enviar notificaciones push a dispositivos móviles de pacientes y profesionales.

El backend utiliza Firebase Cloud Messaging HTTP v1 y autenticación OAuth 2.0 mediante una cuenta de servicio privada.

La implementación comprende:

- Registro de dispositivos asociados a sesiones autenticadas.
- Almacenamiento de tokens FCM.
- Actualización de la asociación de dispositivos.
- Desvinculación de dispositivos.
- Persistencia de notificaciones.
- Consulta del historial de notificaciones.
- Contadores de notificaciones no leídas.
- Marcado individual y masivo de notificaciones como leídas.
- Procesamiento asíncrono de notificaciones push.
- Manejo de errores y reintentos.
- Envío de recordatorios de citas.

Los servicios principales incluyen:

| Componente | Responsabilidad |
|---|---|
| `FirebaseMessagingService` | Comunicación con FCM HTTP v1 y autenticación OAuth. |
| `GestionDispositivosService` | Registro y desvinculación de dispositivos. |
| `GestionNotificacionesService` | Gestión y consulta de notificaciones. |
| `NotificacionesCitasService` | Coordinación de notificaciones relacionadas con citas. |
| `EnviarNotificacionPush` | Trabajo asíncrono de notificaciones push. |
| `EnviarRecordatorioCita` | Trabajo asíncrono de recordatorios. |
| `RecordatoriosCitasService` | Identificación y procesamiento de recordatorios elegibles. |

La configuración administrativa Firebase permanece exclusivamente en el backend.

El cliente móvil utiliza credenciales de configuración cliente y tokens de registro FCM, sin disponer de las credenciales administrativas del servidor.

Una respuesta aceptada por Firebase o un trabajo marcado como `DONE` no garantiza que el sistema operativo del dispositivo haya mostrado la notificación.

## Arquitectura y organización

SIGAC se desarrolla como una aplicación Laravel de arquitectura monolítica, organizada por responsabilidades y contextos funcionales.

La presentación web utiliza Blade, Livewire y Volt.

La API REST ofrece controladores independientes para los clientes móviles.

La lógica de aplicación se distribuye entre controladores, servicios y componentes, mientras que la persistencia utiliza Eloquent con Oracle mediante Yajra OCI8.

### Arquitectura del backend

```mermaid
flowchart TD
    U[Usuarios y navegador] --> P[Blade / Livewire / Bootstrap / JavaScript]
    P --> R[Rutas web y controles de acceso]

    A[SIGAC Móvil - Flutter] --> V[API REST v1 / Sanctum]

    R --> C[Controladores y componentes Livewire]
    V --> C

    C --> S[Servicios de aplicación y seguridad]

    S --> M[Modelos Eloquent]
    M --> O[(Oracle Database)]

    T[Scheduler / comandos Artisan] --> S

    S --> Q[Cola de trabajos en base de datos]
    Q --> O
    Q --> W[Trabajador de notificaciones]

    W --> N[Correo transaccional]
    W --> F[Firebase Cloud Messaging]
    F --> A
```

### Estructura principal

```text
app/
├── Console/
│   └── Commands/
├── Exceptions/
├── Http/
│   ├── Controllers/
│   │   ├── Admin/
│   │   ├── Api/
│   │   │   └── V1/
│   │   ├── Auxiliar/
│   │   ├── Paciente/
│   │   └── Profesional/
│   ├── Middleware/
│   ├── Requests/
│   │   └── Api/V1/
│   └── Resources/
│       └── Api/V1/
├── Jobs/
├── Livewire/
├── Models/
├── Notifications/
│   └── Channels/
├── Rules/
└── Services/
    ├── Citas/
    ├── Dashboards/
    ├── Notificaciones/
    ├── Pacientes/
    ├── Profesionales/
    ├── Profile/
    ├── Security/
    ├── Sedes/
    └── Servicios/

config/
├── mail.php
├── otp.php
└── services.php

database/
├── migrations/
└── sistemaagendamiento.sql

docker/
├── app/
├── nginx/
└── php/

public/
├── css/
├── img/
└── js/

resources/views/
├── components/sigac/
├── layouts/
├── partials/
├── admin/
├── auxiliar/
├── Paciente/
├── profesional/
└── livewire/

routes/
├── api.php
├── auth.php
├── console.php
└── web.php

tests/
├── Feature/
└── Unit/

docs/
```

### Implementación del módulo de sedes

| Componente | Responsabilidad |
|---|---|
| `app/Http/Controllers/Admin/SedeController.php` | Listado, consulta, registro y actualización; validaciones compartidas para creación y edición. |
| `App\Models\Sede` | Modelo Eloquent de la tabla `sede`, clave primaria `idsede` y relación con agendas. |
| `routes/web.php` | Rutas administrativas, incluyendo edición y actualización de sedes. |
| `resources/views/admin/sedes/` | Vistas de listado, detalle, registro y edición; formulario reutilizable. |

La edición reutiliza los componentes Blade, los layouts y los estilos del sistema de diseño existente.

No requiere nuevas tablas ni cambios en la clave primaria de la sede.

### Servicios de aplicación y automatización

| Componente | Responsabilidad |
|---|---|
| `GestionCitasService` | Agendamiento, reprogramación y cancelación transaccional. |
| `DisponibilidadService` | Consulta y bloqueo de disponibilidades. |
| `ConsultaCitasPacienteService` | Consultas de citas de pacientes. |
| `ConsultaCitasProfesionalService` | Consultas de citas de profesionales. |
| `GestionAtencionesService` | Registro de atenciones realizadas. |
| `InasistenciaCitasService` | Procesamiento de citas vencidas sin confirmación. |
| `RecordatoriosCitasService` | Gestión de recordatorios programados. |
| `GestionSedesService`, `BloqueoSedesService` | Gestión operativa y bloqueos de sedes. |
| `GestionProfesionalesService`, `BloqueoProfesionalesService` | Gestión operativa y bloqueos de profesionales. |
| `DesactivacionCitasService` | Cancelaciones asociadas a cierres y notificaciones. |
| `ProfileService` | Consulta y actualización de perfiles. |
| `AuthenticationService` | Autenticación y emisión de tokens API. |
| `AccountSecurityService`, `PasswordSecurityService` | Seguridad de cuentas y credenciales. |
| `EmailVerificationService` | Verificación de correo electrónico. |
| `RegistrationService` | Registro de cuentas. |
| `PacienteDashboardService` | Indicadores del paciente. |
| `ProfesionalDashboardService` | Indicadores del profesional. |
| `CatalogoServiciosService` | Consulta del catálogo de servicios. |
| `GestionDispositivosService` | Registro y desvinculación de dispositivos móviles. |
| `GestionNotificacionesService` | Historial y lectura de notificaciones. |
| `NotificacionesCitasService` | Coordinación de notificaciones de citas. |
| `FirebaseMessagingService` | Comunicación con Firebase Cloud Messaging. |
| `EnviarNotificacionCitaCancelada` | Notificaciones asíncronas de cancelación. |
| `EnviarNotificacionCitaAgendada` | Notificaciones de nuevas reservas. |
| `EnviarNotificacionCitaReprogramada` | Notificaciones de reprogramación. |
| `EnviarNotificacionPush` | Envío asíncrono de mensajes push. |
| `EnviarRecordatorioCita` | Envío asíncrono de recordatorios. |

La lógica se comparte entre los controladores web y los controladores de la API.

Esta separación evita implementar reglas independientes en el cliente Flutter.

Los trabajos y servicios continúan formando parte de SIGAC; todavía no constituyen una biblioteca o paquete independiente.

### Sistema de diseño

| Hoja de estilos | Responsabilidad |
|---|---|
| `principal.css` | Identidad visual, variables globales y estilos generales. |
| `componentes.css` | Componentes reutilizables y densidad visual. |
| `formularios.css` | Formularios, campos y selección de horarios. |
| `tablas.css` | Tablas, filtros, acciones y paginación. |
| `dashboard.css` | Encabezados y elementos específicos de los paneles, incluido el calendario. |
| `auth-layout.css`, `profile.css` | Estilos específicos de autenticación y perfil. |
| `portal.css` | Componentes compartidos del portal público, navegación y pie de página. |
| `inicio.css` | Carrusel, accesos y servicios del portal de inicio. |

El encabezado privado se centraliza mediante parciales Blade reutilizados por los diferentes layouts.

Los componentes de negocio y presentación se mantienen dentro de una misma aplicación.

La API REST v1 comparte los servicios de negocio y la persistencia de la aplicación web.

## Modelo de datos

Oracle Database es el motor principal de persistencia.

El modelo relacional representa usuarios, perfiles, servicios, sedes, disponibilidades, citas y los registros asociados a seguridad, sesiones, notificaciones y dispositivos móviles.

### Modelo conceptual

```mermaid
flowchart TD
    T[TIPOSERVICIO] --> S[SERVICIO]

    P[PROFESIONALSALUD] --> PS[PERFILSERVICIO]
    S --> PS

    P --> A[AGENDA]
    SE[SEDE] --> A

    A --> C[CITA]
    PA[PACIENTE] --> C
    S --> C

    U[USERS] --> PA
    U --> P

    U --> OTP[OTP_CHALLENGES]
    OTP --> OA[OTP_ATTEMPTS]

    U --> PAT[PERSONAL_ACCESS_TOKENS]
    U --> SES[SESSIONS]

    U --> D[DISPOSITIVOS]
    U --> NO[NOTIFICATIONS]

    C --> RC[RECORDATORIO_CITAS]
```

Este esquema es conceptual y no sustituye el modelo físico ni sus cardinalidades.

La base de datos también contempla entidades de órdenes de laboratorio (`ORDENLABORATORIO`, `ORDENLABORATORIOSERVICIO`); su existencia no implica que esté implementada una plataforma de gestión clínica o resultados diagnósticos.

### Nuevas entidades de notificación

Las migraciones incorporadas el 16 de diciembre de 2026 incluyen:

| Migración | Responsabilidad |
|---|---|
| `2026_12_16_192156_create_notifications_table.php` | Persistencia de notificaciones. |
| `2026_12_16_192157_create_dispositivos_table.php` | Registro de dispositivos y tokens FCM. |
| `2026_12_16_222122_create_recordatorio_citas_table.php` | Registro y control de recordatorios de citas. |

Estas entidades complementan las tablas de usuarios, sesiones, tokens Sanctum, desafíos OTP y trabajos de cola.

### Integridad y concurrencia en Oracle

| Restricción o índice | Propósito |
|---|---|
| `UQ_CITA_HORARIO_OCUPADO` | Impedir más de una cita no cancelada por horario mediante un índice único basado en expresión. |
| `UQ_AGENDA_PROF_FECHA_HORA` | Impedir duplicar la fecha y hora de inicio de agenda de un profesional, incluso entre sedes. |
| `CK_AGENDA_FECHA_NORMALIZADA` | Exigir que la fecha de agenda no incluya una hora distinta de medianoche. |
| `CHK_SEDE_ESTADO`, `CHK_PROF_ESTADO`, `CHK_CITA_ESTADO` | Restringir los estados operativos a los valores definidos. |

El índice de agenda protege coincidencias exactas de inicio, no intervalos arbitrarios de duración.

Las restricciones complementan los bloqueos y transacciones de los servicios.

Las tablas de sesiones, tokens y trabajos permiten persistir credenciales y procesos asíncronos.

El script `database/sistemaagendamiento.sql` y las migraciones deben revisarse conjuntamente al preparar un esquema de desarrollo.

## Tecnologías

| Capa | Tecnología |
|---|---|
| Backend | PHP 8.5, Laravel 13 |
| API | REST v1, JSON, Laravel Sanctum |
| Automatización | Laravel Scheduler, Artisan y colas de base de datos |
| ORM y conexión | Eloquent, Yajra Laravel OCI8, extensión PHP OCI8 |
| Base de datos | Oracle Database XE 21c |
| Presentación | Blade, Livewire, Livewire Volt |
| Frontend web | HTML5, CSS3, JavaScript, Bootstrap 5, Bootstrap Icons |
| Calendario web | FullCalendar |
| Correo | Laravel Notifications, Mailtrap Email Sending y transporte configurable |
| Mensajería push | Firebase Cloud Messaging HTTP v1 |
| Autenticación Firebase | Google Auth, OAuth 2.0 y cuenta de servicio |
| Cliente móvil | Flutter y Dart, repositorio independiente |
| Dependencias y recursos | Composer, npm, Vite |
| Pruebas | Pest, PHPUnit, herramientas de testing de Laravel y SQLite en memoria |
| Versionamiento | Git y GitHub |
| Entorno local tradicional | Laragon / Windows, Apache y servidor de desarrollo de Laravel |
| Infraestructura contenerizada | Docker Compose, PHP-FPM 8.5, Nginx, Linux y Oracle Instant Client |
| Acceso externo de demostración | Cloudflare Quick Tunnel y HTTPS |

Las versiones exactas de las dependencias se encuentran en los manifiestos y archivos de bloqueo del repositorio.

## Instalación local

> La instalación requiere un esquema Oracle compatible. Esta guía describe el procedimiento general; la preparación completa del esquema y el despliegue reproducible todavía requieren validación en un entorno limpio.

### 1. Requisitos

- PHP compatible con las restricciones de `composer.json`.
- Composer.
- Extensión OCI8 habilitada.
- Oracle Database y cliente Oracle compatible.
- Node.js y npm.
- Git.
- Transporte de correo configurado para los flujos OTP.
- Configuración Firebase cuando se requieran notificaciones push.

### 2. Clonar e instalar dependencias

```bash
git clone https://github.com/andesteban09-eng/sistemaAgendamiento.git
cd sistemaAgendamiento

composer install
npm install
```

### 3. Configurar el entorno

En PowerShell:

```powershell
Copy-Item .env.example .env
php artisan key:generate
```

En Linux o macOS:

```bash
cp .env.example .env
php artisan key:generate
```

Configurar la conexión Oracle según las variables reconocidas por el proyecto.

Ejemplo orientativo, sin credenciales reales:

```dotenv
APP_ENV=local
APP_DEBUG=true

DB_CONNECTION=oracle
DB_HOST=127.0.0.1
DB_PORT=1521
DB_DATABASE=XEPDB1
DB_USERNAME=usuario_local
DB_PASSWORD=contraseña_local
```

Revisar `.env.example` y la configuración de conexión para determinar el servicio Oracle y los parámetros específicos del controlador.

Utilizar un usuario de desarrollo con los permisos necesarios, no una cuenta administrativa de producción.

### 4. Preparar la base de datos

Revisar `database/sistemaagendamiento.sql` y las migraciones existentes antes de ejecutarlas.

Preparar un esquema de desarrollo dedicado, evitando recrear objetos ya existentes.

Las migraciones OTP incorporan las tablas de desafíos e intentos.

Las migraciones del 16 de diciembre de 2026 incorporan notificaciones, dispositivos y recordatorios.

Consultar el estado de las migraciones:

```bash
php artisan migrate:status
```

Aplicar únicamente las migraciones pendientes que correspondan al esquema, una vez revisadas sus dependencias.

No ejecutar `migrate:fresh`, `db:wipe` ni comandos destructivos sobre una base de datos Oracle que contenga información necesaria.

### 5. Configurar correo y OTP

Revisar:

- `.env.example`
- `config/mail.php`
- `config/services.php`
- `config/otp.php`

Configurar Mailtrap Email Sending u otro transporte autorizado y compatible con la implementación.

Generar una clave OTP aleatoria e independiente mediante `OTP_SECRET`.

No reutilizar claves ni publicar sus valores.

Para generar 32 bytes aleatorios representados en hexadecimal:

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Comprobar que el transporte de correo funcione antes de probar registro, recuperación y cambio de contraseña.

Mantener `.env` fuera del repositorio.

### 6. Configurar Firebase Cloud Messaging

El backend utiliza las variables de configuración:

```dotenv
FCM_PROJECT_ID=identificador-del-proyecto-firebase
GOOGLE_APPLICATION_CREDENTIALS=/ruta/privada/firebase-service-account.json
```

La ruta debe corresponder a un archivo de cuenta de servicio privado y accesible por el proceso que envía notificaciones.

La autenticación ante Firebase utiliza OAuth 2.0 y el alcance de Firebase Messaging.

Nunca publicar las credenciales administrativas Firebase ni incorporarlas a la aplicación móvil.

La configuración concreta del montaje Docker se describe en la sección correspondiente.

### 7. Configurar procesos automatizados

Revisar la configuración de sesiones, caché y colas de base de datos.

Comprobar que las tablas correspondientes existan en el esquema dedicado.

La cola de notificaciones debe utilizar la misma conexión de base de datos que las operaciones transaccionales para preservar las garantías de persistencia previstas.

En terminales independientes:

```bash
php artisan schedule:work
```

```bash
php artisan queue:work database --queue=notificaciones --tries=3 --timeout=30 -v
```

Comprobar las tareas registradas:

```bash
php artisan schedule:list
```

Los procesos deben permanecer activos durante la demostración.

Para un despliegue permanente se requiere supervisión de trabajadores y configuración adecuada del scheduler.

### 8. Compilar y ejecutar

```bash
npm run build
php artisan serve
```

Abrir la URL indicada por Artisan, habitualmente:

```text
http://127.0.0.1:8000
```

También es posible utilizar Laragon, configurando el directorio público de Laravel como raíz web.

## Ejecución con Docker

La infraestructura conserva una arquitectura monolítica de aplicación con procesos independientes.

Docker Compose coordina cuatro contenedores:

- `app`
- `nginx`
- `worker`
- `scheduler`

Oracle XE 21c permanece en el host Windows y Cloudflare se ejecuta fuera de Docker.

No se trata de microservicios.

### Arquitectura de infraestructura

```mermaid
flowchart TD
    U[Usuarios y clientes API] --> CF[Cloudflare Tunnel HTTPS]
    CF --> H[Host Windows - Puerto 8082]

    subgraph D[Docker Compose]
        N[Nginx] -->|FastCGI 9000| A[Laravel PHP-FPM]
        W[Worker de notificaciones]
        S[Scheduler]
    end

    H --> N

    A --> O[(Oracle XE 21c en el host)]
    W --> O
    S --> O

    W --> M[Transporte de correo]
    W --> F[Firebase Cloud Messaging]
```

### Servicios

| Servicio | Responsabilidad |
|---|---|
| `app` | Laravel, PHP-FPM y OCI8; ejecución de solicitudes web y API. |
| `nginx` | Recursos estáticos y envío de solicitudes PHP a `app:9000`; puerto publicado únicamente en `127.0.0.1:8082`. |
| `worker` | Procesamiento de la cola `notificaciones`, con reintentos y reciclaje periódico. |
| `scheduler` | Ejecución de tareas de inasistencias, desactivaciones y recordatorios. |

Los tres procesos Laravel comparten la imagen de aplicación, la configuración de entorno y un volumen de almacenamiento.

Las sesiones, caché y cola utilizan Oracle en el entorno validado.

Los servicios emplean una red bridge y una política de reinicio `unless-stopped`.

El worker y scheduler se habilitan mediante el perfil `background`.

### Construcción de imágenes

Requisitos:

- Docker Desktop con contenedores Linux.
- Oracle XE accesible desde Docker.
- Oracle Instant Client Basic y SDK para Linux x86-64 compatibles con OCI8.

Obtener los archivos Oracle conforme a sus condiciones de licencia y ubicarlos como:

```text
docker/php/oracle/instantclient-basic.zip
docker/php/oracle/instantclient-sdk.zip
```

Estos archivos no se incluyen en Git.

Desde la raíz del repositorio, en PowerShell:

```powershell
docker build -f docker/php/Dockerfile -t sigac-php:local .

if ($LASTEXITCODE -ne 0) {
    throw "Fallo al construir la imagen base PHP"
}

docker build --target application -f docker/app/Dockerfile -t sigac-app:local .

if ($LASTEXITCODE -ne 0) {
    throw "Fallo al construir la imagen Laravel"
}

docker build --target web -f docker/app/Dockerfile -t sigac-nginx:local .

if ($LASTEXITCODE -ne 0) {
    throw "Fallo al construir la imagen Nginx"
}
```

La imagen base incorpora OCI8.

La construcción multietapa compila los recursos frontend con Node y Vite, instala dependencias PHP sin paquetes de desarrollo y copia los recursos públicos a Nginx.

La imagen `sigac-app:local` depende de la imagen personalizada `sigac-php:local`, que debe construirse primero.

No utilizar `docker compose build --pull` como sustituto de esta secuencia: podría intentar obtener la imagen base personalizada desde un registro remoto.

La configuración de Livewire se conserva en el repositorio sin depender de modificaciones locales en `vendor`.

### Configuración y arranque

Preparar `.env.docker` de forma privada, sin sobrescribir `.env`.

Debe incluir una clave de aplicación válida, credenciales Oracle, configuración OTP y transporte de correo.

Para una instalación nueva, generar una clave propia. Para continuar una instalación existente, preservar su clave de forma segura.

Ejemplo parcial del entorno local:

```dotenv
APP_ENV=local
APP_DEBUG=false
APP_URL=http://127.0.0.1:8082

DB_CONNECTION=oracle
DB_HOST=host.docker.internal
DB_PORT=1521
DB_DATABASE=XE
DB_SERVICE_NAME=XE

SESSION_DRIVER=database
SESSION_CONNECTION=oracle
SESSION_ENCRYPT=true
SESSION_COOKIE=sigac_docker_session
SESSION_SECURE_COOKIE=false
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

CACHE_STORE=database
QUEUE_CONNECTION=database
DB_QUEUE_CONNECTION=oracle
```

Adaptar el servicio Oracle al esquema disponible y verificar previamente las tablas requeridas.

No ejecutar migraciones destructivas ni iniciar trabajadores duplicados en Windows contra la misma cola.

Mantener Oracle activo en el host.

Validar la configuración:

```powershell
docker compose config --quiet

if ($LASTEXITCODE -ne 0) {
    throw "Configuracion Docker invalida"
}
```

Iniciar los servicios con las imágenes locales:

```powershell
docker compose --profile background up -d --no-build --pull never
```

Comprobar:

```powershell
docker compose --profile background ps -a

curl.exe -i http://127.0.0.1:8082/up

curl.exe -i http://127.0.0.1:8082/api/v1/health

docker compose exec worker php artisan queue:failed

docker compose logs --tail 50 worker scheduler
```

### Configuración privada de Firebase

Firebase Cloud Messaging utiliza una cuenta de servicio almacenada exclusivamente en el servidor.

Dentro del entorno Docker, configurar:

```dotenv
FCM_PROJECT_ID=identificador-del-proyecto-firebase
GOOGLE_APPLICATION_CREDENTIALS=/run/secrets/firebase-service-account.json
```

El archivo `compose.yaml` monta las credenciales en el contenedor `worker` mediante un volumen de solo lectura.

En el entorno Windows configurado para SIGAC:

```text
Host:
C:/sigac-secrets/firebase-service-account.json

Contenedor:
/run/secrets/firebase-service-account.json
```

La ruta del host debe adaptarse a cada instalación.

Las credenciales administrativas:

- No se incluyen en el repositorio.
- No se copian dentro de la imagen Docker.
- No se distribuyen con SIGAC Móvil.
- Se mantienen separadas de las claves Firebase del cliente.
- Se entregan únicamente al proceso que las necesita.

Los archivos `.gitignore`, `.dockerignore` y `docker/app/Dockerfile.dockerignore` incorporan patrones de exclusión para credenciales administrativas.

Para verificar que el worker puede leer el archivo, sin mostrar su contenido:

```powershell
docker compose exec worker sh -c 'test -r /run/secrets/firebase-service-account.json && echo OK || echo ERROR'
```

### Actualización de contenedores

Para actualizar el código:

1. Reconstruir las imágenes de aplicación y Nginx.
2. Verificar que cada construcción finalice correctamente.
3. Recrear los contenedores utilizando las imágenes locales.
4. Comprobar los procesos y los endpoints.

Cuando las imágenes ya están construidas:

```powershell
docker compose --profile background up -d --no-build --force-recreate --pull never
```

Después:

```powershell
docker compose --profile background ps -a

docker compose exec app php artisan route:list --path=api

docker compose exec app php artisan migrate:status

docker compose exec app composer check-platform-reqs

docker compose exec scheduler php artisan schedule:list

Invoke-RestMethod http://127.0.0.1:8082/api/v1/health
```

No es necesario reconstruir la imagen PHP base salvo que cambien sus dependencias o su configuración.

No eliminar volúmenes de almacenamiento ni ejecutar operaciones destructivas sobre Oracle para actualizar los contenedores.

Para detener los cuatro servicios:

```powershell
docker compose --profile background stop
```

### Acceso HTTPS de demostración

Con `cloudflared` instalado en el host, puede iniciarse un túnel temporal hacia:

```text
http://127.0.0.1:8082
```

Configurar `APP_URL` con la dirección HTTPS asignada y `SESSION_SECURE_COOKIE=true` en `.env.docker`.

Recrear los procesos Laravel y reiniciar Nginx cuando corresponda.

La configuración de proxies reconoce el gateway observado de Docker (`172.18.0.1`) y el encabezado `X-Forwarded-Proto`.

Esta solución es temporal y depende de la red local.

No se confía en `X-Forwarded-For` en esta configuración; los límites por IP pueden agrupar visitantes bajo el gateway.

Quedan pendientes el aislamiento del proxy, la validación de encabezados falsificados y la identificación fiable del cliente.

Utilizar únicamente datos ficticios durante las demostraciones.

No publicar la URL temporal como dirección permanente ni presentar este entorno como producción.

## Pruebas y calidad

SIGAC incorpora pruebas automatizadas de seguridad, funcionalidad e integridad para los servicios web y la API REST.

Las pruebas abarcan:

- Autenticación y autorización.
- Registro de cuentas.
- Verificación de correo mediante OTP.
- Recuperación y cambio de contraseña.
- Gestión de perfiles.
- Revocación de credenciales.
- Disponibilidad.
- Agendamiento de citas.
- Reprogramación y cancelación.
- Gestión de estados.
- Paneles y agendas profesionales.
- Consulta de servicios.
- Notificaciones.
- Registro y desvinculación de dispositivos.
- Firebase Cloud Messaging.
- Recordatorios.
- Persistencia transaccional.
- Comprobaciones de concurrencia.

### Última ejecución automatizada

**Última ejecución local reportada: 17 de diciembre de 2026.**

| Indicador | Resultado |
|---|---:|
| Pruebas superadas | 1116 de 1116 |
| Aserciones | 4489 |
| Fallos | 0 |
| Duración | 73,38 segundos |

Los resultados corresponden al entorno local de desarrollo.

No equivalen a un porcentaje de cobertura del código, una auditoría de seguridad ni una garantía de funcionamiento en producción.

### Pruebas de perfiles, seguridad y API

La suite contempla los flujos web de registro y gestión de perfiles, restricciones de atributos, documentos duplicados, inmutabilidad de campos y validación de permisos.

Las pruebas de API incluyen:

- Autenticación.
- Identificación del usuario autenticado.
- Revocación de tokens.
- Registro de pacientes.
- Verificación de correo electrónico.
- Recuperación de contraseñas.
- Cambio de contraseñas.
- Perfiles personales.
- Consulta de catálogos.
- Disponibilidad.
- Gestión de citas de pacientes.
- Agenda y citas de profesionales.
- Registro de dispositivos.
- Historial de notificaciones.
- Servicios de Firebase Messaging.

Se comprueban restricciones de autorización, formatos de solicitudes y respuestas, estados de cuenta y validaciones de negocio.

### Pruebas específicas sobre Oracle

Se completaron diez escenarios de concurrencia en el entorno Oracle de desarrollo, con comprobaciones de bloqueo, confirmación y reversión de transacciones.

| Escenario | Operación validada |
|---|---|
| CONC-001 / 002 | Reservas concurrentes con confirmación o reversión de la primera transacción. |
| CONC-003 | Restricciones únicas y normalización de fechas. |
| CONC-004 | Reprogramaciones concurrentes. |
| CONC-005 / 006 | Reservas frente al cierre de sedes o profesionales. |
| CONC-007 / 008 | Cancelación frente a confirmación; confirmación frente a inasistencia. |
| CONC-009 | Cierres simultáneos de sede y profesional sin duplicar cancelaciones ni trabajos. |
| CONC-010 | Agendas concurrentes del mismo profesional en diferentes sedes. |

Estas comprobaciones complementan la suite automatizada.

No constituyen una prueba de carga ni una certificación de todas las operaciones HTTP.

### Pruebas de automatización

Se verificó el registro de las tres tareas programadas:

- `sigac:citas-inasistencias`
- `sigac:procesar-desactivaciones`
- `sigac:citas-recordatorios`

La suite incorpora pruebas de persistencia de trabajos, reversión de transacciones, destinatarios, asignaciones y notificaciones asociadas al agendamiento.

Se incluyen pruebas de componentes de Firebase, procesamiento de trabajos push y gestión de dispositivos.

La recuperación ante fallos de transporte y la repetición de procesos sin duplicar efectos forman parte de los escenarios de validación.

La estabilidad prolongada del proveedor, la entrega exactamente una vez y la ejecución completa de la suite en Linux siguen siendo aspectos pendientes.

### Validación de la infraestructura Docker

El 17 de diciembre de 2026 se verificaron los siguientes componentes del entorno Docker:

- Cuatro contenedores en ejecución.
- Respuesta satisfactoria de `/api/v1/health`.
- Registro de las 37 rutas REST.
- Nueve migraciones Laravel aplicadas.
- Compatibilidad de los requisitos de Composer.
- PHP 8.5.13 y OCI8 3.4.1 disponibles.
- Tres comandos registrados en Laravel Scheduler.
- Acceso del worker a las credenciales privadas Firebase.
- Procesamiento de trabajos de notificaciones push.
- Procesamiento de recordatorios.
- Ejecución de las tareas programadas.

Las comprobaciones respaldan el funcionamiento de los componentes observados, pero no sustituyen las pruebas funcionales completas desde dispositivos reales.

El estado `DONE` de un trabajo no demuestra necesariamente la recepción visible de una notificación.

### Validación complementaria

La prueba exploratoria de retroceso después del cierre de sesión fue satisfactoria en el navegador utilizado durante el desarrollo.

La navegación de Livewire se conserva.

La validación en múltiples pestañas, otros navegadores y pruebas integrales de extremo a extremo de los cuatro roles continúan siendo aspectos de mejora.

Se realizaron validaciones manuales de los módulos principales y comprobaciones específicas de concurrencia sobre Oracle.

Antes de ejecutar la suite, comprobar que el entorno de pruebas utiliza una base de datos aislada y nunca el esquema Oracle de desarrollo o producción con información que deba conservarse.

SQLite en memoria puede utilizarse para pruebas compatibles, pero no sustituye las pruebas específicas de Oracle, sus restricciones ni su comportamiento de bloqueo.

Comandos de validación:

```bash
php artisan test
php artisan view:clear
php artisan view:cache
php artisan route:list
```

La compilación de vistas y las pruebas automatizadas deben complementarse con pruebas en navegador y desde el cliente móvil.

## Estado y hoja de ruta

### Avances desarrollados

- [x] Autenticación, sesiones y acceso por roles.
- [x] Verificación de correo, recuperación y cambio de contraseña mediante OTP.
- [x] Gestión de perfiles y actualización de información personal.
- [x] Gestión de pacientes, profesionales, auxiliares, tipos de servicio y servicios.
- [x] Asignación de servicios a profesionales y gestión de agendas.
- [x] Agendamiento, consulta, reprogramación y cancelación de citas.
- [x] Panel operativo del auxiliar, búsqueda por documento y confirmación de citas.
- [x] Panel profesional, calendario y registro de atenciones realizadas.
- [x] Panel administrativo con indicadores y actividad de citas.
- [x] Gestión administrativa de sedes.
- [x] Sistema de diseño compartido y renovación responsive.
- [x] Pruebas automatizadas de seguridad OTP.
- [x] Protección contra la reutilización de respuestas privadas en caché.
- [x] Gestión de estados operativos de sedes y profesionales.
- [x] Consolidación de servicios de disponibilidad, citas y seguridad.
- [x] Restricciones de integridad y diez escenarios de concurrencia sobre Oracle.
- [x] Procesamiento automático de inasistencias y desactivaciones.
- [x] Notificaciones transaccionales mediante colas.
- [x] API REST v1 con Sanctum, revocación y límites de solicitudes.
- [x] Creación autónoma del perfil de paciente después de verificar el correo.
- [x] Renovación del portal público.
- [x] Infraestructura Docker con cuatro servicios y conexión OCI8 a Oracle externo.
- [x] Notificaciones de agendamiento, cancelación y reprogramación.
- [x] Validación del acceso HTTPS temporal y entrega de correos en Docker.
- [x] API REST v1 ampliada a 37 rutas.
- [x] Integración de los flujos de pacientes y profesionales mediante API.
- [x] Registro y vinculación de dispositivos móviles con Firebase Cloud Messaging.
- [x] Persistencia, consulta y gestión de lectura de notificaciones.
- [x] Procesamiento de notificaciones push mediante trabajadores de cola.
- [x] Implementación de recordatorios automáticos de citas.
- [x] Incorporación de tres tareas programadas en Laravel Scheduler.
- [x] Regresión local de 1116 pruebas y 4489 aserciones.
- [x] Consolidación del backend en `main`.
- [x] Sincronización de las ramas de desarrollo activas con `main`.
- [x] Desarrollo del cliente SIGAC Móvil mediante Flutter.

Las marcas representan funcionalidades desarrolladas o verificaciones reportadas; no equivalen a una certificación de producción.

### Próximo hito: consolidación de SIGAC 1.0

- [ ] Completar regresión funcional integral de la aplicación web y la API después de la integración.
- [ ] Validar de extremo a extremo los flujos móviles de pacientes y profesionales.
- [ ] Revisar navegación, sesiones y restricciones de perfiles incompletos.
- [ ] Consolidar políticas CORS, cabeceras de seguridad y límites detrás de proxies.
- [ ] Mejorar la trazabilidad y estabilidad prolongada de las notificaciones.
- [ ] Ejecutar la suite completa en un entorno Linux aislado.
- [ ] Revisar la seguridad de las imágenes y la configuración de despliegue.
- [ ] Completar pruebas integrales de roles, sesiones y múltiples navegadores.
- [ ] Completar manuales y procedimientos reproducibles de instalación.
- [ ] Preparar la demostración final de la integración web y móvil con datos ficticios.

### Evolución prevista para 2027

| Iniciativa | Alcance previsto |
|---|---|
| Evolución de SIGAC Móvil | Pruebas automatizadas Flutter, internacionalización, accesibilidad y validación de nuevas plataformas. |
| Evolución de notificaciones | Mejorar trazabilidad de entrega, observabilidad, preferencias y resiliencia de los canales existentes. |
| Infraestructura | Evaluar Oracle contenerizado, túnel integrado, pruebas Linux reproducibles y despliegue permanente. |
| Internacionalización | Localización de interfaces Flutter y web; evaluar traducción controlada de contenido dinámico. |
| Integración y multiinquilinato | Evaluar aislamiento de datos por organización y evolución de la API para sistemas externos; estudiar PostgreSQL como alternativa de persistencia. |
| Facturación electrónica | Evaluación e integración de Factus, con análisis de requisitos, trazabilidad y pruebas en sandbox. |
| Órdenes médicas | Evaluar la viabilidad y condiciones de acceso a servicios de validación de órdenes, incluido MIPRES cuando resulte aplicable. |
| Asistente conversacional | Evaluación de modelos de lenguaje, preferentemente locales, con límites de acceso, privacidad y validación de respuestas. |

Estas iniciativas no son funcionalidades terminadas ni forman parte de una oferta comercial vigente.

Su desarrollo depende de requisitos, permisos, viabilidad técnica y validación de seguridad.

## Documentación y autoría

La documentación técnica y académica se organiza en [`docs/`](docs/).

Comprende o contempla:

- Ingeniería de requisitos.
- Casos de uso.
- Modelos de datos.
- Diagramas UML.
- Reglas de negocio.
- Decisiones técnicas.
- Pruebas.
- Manuales de operación.
- Evidencias del desarrollo.

Debe mantenerse sincronizada con el código.

### Historias de usuario y gestión del proyecto

Los siguientes recursos complementan la documentación académica de SIGAC y permiten consultar las historias de usuario y su organización en el tablero Kanban.

| Recurso | Descripción | Enlace |
|---|---|---|
| Historias de usuario | Documentación de las historias de usuario del proyecto. | [Consultar documento en Google Docs](https://docs.google.com/document/d/1AsjReJVGb4vNMA1FZHmlLfTLKmNI_4RR/edit?rtpof=true&tab=t.0) |
| Tablero Kanban | Tablero de gestión y seguimiento de las historias de usuario en Miro. | [Consultar tablero Kanban en Miro](https://miro.com/app/board/uXjVELvE43Y=/) |

El acceso a estos recursos está sujeto a los permisos configurados en cada plataforma.

### Versionamiento y autoría

El proyecto utiliza Git y GitHub para registrar cambios, revisar integraciones y mantener sincronizadas las ramas de desarrollo.

Se recomienda conservar commits coherentes, evitar archivos sensibles y verificar las modificaciones antes de integrarlas en `main`.

**Desarrollador:** Andersson Esteban Peña Romero.

**Contexto académico:** Tecnólogo en Análisis y Desarrollo de Software, Servicio Nacional de Aprendizaje (SENA), Centro de Gestión Administrativa y Fortalecimiento Empresarial (CEGAFE), Regional Boyacá.

**Repositorio web y API REST:**

[andesteban09-eng/sistemaAgendamiento](https://github.com/andesteban09-eng/sistemaAgendamiento)

**Repositorio del cliente móvil:**

[andesteban09-eng/sigac-mobile](https://github.com/andesteban09-eng/sigac-mobile)

El cliente móvil amplía el alcance del proyecto académico original y reutiliza los servicios del backend mediante la API REST v1.

SIGAC es un proyecto académico independiente. No representa una plataforma oficial del SENA, de Harvard University ni de la organización utilizada como caso de estudio.

### Licencia

La licencia de distribución específica del proyecto está pendiente de definición.

La disponibilidad pública del repositorio no constituye por sí sola una autorización general de reutilización, modificación o distribución de todo su contenido.
