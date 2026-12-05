# SIGAC

### Sistema de Gestión y Agendamiento de Citas

![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel)
![PHP](https://img.shields.io/badge/PHP-8.5-777BB4?logo=php)
![Oracle](https://img.shields.io/badge/Oracle-XE_21c-F80000?logo=oracle)
![Livewire](https://img.shields.io/badge/Livewire-Volt-FB70A9)
![API](https://img.shields.io/badge/REST_API-v1-blue)
![Status](https://img.shields.io/badge/Status-Active_Development-green)

## Descripción

SIGAC es un sistema de software orientado a la gestión de pacientes, profesionales de salud, sedes, servicios, disponibilidad y agendamiento de citas médicas.

El proyecto busca centralizar y automatizar los procesos de agendamiento, garantizando la integridad de la información, la aplicación consistente de las reglas de negocio y el acceso controlado a los recursos del sistema.

SIGAC se desarrolla como proyecto académico del programa de Análisis y Desarrollo de Software del Servicio Nacional de Aprendizaje (SENA), Colombia, con una visión de evolución hacia una plataforma de servicios integrables mediante API REST.

## Objetivos

- Centralizar la gestión de citas y disponibilidad.
- Facilitar el agendamiento autónomo de los pacientes.
- Prevenir reservas duplicadas y conflictos de horarios.
- Automatizar procesos operativos y notificaciones.
- Proteger la información y las credenciales de los usuarios.
- Separar las reglas de negocio de las interfaces de usuario.
- Facilitar futuras integraciones con aplicaciones externas.

## Tecnologías

| Componente | Tecnología |
|---|---|
| Backend | PHP 8.5 / Laravel 13 |
| Frontend | Blade, Livewire, Volt |
| Interfaz | Bootstrap 5, JavaScript, CSS |
| Base de datos | Oracle Database XE 21c |
| Integración Oracle | Yajra Laravel OCI8 |
| API | REST API v1 |
| Autenticación API | Laravel Sanctum |
| Procesamiento asíncrono | Laravel Queues |
| Automatización | Laravel Task Scheduling |
| Correo transaccional | SMTP configurable |
| Pruebas | Pest / PHPUnit |
| Base de datos de pruebas | SQLite |
| Control de versiones | Git / GitHub |
| Servidor de desarrollo | Apache / Laragon |

## Arquitectura

SIGAC utiliza una arquitectura modular basada en la separación de responsabilidades.

```mermaid
flowchart TD
    WEB[Aplicación web]
    API[REST API v1]
    MOBILE[Cliente móvil futuro]

    MOBILE -.-> API
    WEB --> MW[Middleware y autorización]
    API --> MW
    MW --> CTRL[Controladores y componentes Volt]
    CTRL --> SVC[Servicios de aplicación y negocio]
    SVC --> ORM[Modelos Eloquent]
    ORM --> DB[(Oracle Database)]

    SCHED[Task Scheduler] --> SVC
    SVC --> QUEUE[Database Queue]
    QUEUE --> WORKER[Queue Worker]
    WORKER --> MAIL[Proveedor SMTP]
```

Las reglas de negocio se concentran progresivamente en servicios reutilizables, evitando su duplicación entre controladores y futuras interfaces de consumo.

## Roles del sistema

| Rol | Responsabilidades |
|---|---|
| Paciente | Gestionar su perfil, consultar disponibilidad, agendar, reprogramar y cancelar citas. |
| Auxiliar | Gestionar agendas, citas y confirmación de llegada de pacientes. |
| Profesional de salud | Consultar su agenda y gestionar la atención de citas asignadas. |
| Administrador | Gestionar usuarios, profesionales, auxiliares, pacientes, sedes, servicios y estados operativos. |

## Funcionalidades

### Gestión de cuentas

- Registro autónomo de pacientes.
- Verificación de correo electrónico mediante OTP.
- Inicio y cierre de sesión.
- Recuperación y cambio seguro de contraseña.
- Gestión y actualización de perfiles.
- Activación y desactivación de cuentas.
- Revocación de credenciales.

### Gestión administrativa

- Administración de pacientes.
- Administración de profesionales de salud.
- Administración de auxiliares.
- Gestión de sedes.
- Gestión de tipos de servicio y servicios.
- Asignación de servicios a profesionales.
- Control independiente de estados operativos y estados de cuenta.

### Agendamiento

- Creación de horarios disponibles.
- Consulta de disponibilidad por servicio.
- Validación de disponibilidad de sedes y profesionales.
- Agendamiento de citas.
- Reprogramación y cancelación.
- Confirmación de llegada.
- Registro de atención realizada.
- Procesamiento automático de inasistencias.
- Prevención de reservas duplicadas.

## Reglas de negocio

### Ciclo de vida de una cita

```mermaid
stateDiagram-v2
    [*] --> Pendiente
    Pendiente --> Confirmada
    Pendiente --> Cancelada
    Pendiente --> NoAsistio
    Confirmada --> Realizada
    Realizada --> [*]
    Cancelada --> [*]
    NoAsistio --> [*]
```

Las transiciones están condicionadas por el estado de la cita, la autorización del usuario y las restricciones temporales correspondientes.

### Reprogramación y cancelación

- Las citas deben encontrarse en estado pendiente.
- Las modificaciones requieren una anticipación mínima de 24 horas.
- Se permite un máximo de tres reprogramaciones.
- La disponibilidad se comprueba nuevamente dentro de la transacción.
- Las citas canceladas liberan el horario correspondiente.

### Desactivación operativa

Las sedes y los profesionales cuentan con estados operativos independientes:

- Activo.
- Pendiente.
- Inactivo.

Una solicitud de desactivación bloquea nuevas reservas cuando corresponde.

Las citas confirmadas y las citas pendientes próximas a realizarse pueden impedir la desactivación definitiva. Una vez resueltas las condiciones bloqueantes, el sistema procesa automáticamente la desactivación y cancela las citas futuras que correspondan.

La reactivación no restaura citas previamente canceladas.

## Seguridad

SIGAC incorpora mecanismos de seguridad en diferentes capas de la aplicación.

### Autenticación y autorización

- Contraseñas almacenadas mediante hashing.
- Protección de rutas mediante middleware.
- Autorización basada en roles.
- Validación de propiedad de recursos.
- Restricción de acceso para cuentas inactivas.
- Verificación obligatoria de correo electrónico.
- Protección CSRF en la aplicación web.
- Control de almacenamiento en caché de respuestas sensibles.

### Seguridad OTP

- Códigos de seis dígitos.
- Almacenamiento protegido mediante hashing.
- Expiración de cinco minutos.
- Intervalo mínimo de reenvío de 60 segundos.
- Máximo de cinco intentos por código.
- Límites acumulados por usuario y dirección IP.
- Vinculación del código con el usuario, propósito y sesión.
- Revocación de códigos anteriores.
- Consumo único del código verificado.
- Protección frente a solicitudes concurrentes.

### Revocación de credenciales

Las operaciones sensibles, como la desactivación de cuentas y el cambio o recuperación de contraseña, pueden revocar:

- Sesiones web.
- Tokens de acceso de la API.
- Tokens de persistencia de sesión.
- Desafíos OTP pendientes.

Las operaciones críticas de seguridad se ejecutan mediante transacciones de base de datos.

## API REST v1

SIGAC incorpora una API REST versionada, diseñada para facilitar la integración con clientes externos.

### Endpoints implementados

| Método | Endpoint | Descripción |
|---|---|---|
| GET | `/api/v1/health` | Estado del servicio |
| POST | `/api/v1/tokens` | Emisión de token de acceso |
| GET | `/api/v1/me` | Información del usuario autenticado |
| DELETE | `/api/v1/tokens/current` | Revocación del token actual |

### Ejemplo de respuesta del servicio

```json
{
    "status": "ok",
    "service": "SIGAC API",
    "version": "v1"
}
```

### Seguridad de la API

- Autenticación mediante Bearer Token.
- Laravel Sanctum.
- Tokens almacenados mediante hashing.
- Expiración de tokens de siete días.
- Revocación individual por dispositivo.
- Validación del estado y verificación de la cuenta.
- Limitación de solicitudes públicas y autenticadas.
- Exclusión de atributos sensibles en las respuestas.

La API se encuentra en desarrollo. Los endpoints de gestión de citas y demás recursos de negocio forman parte de su evolución prevista.

## Integridad y concurrencia

SIGAC utiliza mecanismos de control tanto en la aplicación como en Oracle Database.

- Transacciones de base de datos.
- Bloqueos pesimistas mediante `lockForUpdate()`.
- Validación de disponibilidad dentro de transacciones.
- Restricciones de unicidad.
- Índices únicos basados en funciones de Oracle.
- Normalización de fechas de agenda.
- Reintentos transaccionales en operaciones seleccionadas.
- Validación de estados operativos.

Se han realizado pruebas manuales de concurrencia sobre Oracle para evaluar reservas simultáneas, reprogramaciones, cancelaciones, desactivaciones y conflictos de horarios.

## Automatización de procesos

Laravel Task Scheduling permite ejecutar periódicamente procesos de negocio sin intervención manual.

```bash
php artisan sigac:citas-inasistencias
php artisan sigac:procesar-desactivaciones
```

Estos procesos permiten:

- Identificar citas pendientes vencidas.
- Registrar automáticamente inasistencias.
- Procesar desactivaciones operativas pendientes.
- Preservar los estados históricos.
- Evitar modificaciones repetidas innecesarias.

## Notificaciones transaccionales

SIGAC utiliza una infraestructura de correo configurable mediante SMTP.

Los correos están destinados exclusivamente a operaciones transaccionales:

- Verificación de correo electrónico.
- Recuperación de contraseña.
- Cambio de contraseña.
- Notificación de cancelación de citas.

El sistema no realiza campañas de marketing ni utiliza listas de contactos adquiridas.

Las direcciones de correo corresponden a cuentas registradas en el sistema.

Las notificaciones de cancelación utilizan una cola de base de datos para desacoplar el envío del correo de la operación principal.

La cancelación y el registro del trabajo de notificación se realizan dentro de la misma transacción, evitando inconsistencias entre ambos procesos.

Los trabajos incorporan mecanismos de reintento ante fallos temporales de entrega.

## Pruebas y aseguramiento de calidad

SIGAC utiliza Pest y PHPUnit para verificar sus funcionalidades y reglas de negocio.

La cobertura funcional incluye:

- Autenticación y registro.
- Verificación de correo electrónico.
- Recuperación y cambio de contraseña.
- Seguridad OTP.
- Revocación de credenciales.
- Autenticación y seguridad de la API.
- Gestión de perfiles.
- Disponibilidad de horarios.
- Agendamiento y reprogramación.
- Desactivación de sedes y profesionales.
- Procesamiento de inasistencias.
- Notificaciones y transacciones.

### Hitos de validación

- Regresión registrada de 358 pruebas automatizadas aprobadas y 1497 aserciones.
- Diez escenarios principales de concurrencia evaluados sobre Oracle.
- Validación manual de procesos programados.
- Pruebas de recuperación ante fallos temporales de correo.
- Validación HTTP de límites de solicitudes de la API.

El proyecto continúa incorporando pruebas y correcciones. Estos resultados corresponden a hitos de desarrollo y no constituyen una certificación de seguridad ni de disponibilidad para producción clínica.

### Ejecutar pruebas

```bash
php artisan test
```

Las pruebas automatizadas deben ejecutarse sobre una base de datos aislada de pruebas, nunca sobre una base de datos de producción.

## Instalación

### Requisitos

- PHP 8.5.
- Composer.
- Node.js y npm.
- Oracle Database XE 21c.
- Oracle Instant Client.
- Extensión PHP OCI8.

### Configuración inicial

```bash
git clone https://github.com/andesteban09-eng/sistemaAgendamiento.git

cd sistemaAgendamiento

composer install

npm install
```

Crear el archivo `.env` a partir de `.env.example` y configurar las variables correspondientes al entorno.

```bash
php artisan key:generate
```

Configurar la conexión Oracle y preparar el esquema de base de datos siguiendo los scripts y migraciones del proyecto.

No ejecutar migraciones destructivas sobre bases de datos existentes.

### Compilar recursos

```bash
npm run build
```

### Ejecutar la aplicación

```bash
php artisan serve
```

### Ejecutar procesos complementarios

En terminales independientes:

```bash
php artisan schedule:work
```

```bash
php artisan queue:work database --queue=notificaciones --tries=3 --timeout=30
```

### Variables sensibles

Las credenciales de base de datos, secretos OTP, claves de aplicación y credenciales SMTP deben configurarse de forma privada.

Nunca deben almacenarse en el repositorio.

## Hoja de ruta

### Desarrollo actual

- Consolidación de reglas de negocio.
- Fortalecimiento de la seguridad.
- Ampliación de pruebas automatizadas.
- Validación integral del registro y agendamiento autónomo.
- Consolidación de la API REST v1.
- Validación del servicio de correo transaccional.
- Preparación del entorno de demostración.

### Evolución futura

- Aplicación móvil mediante Flutter.
- Ampliación de endpoints de negocio.
- Documentación técnica de la API.
- Evaluación de migración a PostgreSQL.
- Arquitectura multi-tenant.
- Integración con sistemas externos.
- Evaluación de infraestructura cloud.
- Observabilidad y monitoreo de servicios.

Estas funcionalidades corresponden a objetivos futuros y no se presentan como capacidades actualmente implementadas.

## Estado del proyecto

SIGAC se encuentra en desarrollo activo y validación académica.

Actualmente no dispone de un dominio institucional ni de un entorno permanente de producción. Las demostraciones se realizan mediante entornos controlados y datos de prueba.

El proyecto no está destinado todavía al procesamiento de información clínica real.

## Autor

**Andersson Esteban Peña Romero**

Tecnólogo en formación en Análisis y Desarrollo de Software.

Servicio Nacional de Aprendizaje — SENA, Colombia.

GitHub: [andesteban09-eng](https://github.com/andesteban09-eng)

---

SIGAC — Ingeniería de software aplicada a la gestión y el agendamiento de servicios de salud.
