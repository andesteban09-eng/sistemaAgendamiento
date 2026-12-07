<p align="center">
  <img src="public/img/logo-SIGAC.png" alt="SIGAC — Sistema de Agendamiento de Citas Médicas" width="360">
</p>

# SIGAC — Sistema Integral Web de Gestión, Automatización y Agendamiento de Citas

**Aplicación web para centralizar la gestión administrativa, la disponibilidad de profesionales y el agendamiento de citas médicas.**

![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-Backend-777BB4?logo=php&logoColor=white)
![Oracle](https://img.shields.io/badge/Oracle-Database-F80000)
![Livewire](https://img.shields.io/badge/Livewire-Volt-FB70A9)
![Bootstrap 5](https://img.shields.io/badge/Bootstrap-5-7952B3?logo=bootstrap&logoColor=white)
![API REST](https://img.shields.io/badge/API-REST%20v1-087E98)
![Pruebas](https://img.shields.io/badge/Pruebas-404%20aprobadas-22863A)
![Docker](https://img.shields.io/badge/Docker-Compose-2496ED?logo=docker&logoColor=white)
![Estado](https://img.shields.io/badge/Estado-En%20desarrollo-087E98)

**Estado:** consolidación funcional, API REST v1, automatización operativa, infraestructura Docker y preparación de la demostración académica.

**Último hito de desarrollo:** consolidación de servicios de negocio, control de concurrencia en Oracle, gestión de estados operativos, revocación de credenciales, API REST v1, tareas programadas, notificaciones y registro autónomo del perfil del paciente (4 de diciembre de 2026).

**Hito del 5 de diciembre de 2026:** renovación del portal público, integración de PHP-FPM y Nginx en Docker, conexión OCI8 desde Linux a Oracle, worker y scheduler independientes, notificaciones de agendamiento y reprogramación y acceso HTTPS temporal mediante Cloudflare Tunnel.

**Versión objetivo:** SIGAC 1.0 — diciembre de 2026; todavía no corresponde a una versión liberada para producción.

**Origen:** proyecto formativo del Tecnólogo en Análisis y Desarrollo de Software (ADSO), SENA.

## Contenido

- [Descripción y alcance](#descripción-y-alcance)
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

SIGAC busca reducir la fragmentación de los procesos administrativos de agendamiento mediante una plataforma que relaciona pacientes, profesionales de salud, servicios, sedes, agendas y citas. El paciente puede consultar disponibilidades y gestionar sus reservas, mientras que los perfiles internos administran los recursos y las operaciones que les corresponden.

El sistema propone una alternativa a los procesos manuales y a la coordinación dispersa de solicitudes, con un modelo relacional, reglas de negocio explícitas, controles de acceso y una interfaz web adaptable a diferentes dispositivos.

### Origen y contexto

El proyecto surgió de un ejercicio académico de investigación y diagnóstico en el contexto de Laboratorios Carvajal IPS S.A.S. Este antecedente constituye un caso de estudio, no una relación comercial, contractual o institucional vigente.

SIGAC es un proyecto independiente, adaptable a diferentes organizaciones que gestionen citas. No representa a dicha IPS, no es su producto oficial ni se desarrolla actualmente por encargo de una institución prestadora de salud.

El alcance actual es administrativo y operativo. No sustituye una historia clínica electrónica, un sistema de resultados diagnósticos, un ERP ni una plataforma contable. La API REST v1 incorpora una primera interfaz de autenticación para clientes externos. Las operaciones de agendamiento mediante API, las integraciones externas y el cliente móvil forman parte de la evolución prevista.

## Funcionalidades por rol

| Rol | Funcionalidades desarrolladas |
|---|---|
| **Administrador** | Panel de indicadores y actividad de citas; gestión de pacientes, profesionales, auxiliares, tipos de servicio y servicios; registro, listado, consulta, edición y gestión de estados de sedes; activación y desactivación de cuentas y gestión del estado operativo de profesionales; asignación de servicios a profesionales; consulta y gestión administrativa de citas. |
| **Auxiliar** | Panel operativo; creación, consulta y eliminación autorizada de agendas y disponibilidades; consulta y filtrado de citas; búsqueda por documento del paciente; consulta de información del paciente y confirmación de citas pendientes. |
| **Profesional de salud** | Panel de actividad diaria; calendario mensual, semanal y diario; consulta de citas asignadas, próxima cita y pacientes por atender; registro de una cita confirmada como realizada. |
| **Paciente** | Registro autónomo, verificación de correo y creación del perfil personal; panel personal; selección de tipo de servicio y servicio; consulta de horarios disponibles; agendamiento, historial y detalle de citas; modificación de observaciones, reprogramación y cancelación conforme a las reglas del negocio. |

Los cuatro roles cuentan con acceso a su perfil, cambio seguro de contraseña y un encabezado compartido que identifica al usuario autenticado y su rol. Las operaciones están sujetas a los permisos y validaciones de la aplicación. El desarrollo de una interfaz no implica que todos sus escenarios de autorización hayan sido validados.

### Gestión administrativa de sedes

El módulo de sedes permite al administrador registrar ubicaciones de atención, consultar su información, filtrar por nombre, ciudad, dirección y estado, y actualizar sus datos. El listado incorpora indicadores y paginación; la consulta individual muestra la cantidad de horarios asociados.

La edición reutiliza el formulario de registro, precarga los valores existentes y conserva los datos ingresados cuando se produce un error de validación. El acceso se realiza desde el listado o la vista de detalle.

La gestión de estados de sedes incorpora solicitudes de desactivación, bloqueo de nuevas disponibilidades, procesamiento de cierres pendientes, cancelación de citas elegibles y reactivación sin restauración de reservas canceladas. La lógica se concentra en servicios de aplicación y se complementa con tareas programadas.

### Registro y gestión de perfiles

El registro público crea una cuenta de paciente. Después de verificar su correo mediante OTP, el usuario puede completar su perfil desde el formulario de información personal, sin intervención administrativa. Se validan el tipo y número de documento, teléfono, dirección y ciudad; el documento es único y no puede modificarse desde el perfil una vez registrado. El rol, estado de cuenta y correo no son modificables mediante este formulario.

### Experiencia de usuario

- Identidad visual institucional y sistema de diseño basado en variables CSS.
- Portal público renovado con carrusel principal, accesos rápidos, catálogo visual de servicios e imágenes WebP.
- Componentes Blade reutilizables para tarjetas, métricas, estados, alertas, módulos y encabezados de página.
- Layouts y recursos compartidos; separación de estilos por responsabilidad.
- Interfaces compactas y responsive para los cuatro roles, incluyendo autenticación y perfil.
- Calendario interactivo del profesional con FullCalendar, disponible incluso sin citas registradas.
- Agendamiento con selectores dependientes, consulta asíncrona de disponibilidades y selección visual de horarios.

## Autenticación y seguridad

La aplicación utiliza autenticación por correo electrónico y contraseña, sesiones de Laravel y controles de acceso por rol. La renovación de seguridad incorpora flujos de códigos de un solo uso (OTP) para la verificación del correo, el restablecimiento de contraseña y el cambio de contraseña autenticado.

### Mecanismos desarrollados

| Área | Implementación |
|---|---|
| Identidad | Verificación de correo electrónico mediante OTP y controles de estado de cuenta. |
| Recuperación | Restablecimiento mediante OTP, con respuestas que buscan evitar la enumeración de cuentas. |
| Cambio de contraseña | Validación de la contraseña actual y verificación mediante OTP. |
| Protección de OTP | Códigos de seis dígitos, protección criptográfica mediante HMAC-SHA-256, expiración, uso único y vinculación al propósito y a la sesión. |
| Límites de uso | Control de frecuencia de solicitudes, intentos de verificación y tiempos de espera entre envíos. |
| Sesiones | Revocación de sesiones y rotación del token de recuerdo y revocación de tokens API y desafíos OTP pendientes en los flujos de seguridad correspondientes; cierre de sesión por POST con CSRF, invalidación de la sesión y regeneración del token CSRF. |
| Caché e historial | Middleware `PreventBackHistory` en el grupo `web`, cabeceras `Cache-Control: no-store` y protección JavaScript complementaria para la restauración de páginas (BFCache e historial de Livewire). |
| API | Laravel Sanctum, tokens personales con vigencia de siete días, autenticación Bearer y revocación del token actual. |
| Estado de cuenta | Middleware web y API para impedir el acceso de cuentas inactivas; verificación de correo exigida en recursos protegidos. |
| Cabeceras | Middleware `SecurityHeaders` para tipo de contenido, protección frente a marcos, política de referencia y permisos del navegador. |
| Persistencia | Registro de desafíos e intentos OTP; transacciones y bloqueos en operaciones críticas. |
| Interfaz y datos | Protección CSRF, validación del lado servidor y escape de contenido mediante Blade y manipulación segura del DOM donde corresponde. |

Los OTP tienen una vigencia de cinco minutos, un intervalo de reenvío de 60 segundos y límites de solicitudes e intentos por cuenta e IP. La emisión y verificación aplican controles de frecuencia; los códigos no se almacenan en texto plano.

La desactivación de cuentas y los cambios de credenciales revocan sesiones, tokens de acceso y desafíos pendientes según el flujo correspondiente. El estado de acceso de una cuenta profesional se mantiene separado de su estado operativo.

La configuración de correo y OTP se mantiene separada del código mediante variables de entorno y archivos de configuración. No deben publicarse claves, contraseñas, tokens, códigos OTP ni datos personales reales.

Estos mecanismos no constituyen una auditoría de seguridad, una certificación ni una garantía de cumplimiento normativo. La revisión de autorización, concurrencia, sesiones y protección de datos continúa siendo una prioridad antes del despliegue.

## API REST v1

La API está organizada bajo el prefijo `/api/v1`, con respuestas JSON, controladores específicos, validación de solicitudes, recursos de respuesta y autenticación mediante Laravel Sanctum. Constituye la base para un futuro cliente móvil y otras integraciones autorizadas.

| Método | Endpoint | Responsabilidad | Acceso |
|---|---|---|---|
| GET / HEAD | `/api/v1/health` | Comprobar disponibilidad de la API. | Público |
| POST | `/api/v1/tokens` | Autenticar y emitir un token personal. | Público, limitado |
| GET | `/api/v1/me` | Consultar la identidad autenticada. | Bearer, cuenta activa y verificada |
| DELETE | `/api/v1/tokens/current` | Revocar el token utilizado. | Bearer |

Los tokens tienen una vigencia de siete días. Las respuestas de autenticación no exponen contraseñas ni tokens de recuerdo. El endpoint de revocación devuelve `204 No Content` cuando la operación es satisfactoria.

### Límites de solicitudes

| Grupo | Límite |
|---|---|
| Público | 60 solicitudes por minuto por IP. |
| Autenticación | 30 por minuto por IP y 5 por minuto por combinación de correo e IP. |
| Autenticado | 60 por minuto por usuario. |

La API todavía no expone operaciones de registro, perfiles clínicos ni agendamiento. La política CORS restrictiva, la comprobación integral de cabeceras y la validación de límites detrás de proxies permanecen pendientes de consolidación. No se presenta como una API comercial ni multiinquilino.

## Reglas del negocio

### Agendamiento y disponibilidad

1. El paciente selecciona un tipo de servicio, un servicio y una disponibilidad.
2. El profesional debe estar habilitado para prestar el servicio solicitado mediante la relación `PERFILSERVICIO`.
3. La disponibilidad debe cumplir las condiciones de fecha, servicio, profesional y ocupación definidas por el sistema.
4. La cita conserva la relación con la agenda, de la cual se obtiene la información del profesional, sede y consultorio.
5. La sede, el profesional, el servicio y su asignación deben estar habilitados; los horarios vencidos u ocupados no se ofrecen como disponibles.
6. Las operaciones críticas utilizan transacciones, bloqueos y una nueva comprobación de disponibilidad antes de persistir la reserva. Oracle incorpora restricciones únicas para impedir la doble ocupación de horarios y la duplicación de agendas de un profesional en la misma fecha y hora de inicio.
7. Los horarios de agenda no se editan: se crean o eliminan conforme a las restricciones de ocupación y estado.

### Modificación y cancelación por el paciente

- Solo pueden modificarse o cancelarse citas en estado `Pendiente`, con al menos 24 horas de anticipación.
- Se permiten como máximo tres reprogramaciones por cita.
- `NUMREPROGRAMACIONES` aumenta únicamente al cambiar la disponibilidad asignada.
- Modificar exclusivamente las observaciones no consume una reprogramación.
- Las cancelaciones conservan el registro y su historial mediante un cambio de estado.

### Flujo operativo de citas

```mermaid
flowchart LR
    A[Pendiente] -->|Confirmación por auxiliar| B[Confirmada]
    B -->|Registro por profesional asignado| C[Realizada]
    A -->|Cancelación autorizada| D[Cancelada]
    A -->|Vencimiento sin confirmación| E[No asistió]
```

El flujo principal utiliza los estados `Pendiente`, `Confirmada`, `Realizada`, `Cancelada` y `NoAsistio` (No asistió en la interfaz). Las citas pendientes vencidas sin confirmación se procesan automáticamente. Las citas canceladas liberan el horario; los demás estados conservan su ocupación. Las transiciones se someten a las reglas y autorizaciones de cada operación.

### Gestión de sedes

- Las operaciones administrativas de sedes se reservan al rol `administrador`.
- Una sede nueva se registra con estado `Activo`.
- El registro y la edición comparten las mismas validaciones del lado servidor: nombre (80 caracteres), ciudad (100), dirección (60) y detalles (150), todos obligatorios.
- La actualización admite únicamente estos cuatro atributos. El identificador `idsede`, el estado `estadosede` y las relaciones con las agendas existentes se conservan.
- La edición se destina a corregir o actualizar la información de la ubicación. Como las citas consultan la sede relacionada con la agenda, cambiar la dirección puede modificar la información visible de citas históricas y futuras.
- Para un traslado físico se recomienda registrar una nueva sede.
- Los estados operativos son `Activo`, `Pendiente` e `Inactivo`. Una solicitud de cierre bloquea nuevas reservas y disponibilidades en la sede.
- Las citas confirmadas y las pendientes próximas que no cumplen el plazo de 24 horas impiden finalizar el cierre mientras sigan siendo bloqueantes. Las citas pendientes elegibles se cancelan cuando procede la desactivación definitiva.
- La reactivación no restaura citas canceladas; el paciente debe gestionar una nueva reserva.

### Gestión de profesionales y cuentas

- El estado operativo del profesional (`Activo`, `Pendiente`, `Inactivo`) es independiente del estado de acceso de su cuenta.
- Un profesional pendiente de desactivación no recibe nuevas reservas ni agendas; puede finalizar citas confirmadas si conserva acceso autorizado.
- El cierre definitivo espera la resolución de citas bloqueantes y cancela las pendientes elegibles conforme al plazo de 24 horas.
- La reactivación conserva las asignaciones de servicios y no restaura citas canceladas.
- La desactivación de una cuenta revoca sus credenciales; no equivale por sí misma a cancelar sus citas.

### Automatización y notificaciones

- `sigac:citas-inasistencias`: procesa citas pendientes vencidas sin confirmación.
- `sigac:procesar-desactivaciones`: revisa solicitudes pendientes de cierre de sedes y profesionales.
- Ambos comandos se programan cada minuto con protección frente a ejecuciones solapadas.
- Las cancelaciones derivadas de cierres generan trabajos de notificación en la cola `notificaciones`, persistidos en la misma transacción de base de datos que el cambio de estado.
- El trabajador procesa el correo de forma asíncrona, con reintentos ante fallos. La entrega SMTP no ofrece una garantía de envío exactamente una vez.
- El agendamiento genera dos trabajos independientes: uno para el paciente y otro para el profesional asignado. Los mensajes incluyen referencia, servicio, fecha, hora y sede.
- La reprogramación con el mismo profesional genera dos trabajos; si cambia el profesional, genera tres: paciente, profesional anterior y nuevo profesional. El profesional anterior recibe un aviso de retirada sin conocer la nueva programación.
- El paciente recibe la programación anterior y nueva, así como el número de reprogramaciones realizadas y disponibles. Editar únicamente observaciones no genera estos avisos.
- Los trabajos de agendamiento y reprogramación se persisten en la misma transacción que la cita, mediante la cola de base de datos en la misma conexión. Un fallo al registrar los trabajos revierte la operación; un fallo SMTP posterior no revierte la cita.
- Los trabajos comprueban la vigencia de la asignación y las condiciones del destinatario antes de enviar. Las retiradas se evalúan de forma diferenciada para no descartar indiscriminadamente los avisos de profesionales anteriores. No se elimina por completo la posibilidad de cambios concurrentes durante el envío.

## Arquitectura y organización

SIGAC se desarrolla como una aplicación web Laravel de arquitectura monolítica, organizada por responsabilidades y contextos funcionales. La presentación utiliza Blade, Livewire y Volt; la lógica de aplicación se distribuye entre controladores, servicios y componentes, y la persistencia utiliza Eloquent con Oracle mediante Yajra OCI8.

```mermaid
flowchart TD
    U[Usuarios y navegador] --> P[Blade / Livewire / Bootstrap / JavaScript]
    P --> R[Rutas web y controles de acceso]
    A[Clientes API] --> V[API REST v1 / Sanctum]
    R --> C[Controladores y componentes Livewire]
    V --> C
    C --> S[Servicios de aplicación y seguridad]
    C --> M[Modelos Eloquent]
    T[Scheduler / comandos Artisan] --> S
    S --> M
    M --> O[(Oracle Database)]
    S --> Q[Cola de trabajos en base de datos]
    Q --> O
    Q --> W[Trabajador de notificaciones]
    W --> N[Notificaciones y correo]
```

### Estructura principal

```text
app/
├── Console/Commands/
├── Http/Controllers/
│   ├── Admin/
│   ├── Api/V1/
│   ├── Auxiliar/
│   ├── Paciente/
│   └── Profesional/
├── Http/Middleware/
├── Http/Requests/Api/V1/
├── Http/Resources/Api/V1/
├── Jobs/
├── Livewire/
├── Models/
├── Notifications/
└── Services/
    ├── Citas/
    ├── Profesionales/
    ├── Profile/
    ├── Security/
    └── Sedes/
config/
├── mail.php
└── otp.php
database/
├── migrations/
└── sistemaagendamiento.sql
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
| `routes/web.php` | Rutas administrativas, incluyendo `admin.sedes.edit` (GET) y `admin.sedes.update` (PUT), con resolución de la sede mediante Route Model Binding. |
| `resources/views/admin/sedes/` | Vistas de listado, detalle, registro y edición; formulario reutilizable en `partials/form.blade.php`. |

La edición reutiliza los componentes Blade, los layouts y los estilos del sistema de diseño existente. No requiere nuevas tablas ni cambios en la clave primaria de la sede.

### Servicios de aplicación y automatización

| Componente | Responsabilidad |
|---|---|
| `GestionCitasService` | Agendamiento, reprogramación y cancelación transaccional. |
| `DisponibilidadService` | Consulta y bloqueo de disponibilidades. |
| `InasistenciaCitasService` | Procesamiento de citas vencidas sin confirmación. |
| `GestionSedesService`, `BloqueoSedesService` | Gestión operativa y bloqueos de sedes. |
| `GestionProfesionalesService`, `BloqueoProfesionalesService` | Gestión operativa y bloqueos de profesionales. |
| `DesactivacionCitasService` | Cancelación asociada a cierres y registro de trabajos de notificación. |
| `ProfileService` | Consulta, actualización y creación autónoma del perfil de paciente. |
| `AuthenticationService` | Autenticación y emisión de tokens API. |
| `AccountSecurityService`, `CredentialRevocationService`, `PasswordSecurityService` | Estado de cuentas, revocación de credenciales y flujos de contraseña. |
| `EnviarNotificacionCitaCancelada` | Trabajo asíncrono de correo de cancelación. |
| `EnviarNotificacionCitaAgendada` | Trabajos independientes de confirmación de reserva para paciente y profesional. |
| `EnviarNotificacionCitaReprogramada` | Avisos de cambio de programación, nueva asignación y retirada de agenda. |

La lógica de notificaciones se integra en los servicios de aplicación y puede reutilizarse desde futuros controladores de la API sin duplicar las reglas en Flutter. Los trabajos actuales dependen de los modelos de SIGAC; no constituyen todavía un paquete independiente.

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

El encabezado privado se centraliza en `resources/views/partials/dashboard-header.blade.php`, reutilizado por los parciales de los diferentes layouts. Los componentes de negocio y presentación se mantienen dentro de una misma aplicación; no se atribuye al proyecto una arquitectura de microservicios ni una infraestructura distribuida. La API REST v1 comparte la lógica y persistencia de la aplicación monolítica.

## Modelo de datos

Oracle Database es el motor principal. El modelo relacional representa usuarios, perfiles, servicios, sedes, disponibilidades y citas, además de los registros asociados a la seguridad OTP.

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
```

Este esquema es conceptual y no sustituye el modelo físico ni sus cardinalidades. La base de datos también contempla entidades de órdenes de laboratorio (`ORDENLABORATORIO`, `ORDENLABORATORIOSERVICIO`); su existencia no implica que esté implementada una plataforma de gestión clínica o resultados diagnósticos.

### Integridad y concurrencia en Oracle

| Restricción o índice | Propósito |
|---|---|
| `UQ_CITA_HORARIO_OCUPADO` | Impedir más de una cita no cancelada por horario mediante un índice único basado en expresión. |
| `UQ_AGENDA_PROF_FECHA_HORA` | Impedir duplicar la fecha y hora de inicio de agenda de un profesional, incluso entre sedes. |
| `CK_AGENDA_FECHA_NORMALIZADA` | Exigir que la fecha de agenda no incluya una hora distinta de medianoche. |
| `CHK_SEDE_ESTADO`, `CHK_PROF_ESTADO`, `CHK_CITA_ESTADO` | Restringir los estados operativos a los valores definidos. |

El índice de agenda protege coincidencias exactas de inicio, no intervalos arbitrarios de duración. Las restricciones complementan los bloqueos y transacciones de los servicios. Las tablas de sesiones, tokens y trabajos permiten persistir credenciales y procesos asíncronos.

El script `database/sistemaagendamiento.sql` y las migraciones deben revisarse conjuntamente al preparar el esquema de desarrollo.

## Tecnologías

| Capa | Tecnología |
|---|---|
| Backend | PHP 8.5, Laravel 13 |
| API | REST v1, JSON, Laravel Sanctum |
| Automatización | Laravel Scheduler, Artisan y colas de base de datos |
| ORM y conexión | Eloquent, Yajra Laravel OCI8, extensión PHP OCI8 |
| Base de datos | Oracle Database XE 21c (entorno de desarrollo) |
| Presentación | Blade, Livewire, Livewire Volt |
| Frontend | HTML5, CSS3, JavaScript, Bootstrap 5, Bootstrap Icons |
| Calendario | FullCalendar |
| Correo | Laravel Notifications y transporte de correo configurable |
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

- PHP compatible con las restricciones de `composer.json`, Composer y extensión OCI8 habilitada.
- Oracle Database y cliente Oracle compatible con OCI8.
- Node.js, npm y Git.
- Un servicio de correo de desarrollo para probar los flujos OTP.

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

Configurar la conexión Oracle según las variables reconocidas por el proyecto. Ejemplo orientativo, sin credenciales reales:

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

Revisar `.env.example` y la configuración de conexión para determinar el nombre del servicio Oracle y los parámetros específicos del controlador. Utilizar un usuario de desarrollo con los permisos necesarios, no una cuenta administrativa de producción.

### 4. Preparar la base de datos

Revisar `database/sistemaagendamiento.sql` y las migraciones existentes antes de ejecutarlos. Preparar un esquema de desarrollo dedicado, evitando recrear objetos ya existentes. Las migraciones OTP incorporan las tablas de desafíos e intentos y requieren las dependencias de esquema correspondientes.

```bash
php artisan migrate:status
```

Aplicar únicamente las migraciones pendientes que correspondan al esquema, una vez revisadas. No ejecutar `migrate:fresh`, `db:wipe` ni comandos destructivos sobre una base de datos Oracle que contenga información necesaria.

### 5. Configurar correo y OTP

- Revisar `.env.example`, `config/mail.php`, `config/services.php` y `config/otp.php`.
- Configurar un transporte de correo de desarrollo (por ejemplo, Mailpit) o un proveedor autorizado.
- Generar una clave OTP aleatoria e independiente y configurarla mediante la variable de entorno `OTP_SECRET`, declarada en `.env.example` y utilizada por `config/otp.php`. No reutilizar claves ni publicar sus valores.

Para generar 32 bytes aleatorios representados en hexadecimal:

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Comprobar que el transporte de correo funcione antes de probar registro, recuperación o cambio de contraseña. Mantener `.env` fuera del repositorio.

### 6. Configurar procesos automatizados

Revisar la configuración de sesiones, caché y colas de base de datos, y comprobar que las tablas correspondientes existan en el esquema dedicado. La cola de notificaciones debe utilizar la misma conexión de base de datos que las operaciones transaccionales.

En terminales independientes:

```bash
php artisan schedule:work
```

```bash
php artisan queue:work database --queue=notificaciones --tries=3 --timeout=30 -v
```

Comprobar las tareas registradas con `php artisan schedule:list`. Los procesos deben permanecer activos durante la demostración. Para un despliegue permanente se requiere supervisión de trabajadores y una configuración de scheduler adecuada al entorno.

### 7. Compilar y ejecutar

```bash
npm run build
php artisan serve
```

Abrir la URL indicada por Artisan (habitualmente `http://127.0.0.1:8000`). También es posible utilizar Laragon, configurando el directorio público de Laravel como raíz web.

## Ejecución con Docker

La infraestructura conserva una arquitectura monolítica de aplicación con procesos independientes. Docker Compose coordina cuatro contenedores; Oracle XE 21c permanece en el host Windows y Cloudflare se ejecuta fuera de Docker. No se trata de microservicios.

```mermaid
flowchart TD
    U[Usuarios y clientes API] --> CF[Cloudflare Tunnel HTTPS]
    CF --> H[Host Windows puerto 8082]
    subgraph D[Docker Compose]
        N[Nginx] -->|FastCGI 9000| A[Laravel PHP-FPM]
        W[Worker de notificaciones]
        S[Scheduler]
    end
    H --> N
    A --> O[(Oracle XE 21c en el host)]
    W --> O
    S --> O
    W --> M[Transporte SMTP]
```

| Servicio | Responsabilidad |
|---|---|
| `app` | Laravel, PHP-FPM y OCI8; ejecución de solicitudes web y API. |
| `nginx` | Recursos estáticos y envío de solicitudes PHP a `app:9000`; puerto publicado únicamente en `127.0.0.1:8082`. |
| `worker` | Procesamiento de la cola `notificaciones`, tres intentos, timeout de 30 segundos y reciclaje periódico. |
| `scheduler` | Ejecución de tareas programadas de inasistencias y desactivaciones. |

Los tres procesos Laravel comparten la imagen de aplicación, la configuración de entorno y un volumen de almacenamiento. Las sesiones, caché y cola utilizan Oracle en el entorno validado. Los servicios emplean una red bridge y política de reinicio `unless-stopped`. El worker y scheduler se habilitan mediante el perfil `background`.

### Construcción de imágenes

Requisitos: Docker Desktop con contenedores Linux, Oracle XE accesible desde Docker y archivos Oracle Instant Client Basic y SDK para Linux x86-64 compatibles con la extensión OCI8. Obtener los archivos de Oracle conforme a sus condiciones de licencia y ubicarlos como `docker/php/oracle/instantclient-basic.zip` y `docker/php/oracle/instantclient-sdk.zip`. No se incluyen en Git.

Desde la raíz del repositorio, en PowerShell:

```powershell
docker build -f docker/php/Dockerfile -t sigac-php:local .
if ($LASTEXITCODE -ne 0) { throw 'Fallo imagen base' }
docker build --target application -f docker/app/Dockerfile -t sigac-app:local .
if ($LASTEXITCODE -ne 0) { throw 'Fallo imagen de aplicacion' }
docker build --target web -f docker/app/Dockerfile -t sigac-nginx:local .
if ($LASTEXITCODE -ne 0) { throw 'Fallo imagen web' }
```

La imagen base incorpora OCI8; la construcción multietapa compila los recursos frontend con Node y Vite, instala dependencias PHP sin paquetes de desarrollo y copia los recursos públicos a Nginx. La configuración de Livewire se conserva en el repositorio, sin depender de modificaciones locales en `vendor`.

### Configuración y arranque

Preparar `.env.docker` de forma privada a partir de la configuración del proyecto, sin sobrescribir `.env`. Debe incluir una clave de aplicación válida, credenciales Oracle, configuración OTP y transporte de correo. Para una instalación nueva, generar una clave propia; para continuar una instalación existente, preservar su clave de forma segura. Ejemplo parcial del entorno local validado:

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

Adaptar el servicio Oracle al esquema disponible y verificar previamente las tablas requeridas. No ejecutar migraciones destructivas ni iniciar trabajadores duplicados en Windows contra la misma cola. Mantener Oracle activo en el host.

```powershell
docker compose config --quiet
if ($LASTEXITCODE -ne 0) { throw 'Configuracion invalida' }
docker compose --profile background up -d
docker compose --profile background ps
curl.exe -i http://127.0.0.1:8082/up
curl.exe -i http://127.0.0.1:8082/api/v1/health
docker compose exec worker php artisan queue:failed
docker compose logs --tail 50 worker scheduler
```

Para actualizar el código, reconstruir las imágenes de aplicación y web, comprobar el éxito de ambas construcciones y ejecutar `docker compose --profile background up -d --force-recreate`. No es necesario reconstruir la imagen base salvo cambios en sus dependencias. Para detener los cuatro servicios, utilizar `docker compose --profile background stop`.

### Acceso HTTPS de demostración

Con `cloudflared` instalado en el host, iniciar un túnel temporal hacia `http://127.0.0.1:8082`. Configurar `APP_URL` con la dirección HTTPS asignada y `SESSION_SECURE_COOKIE=true` en `.env.docker`; recrear los procesos Laravel y reiniciar Nginx. Realizar la autenticación mediante HTTPS.

La configuración actual de proxies reconoce el gateway observado de Docker (`172.18.0.1`) y el encabezado `X-Forwarded-Proto`. Esto corrige la generación de recursos y enlaces HTTPS, pero es una decisión temporal dependiente de la red local. No se confía en `X-Forwarded-For` en esta configuración; los límites por IP pueden agrupar visitantes bajo el gateway. Quedan pendientes el aislamiento del proxy, la validación de encabezados falsificados y la identificación fiable del cliente. Utilizar únicamente datos ficticios en la demostración. No publicar la URL temporal como dirección permanente ni presentar este entorno como producción.

## Pruebas y calidad

El proyecto incorpora pruebas unitarias y de funcionalidad para autenticación, OTP, perfiles, autorización, revocación de credenciales, API REST v1, disponibilidad, agendamiento, estados de sedes y profesionales, inasistencias y notificaciones de cancelación, agendamiento y reprogramación.

**Última ejecución local reportada (5 de diciembre de 2026, rama `infraestructura/docker`, Windows):**

| Indicador | Resultado |
|---|---:|
| Pruebas superadas | 404 de 404 |
| Aserciones | 1644 |
| Fallos | 0 |
| Duración | No consignada para esta ejecución |

### Pruebas de perfiles, seguridad y API

La suite incluye 18 casos específicos del servicio de creación de perfiles y 11 pruebas funcionales del perfil, incluidas las interacciones con Volt. Se comprueba la creación autónoma, los campos obligatorios, documentos duplicados, inmutabilidad del documento, restricciones de cuenta y atributos no autorizados. Las pruebas de API cubren autenticación, acceso al usuario y revocación de tokens.

### Pruebas específicas sobre Oracle

Se completaron diez escenarios de concurrencia en el entorno Oracle de desarrollo, con comprobaciones de bloqueo, confirmación y reversión de transacciones:

| Escenario | Operación validada |
|---|---|
| CONC-001 / 002 | Reservas concurrentes con confirmación o reversión de la primera transacción. |
| CONC-003 | Restricciones únicas y normalización de fechas. |
| CONC-004 | Reprogramaciones concurrentes. |
| CONC-005 / 006 | Reservas frente al cierre de sedes o profesionales. |
| CONC-007 / 008 | Cancelación frente a confirmación; confirmación frente a inasistencia. |
| CONC-009 | Cierres simultáneos de sede y profesional sin duplicar cancelaciones ni trabajos. |
| CONC-010 | Agendas concurrentes del mismo profesional en diferentes sedes. |

Estas comprobaciones complementan la suite automatizada; no constituyen una prueba de carga ni una certificación de todas las operaciones HTTP.

### Pruebas de automatización

Se verificó el registro de tareas programadas, el procesamiento de inasistencias, los cierres pendientes, la repetición de procesos sin duplicar sus efectos y la recuperación del trabajador de correo ante una indisponibilidad temporal del transporte. Se añadieron pruebas de persistencia de trabajos, rollback, destinatarios, vigencia de asignaciones y reprogramación sin cambio de horario. Se comprobó manualmente la entrega de correos reales de agendamiento y reprogramación, incluidos los cambios de profesional y los enlaces HTTPS, en el entorno de demostración. Se verificaron los cuatro contenedores, las tareas programadas y la ausencia de trabajos fallidos durante la validación reportada. La estabilidad prolongada del proveedor, la entrega exactamente una vez y la suite completa dentro de Linux permanecen pendientes.

### Validación complementaria

La prueba exploratoria del retroceso después del cierre de sesión fue satisfactoria en el navegador utilizado durante el desarrollo. La navegación de Livewire se conserva. La validación en múltiples pestañas y otros navegadores, y las pruebas funcionales integrales de extremo a extremo de los cuatro roles continúan pendientes. Se realizaron validaciones manuales de los módulos principales y comprobaciones específicas de concurrencia sobre Oracle.

Antes de ejecutar la suite, comprobar que el entorno de pruebas utiliza una base de datos aislada (por ejemplo, SQLite en memoria para las pruebas compatibles) y nunca el esquema Oracle de desarrollo o producción con información que deba conservarse. SQLite no sustituye las pruebas específicas de Oracle, sus restricciones ni su comportamiento de bloqueo.

```bash
php artisan test
php artisan view:clear
php artisan view:cache
php artisan route:list
```

La compilación de vistas y las pruebas automatizadas deben complementarse con pruebas en navegador: autenticación y OTP, autorización por rol, gestión de agendas, disponibilidad y reprogramación, confirmación y realización de citas, navegación y responsive.

Los resultados corresponden a la ejecución local indicada; no equivalen a un porcentaje de cobertura del código, a una auditoría de seguridad ni a una garantía de funcionamiento en producción.

## Estado y hoja de ruta

### Avances desarrollados

- [x] Autenticación, sesiones y acceso por roles.
- [x] Verificación de correo, recuperación y cambio de contraseña mediante OTP.
- [x] Gestión del perfil y actualización de información personal.
- [x] Gestión de pacientes, profesionales, auxiliares, tipos de servicio y servicios.
- [x] Asignación de servicios a profesionales y gestión de agendas.
- [x] Agendamiento, consulta, reprogramación y cancelación de citas del paciente.
- [x] Panel operativo del auxiliar, búsqueda por documento y confirmación de citas.
- [x] Panel profesional, calendario y registro de atenciones realizadas.
- [x] Panel administrativo con indicadores y actividad de citas.
- [x] Registro, listado, consulta y edición de sedes con formularios reutilizables y validaciones compartidas.
- [x] Sistema de diseño compartido, encabezados unificados y renovación responsive.
- [x] Incorporación de pruebas automatizadas de seguridad OTP.
- [x] Protección contra la reutilización de respuestas privadas en caché y revalidación complementaria del historial tras el logout.
- [x] Gestión de estados operativos de sedes y profesionales y separación del estado de cuenta.
- [x] Consolidación de servicios de disponibilidad, citas y seguridad.
- [x] Restricciones de integridad y diez escenarios de concurrencia sobre Oracle.
- [x] Procesamiento automático de inasistencias y desactivaciones pendientes.
- [x] Notificaciones de cancelación mediante cola transaccional y reintentos.
- [x] API REST v1 con Sanctum, revocación y límites de solicitudes.
- [x] Creación autónoma del perfil de paciente después de verificar el correo.
- [x] Regresión local de 404 pruebas y 1644 aserciones.
- [x] Renovación del portal público y consolidación de estilos compartidos.
- [x] Infraestructura Docker con cuatro servicios y conexión OCI8 a Oracle externo.
- [x] Notificaciones transaccionales de agendamiento y reprogramación.
- [x] Validación funcional del acceso HTTPS temporal y entrega de correos en Docker.

Las marcas representan trabajo desarrollado, no una certificación de que todos los escenarios funcionan en producción.

### Próximo hito: SIGAC 1.0 (objetivo diciembre de 2026)

- [ ] Consolidar la versión de presentación en `main` y verificar la regresión posterior a la integración.
- [ ] Validar el flujo completo de registro, OTP, creación de perfil y agendamiento en navegador.
- [ ] Revisar la navegación del paciente sin perfil y las restricciones de acceso a reservas.
- [ ] Consolidar la política CORS, comprobar las cabeceras de seguridad y los límites de solicitudes detrás de proxies.
- [ ] Consolidar la estabilidad prolongada del correo transaccional y la trazabilidad de entrega.
- [ ] Ejecutar la suite completa en un entorno Linux aislado de Oracle y de los volúmenes de desarrollo.
- [ ] Consolidar la configuración de proxies, cookies y límites por IP; revisar la seguridad de las imágenes.
- [ ] Completar pruebas integrales de roles, sesiones, múltiples navegadores y pestañas.
- [ ] Completar manuales, evidencias académicas y procedimientos reproducibles de instalación.
- [ ] Preparar el entorno de demostración del 7 de diciembre con datos ficticios y configuración segura.

### Evolución prevista para 2027

| Iniciativa | Alcance previsto |
|---|---|
| Cliente móvil | Flutter sobre la API REST v1 y Sanctum existentes; ampliación de endpoints de registro, perfiles y agendamiento, reutilizando servicios de negocio. |
| Evolución de notificaciones | Recordatorios, cancelaciones voluntarias notificadas, canales push y evaluación de un módulo reutilizable independiente. |
| Infraestructura | Evaluar Oracle contenerizado, túnel integrado, pruebas Linux reproducibles y despliegue permanente. |
| Integración y multiinquilinato | Evaluar aislamiento de datos por organización y evolución de la API para sistemas externos; estudiar PostgreSQL como alternativa de persistencia. |
| Facturación electrónica | Evaluación e integración de Factus, con análisis de requisitos, trazabilidad y pruebas en sandbox. |
| Órdenes médicas | Evaluar la viabilidad y condiciones de acceso a servicios de validación de órdenes, incluido MIPRES cuando resulte aplicable. |
| Asistente conversacional | Evaluación de modelos de lenguaje, preferentemente locales, con límites de acceso, privacidad y validación de respuestas. |

Estas iniciativas no son funcionalidades terminadas ni forman parte de una oferta comercial vigente. Su desarrollo depende de requisitos, permisos, viabilidad técnica y validación de seguridad.

## Documentación y autoría

La documentación técnica y académica se organiza en [`docs/`](docs/). Comprende o contempla ingeniería de requisitos, casos de uso, modelos de datos, diagramas UML, reglas de negocio, decisiones técnicas, pruebas y manuales de operación. Debe mantenerse sincronizada con el código.

### Historias de usuario y gestión del proyecto

Los siguientes recursos complementan la documentación académica de SIGAC y permiten consultar las historias de usuario y su organización en el tablero Kanban.

| Recurso | Descripción | Enlace |
|---|---|---|
| Historias de usuario | Documentación de las historias de usuario del proyecto. | [Consultar documento en Google Docs](https://docs.google.com/document/d/1AsjReJVGb4vNMA1FZHmlLfTLKmNI_4RR/edit?rtpof=true&tab=t.0) |
| Tablero Kanban | Tablero de gestión y seguimiento de las historias de usuario en Miro. | [Consultar tablero Kanban en Miro](https://miro.com/app/board/uXjVELvE43Y=/) |

El acceso a estos recursos está sujeto a los permisos configurados en cada plataforma.

### Versionamiento y autoría

El proyecto utiliza Git y GitHub para registrar cambios y revisar integraciones. Se recomienda conservar commits coherentes, evitar archivos sensibles y verificar las modificaciones antes de integrarlas en `main`.

**Desarrollador:** Andersson Esteban Peña Romero.

**Contexto académico:** Tecnólogo en Análisis y Desarrollo de Software, Servicio Nacional de Aprendizaje (SENA), Centro de Gestión Administrativa y Fortalecimiento Empresarial (CEGAFE), Regional Boyacá.

**Repositorio:** [andesteban09-eng/sistemaAgendamiento](https://github.com/andesteban09-eng/sistemaAgendamiento).

El origen académico no implica que el SENA o la organización utilizada como caso de estudio sean propietarios, clientes o responsables del producto.

### Licencia

La licencia de distribución está pendiente de definición. La disponibilidad del repositorio no constituye por sí sola una autorización general de reutilización, modificación o distribución del código.
