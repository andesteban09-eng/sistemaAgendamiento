# SIGAC: actualización documental incremental sobre README.md de main (17-12-2026).
# Ejecutar desde C:\laragon\www\sistemaAgendamiento con PowerShell.
$ErrorActionPreference = 'Stop'
$path = Join-Path (Get-Location) 'README.md'
if (-not (Test-Path $path)) { throw 'Ejecuta este script desde la raiz del repositorio SIGAC Web.' }
$utf8 = New-Object System.Text.UTF8Encoding($false)
$readme = [System.IO.File]::ReadAllText($path, [System.Text.Encoding]::UTF8)
if ($readme -notmatch 'Sistema Integral Web de Gestión' -or $readme -notmatch '404 de 404') {
    throw 'README diferente al documento verificado de GitHub. No se modifico nada.'
}
function Reemplazar([string]$origen,[string]$nuevo) {
    if (-not $script:readme.Contains($origen)) { throw "Texto base no encontrado: $($origen.Substring(0,[Math]::Min(85,$origen.Length)))" }
    $script:readme = $script:readme.Replace($origen,$nuevo)
}
Reemplazar '**Aplicación web para centralizar la gestión administrativa, la disponibilidad de profesionales y el agendamiento de citas médicas.**' '**Backend central de SIGAC: aplicación web, API REST v1 y servicios compartidos para el cliente móvil de gestión de citas médicas.**'
Reemplazar '![Pruebas](https://img.shields.io/badge/Pruebas-404%20aprobadas-22863A)' '![Pruebas](https://img.shields.io/badge/Pruebas-1116%20aprobadas-22863A)'
Reemplazar '![API REST](https://img.shields.io/badge/API-REST%20v1-087E98)' "![API REST](https://img.shields.io/badge/API-REST%20v1-087E98)`n![Endpoints](https://img.shields.io/badge/Endpoints-37-087E98)`n![Firebase](https://img.shields.io/badge/FCM-Push%20Notifications-FFCA28)"
Reemplazar '**Estado:** consolidación funcional, API REST v1, automatización operativa, infraestructura Docker y preparación de la demostración académica.' '**Estado:** aplicación web y API REST v1 integradas con SIGAC Móvil, notificaciones por correo y Firebase, automatización operativa y Docker. Versión académica de desarrollo, no liberada para producción.'
Reemplazar '**Último hito de desarrollo:** consolidación de servicios de negocio, control de concurrencia en Oracle, gestión de estados operativos, revocación de credenciales, API REST v1, tareas programadas, notificaciones y registro autónomo del perfil del paciente (4 de diciembre de 2026).' '**Hito del 17 de diciembre de 2026:** integración de 37 rutas REST para pacientes y profesionales, registro de dispositivos FCM, notificaciones persistentes, recordatorios, servicios de negocio compartidos, tres tareas programadas y consolidación en `main` (`dde453e`).'
Reemplazar '- [Descripción y alcance](#descripción-y-alcance)' "- [Descripción y alcance](#descripción-y-alcance)`n- [Ecosistema SIGAC](#ecosistema-sigac)"
Reemplazar 'La API REST v1 incorpora una primera interfaz de autenticación para clientes externos. Las operaciones de agendamiento mediante API, las integraciones externas y el cliente móvil forman parte de la evolución prevista.' 'La API REST v1 centraliza autenticación, perfiles, disponibilidad, citas, agendas y notificaciones para el cliente móvil. El agendamiento mediante API y el cliente Flutter de pacientes y profesionales ya están implementados; la integración con terceros sigue siendo una posibilidad futura.'
$ecosistema = @'
## Ecosistema SIGAC

SIGAC dispone de dos repositorios independientes que comparten el mismo dominio de negocio:

| Componente | Responsabilidad | Repositorio |
|---|---|---|
| **SIGAC Web y API REST** | Aplicación web para cuatro roles, lógica de negocio, persistencia Oracle, seguridad, procesos programados y API versionada. | [sistemaAgendamiento](https://github.com/andesteban09-eng/sistemaAgendamiento) |
| **SIGAC Móvil** | Cliente Flutter para pacientes y profesionales; consume la API REST v1 y recibe notificaciones mediante Firebase Cloud Messaging. | [sigac-mobile](https://github.com/andesteban09-eng/sigac-mobile) |

La web utiliza Blade y Livewire; el cliente móvil consume JSON mediante HTTP. Ambos operan sobre el mismo backend Laravel. El cliente Flutter no se conecta directamente a Oracle. Los módulos de administrador y auxiliar permanecen en la web; la aplicación móvil implementa las experiencias de paciente y profesional.

'@
Reemplazar '## Funcionalidades por rol' ($ecosistema + "`n## Funcionalidades por rol")
Reemplazar 'La aplicación utiliza autenticación por correo electrónico y contraseña, sesiones de Laravel y controles de acceso por rol.' 'La aplicación utiliza autenticación por correo electrónico y contraseña, sesiones de Laravel para la web, tokens Bearer de Sanctum para la API y controles de acceso por rol.'
Reemplazar '| API | Laravel Sanctum, tokens personales con vigencia de siete días, autenticación Bearer y revocación del token actual. |' "| API | Laravel Sanctum, tokens personales con vigencia de siete días, autenticación Bearer y revocación del token actual. |`n| Dispositivos móviles | Registro y desvinculación de instalaciones mediante token FCM asociado a la sesión autenticada. Las credenciales administrativas de Firebase se conservan exclusivamente en el servidor. |"
$api = @'
## API REST v1

La API bajo `/api/v1` expone **37 rutas** (GET también admite HEAD cuando corresponde), organizadas mediante controladores, formularios de validación, recursos JSON y políticas de autorización. Es el contrato consumido por [SIGAC Móvil](https://github.com/andesteban09-eng/sigac-mobile). Las reglas críticas se verifican en Laravel y no exclusivamente en Flutter.

### Endpoints públicos y de autenticación

| Método | Ruta relativa a `/api/v1` | Función |
|---|---|---|
| GET | `/health` | Comprobar disponibilidad. |
| POST | `/register` | Registrar cuenta de paciente. |
| POST | `/tokens` | Autenticar y emitir token Sanctum. |
| POST | `/email/verification/request` | Solicitar OTP de verificación de correo. |
| POST | `/email/verification/verify` | Verificar correo. |
| POST | `/password/reset/request` | Solicitar recuperación de contraseña. |
| POST | `/password/reset/verify` | Validar OTP de recuperación. |
| POST | `/password/reset/confirm` | Completar restablecimiento. |

### Sesión, perfil y seguridad autenticada

| Método | Ruta | Función |
|---|---|---|
| GET | `/me` | Consultar identidad autenticada. |
| DELETE | `/tokens/current` | Revocar token actual. |
| GET | `/profile` | Consultar perfil. |
| PUT | `/profile` | Actualizar atributos permitidos. |
| GET | `/profile/document-types` | Tipos de documento. |
| POST | `/password/change/request` | Iniciar cambio de contraseña. |
| POST | `/password/change/verify` | Verificar OTP del cambio. |
| POST | `/password/change/confirm` | Confirmar el cambio. |

### API del paciente

| Método | Ruta | Función |
|---|---|---|
| GET | `/paciente/dashboard` | Indicadores del paciente. |
| GET | `/paciente/tipos-servicio` | Catálogo de tipos de servicio. |
| GET | `/paciente/tipos-servicio/{idtiposervicio}/servicios` | Servicios de un tipo. |
| GET | `/paciente/servicios/{idservicio}/disponibilidad` | Horarios disponibles. |
| GET | `/paciente/citas` | Historial y filtros. |
| POST | `/paciente/citas` | Agendamiento. |
| GET | `/paciente/citas/{idcita}` | Detalle propio. |
| PATCH | `/paciente/citas/{idcita}` | Actualización y reprogramación. |
| GET | `/paciente/citas/{idcita}/disponibilidad` | Opciones de reprogramación. |
| PATCH | `/paciente/citas/{idcita}/cancelar` | Cancelación autorizada. |

El catálogo y las operaciones de citas exigen un perfil de paciente completo. También se verifican titularidad, disponibilidad, estado y restricciones temporales.

### API del profesional

| Método | Ruta | Función |
|---|---|---|
| GET | `/profesional/dashboard` | Indicadores. |
| GET | `/profesional/agenda` | Agenda y calendario. |
| GET | `/profesional/citas` | Citas asignadas. |
| GET | `/profesional/citas/{idcita}` | Detalle autorizado. |
| PATCH | `/profesional/citas/{idcita}/realizar` | Registrar atención realizada. |

### Dispositivos y notificaciones

| Método | Ruta | Función |
|---|---|---|
| PUT | `/dispositivos/actual` | Registrar o actualizar token FCM de la instalación. |
| DELETE | `/dispositivos/actual` | Desvincular instalación. |
| GET | `/notificaciones` | Historial paginado. |
| GET | `/notificaciones/no-leidas` | Contador de pendientes. |
| PATCH | `/notificaciones/leer-todas` | Marcar todas como leídas. |
| PATCH | `/notificaciones/{id}/leer` | Marcar una como leída. |

El registro de dispositivos, las notificaciones y el perfil requieren autenticación de cuentas habilitadas con rol `paciente` o `profesional`. Las operaciones protegidas utilizan middleware de rol y estado de cuenta.

### Límites de solicitudes

La API define límites para rutas públicas, autenticación, registro y usuarios autenticados. La documentación anterior recogía 60 solicitudes/minuto/IP para endpoints públicos, 30/minuto/IP y 5/minuto por correo/IP para autenticación, y 60/minuto por usuario autenticado. Verificar los límites efectivos en el código y detrás del proxy antes del despliegue.

Los tokens de Sanctum tienen una vigencia prevista de siete días. Las políticas CORS, la configuración de proxies y la seguridad del despliegue requieren validación antes de producción. SIGAC no se presenta como API comercial ni como solución multiinquilino.

'@
$inicio = $readme.IndexOf('## API REST v1')
$fin = $readme.IndexOf('## Reglas del negocio', $inicio)
if ($inicio -lt 0 -or $fin -le $inicio) { throw 'No se encontraron los limites de la seccion API.' }
$readme = $readme.Substring(0,$inicio) + $api + "`n" + $readme.Substring($fin)
Reemplazar '- Ambos comandos se programan cada minuto con protección frente a ejecuciones solapadas.' "- ``sigac:citas-recordatorios``: identifica y programa recordatorios de citas elegibles.`n- Los tres comandos se programan cada minuto con protección frente a ejecuciones solapadas."
Reemplazar '### Automatización y notificaciones' @'
### Automatización y notificaciones

Se incorporaron persistencia de notificaciones, asociación de dispositivos y recordatorios de citas. El envío push utiliza FCM HTTP v1 y OAuth de cuenta de servicio; las credenciales administrativas permanecen en el servidor y no se distribuyen en Flutter. El móvil registra y desvincula el token FCM de la instalación según su sesión. Un trabajo con estado `DONE` no demuestra por sí solo la recepción visible en el teléfono.
'@
Reemplazar '- El trabajador procesa el correo de forma asíncrona, con reintentos ante fallos.' '- El trabajador procesa correo y notificaciones push de forma asíncrona, con reintentos ante fallos.'
Reemplazar '    A[Clientes API] --> V[API REST v1 / Sanctum]' '    A[SIGAC Móvil / Flutter] --> V[API REST v1 / Sanctum]'
Reemplazar '    W --> N[Notificaciones y correo]' "    W --> N[Correo transaccional]`n    W --> F[Firebase Cloud Messaging]`n    F --> A"
Reemplazar '    ├── Citas/' "    ├── Citas/`n    ├── Dashboards/`n    ├── Notificaciones/`n    ├── Pacientes/"
Reemplazar '    └── Sedes/' "    ├── Sedes/`n    └── Servicios/"
Reemplazar '| `EnviarNotificacionCitaReprogramada` | Avisos de cambio de programación, nueva asignación y retirada de agenda. |' @'
| `EnviarNotificacionCitaReprogramada` | Avisos de cambio de programación, nueva asignación y retirada de agenda. |
| `RecordatoriosCitasService`, `EnviarRecordatorioCita` | Identificación y procesamiento asíncrono de recordatorios. |
| `GestionDispositivosService` | Registro y desvinculación de dispositivos FCM. |
| `GestionNotificacionesService`, `NotificacionesCitasService` | Persistencia, consulta y coordinación de eventos de notificación. |
| `FirebaseMessagingService`, `FirebaseChannel`, `EnviarNotificacionPush` | Envío FCM HTTP v1 mediante OAuth y colas. |
| `ConsultaCitasPacienteService`, `ConsultaCitasProfesionalService` | Consultas de citas para clientes web y móviles. |
| `GestionAtencionesService` | Registro de atenciones realizadas. |
| `PacienteDashboardService`, `ProfesionalDashboardService` | Indicadores de pacientes y profesionales. |
| `CatalogoServiciosService` | Exposición del catálogo de servicios. |
'@
Reemplazar 'La lógica de notificaciones se integra en los servicios de aplicación y puede reutilizarse desde futuros controladores de la API sin duplicar las reglas en Flutter.' 'La lógica de notificaciones se integra en los servicios de aplicación y se reutiliza desde controladores de la API sin duplicar las reglas en Flutter.'
Reemplazar 'Oracle Database es el motor principal. El modelo relacional representa usuarios, perfiles, servicios, sedes, disponibilidades y citas, además de los registros asociados a la seguridad OTP.' 'Oracle Database es el motor principal. El modelo relacional representa usuarios, perfiles, servicios, sedes, disponibilidades y citas, además de los registros asociados a OTP, sesiones, dispositivos móviles, notificaciones y recordatorios.'
Reemplazar '    U --> SES[SESSIONS]' "    U --> SES[SESSIONS]`n    U --> D[DISPOSITIVOS]`n    U --> NO[NOTIFICATIONS]`n    C --> RC[RECORDATORIO_CITAS]"
Reemplazar 'Las tablas de sesiones, tokens y trabajos permiten persistir credenciales y procesos asíncronos.' 'Las tablas de sesiones, tokens y trabajos permiten persistir credenciales y procesos asíncronos. Las migraciones del 16 de diciembre de 2026 incorporan notificaciones, dispositivos y recordatorios de citas.'
Reemplazar '| Correo | Laravel Notifications y transporte de correo configurable |' @'
| Correo | Laravel Notifications, Mailtrap Email Sending mediante `railsware/mailtrap-php` y transporte configurable |
| Mensajería push | Firebase Cloud Messaging HTTP v1, `google/auth`, OAuth de cuenta de servicio |
| Cliente móvil | Flutter y Dart (repositorio independiente) |
'@
Reemplazar '- Configurar un transporte de correo de desarrollo (por ejemplo, Mailpit) o un proveedor autorizado.' '- Configurar Mailtrap Email Sending u otro transporte de correo soportado y autorizado, sin publicar tokens API.'
Reemplazar 'Las migraciones OTP incorporan las tablas de desafíos e intentos y requieren las dependencias de esquema correspondientes.' 'Las migraciones OTP incorporan las tablas de desafíos e intentos; las migraciones del 16 de diciembre de 2026 incorporan notificaciones, dispositivos y recordatorios. Revisar dependencias antes de aplicar migraciones.'
Reemplazar '| `scheduler` | Ejecución de tareas programadas de inasistencias y desactivaciones. |' '| `scheduler` | Ejecución de inasistencias, desactivaciones y recordatorios de citas. |'
Reemplazar '    W --> M[Transporte SMTP]' "    W --> M[Transporte de correo]`n    W --> F[Firebase Cloud Messaging]"
Reemplazar 'La configuración de Livewire se conserva en el repositorio, sin depender de modificaciones locales en `vendor`.' 'La configuración de Livewire se conserva en el repositorio, sin depender de modificaciones locales en `vendor`. `docker/app/Dockerfile` depende de la imagen local `sigac-php:local`; construir primero esa imagen. No utilizar `docker compose build --pull` como sustituto de la secuencia: puede intentar buscar la imagen personalizada en un registro remoto.'
Reemplazar 'Adaptar el servicio Oracle al esquema disponible y verificar previamente las tablas requeridas.' @'
Para FCM, configurar `FCM_PROJECT_ID` y `GOOGLE_APPLICATION_CREDENTIALS=/run/secrets/firebase-service-account.json` en el entorno privado del worker. En el `compose.yaml` actual, el worker monta `C:/sigac-secrets/firebase-service-account.json` desde el host Windows hacia esa ruta en modo solo lectura. Adaptar la ruta al equipo. Nunca publicar el archivo de cuenta de servicio en Git ni incluirlo en la imagen Docker o en el cliente móvil. `.gitignore`, `.dockerignore` y `docker/app/Dockerfile.dockerignore` excluyen patrones de credenciales administrativas.

Adaptar el servicio Oracle al esquema disponible y verificar previamente las tablas requeridas.
'@
Reemplazar 'Para actualizar el código, reconstruir las imágenes de aplicación y web, comprobar el éxito de ambas construcciones y ejecutar `docker compose --profile background up -d --force-recreate`.' 'Para actualizar el código, reconstruir las imágenes de aplicación y web, comprobar el éxito de ambas construcciones y ejecutar `docker compose --profile background up -d --no-build --force-recreate --pull never`. Después comprobar `docker compose --profile background ps -a`, `php artisan route:list --path=api`, `php artisan schedule:list` y `/api/v1/health`.'
$readme = [regex]::Replace($readme, '(?m)^docker compose --profile background up -d(?=\r?$)', 'docker compose --profile background up -d --no-build --pull never')
Reemplazar '**Última ejecución local reportada (5 de diciembre de 2026, rama `infraestructura/docker`, Windows):**' '**Última ejecución completa de pruebas automatizadas reportada (17 de diciembre de 2026, entorno de desarrollo local):**'
Reemplazar '| Pruebas superadas | 404 de 404 |' '| Pruebas superadas | 1116 de 1116 |'
Reemplazar '| Aserciones | 1644 |' '| Aserciones | 4489 |'
Reemplazar '| Duración | No consignada para esta ejecución |' '| Duración | 73,38 s |'
Reemplazar 'Las pruebas de API cubren autenticación, acceso al usuario y revocación de tokens.' 'Las pruebas de API incluyen registro, verificación, recuperación y cambio de contraseña, autenticación, perfil, agenda profesional, catálogo y citas de paciente, dispositivos, notificaciones y revocación de tokens.'
Reemplazar 'Se verificó el registro de tareas programadas, el procesamiento de inasistencias, los cierres pendientes,' 'Se verificó el registro de las tres tareas programadas, el procesamiento de inasistencias, cierres y recordatorios,'
Reemplazar 'La estabilidad prolongada del proveedor, la entrega exactamente una vez y la suite completa dentro de Linux permanecen pendientes.' 'La estabilidad prolongada del proveedor, la entrega exactamente una vez y la suite completa dentro de Linux permanecen pendientes. En diciembre se verificaron en Docker el healthcheck de la API, las 37 rutas, nueve migraciones ejecutadas, requisitos de Composer, acceso del worker al archivo Firebase y procesamiento de trabajos push y recordatorios. El estado DONE del worker no demuestra por sí mismo la recepción en el dispositivo.'
Reemplazar '- [x] Regresión local de 404 pruebas y 1644 aserciones.' '- [x] Regresión local de 1116 pruebas y 4489 aserciones.'
Reemplazar '- [x] Validación funcional del acceso HTTPS temporal y entrega de correos en Docker.' @'
- [x] Validación funcional del acceso HTTPS temporal y entrega de correos en Docker.
- [x] API REST v1 ampliada a 37 rutas, con catálogo, citas, agenda, paneles, perfiles, registro y OTP.
- [x] Dispositivos móviles, notificaciones persistentes y lectura de notificaciones mediante la API.
- [x] Envío de notificaciones push mediante Firebase Cloud Messaging y recordatorios programados.
- [x] Consolidación del código en `main` y sincronización de ramas remotas activas (17 de diciembre de 2026).
- [x] Cliente Flutter SIGAC Móvil desarrollado en repositorio independiente.
'@
Reemplazar '- [ ] Consolidar la versión de presentación en `main` y verificar la regresión posterior a la integración.' '- [ ] Completar regresión funcional de extremo a extremo posterior a la integración en `main`.'
Reemplazar '- [ ] Preparar el entorno de demostración del 7 de diciembre con datos ficticios y configuración segura.' '- [ ] Preparar demostración final de la integración web y móvil con datos ficticios y configuración segura.'
Reemplazar '| Cliente móvil | Flutter sobre la API REST v1 y Sanctum existentes; ampliación de endpoints de registro, perfiles y agendamiento, reutilizando servicios de negocio. |' '| Cliente móvil | Evolucionar el cliente Flutter existente, ampliar pruebas automatizadas y validar más plataformas. |'
Reemplazar '| Evolución de notificaciones | Recordatorios, cancelaciones voluntarias notificadas, canales push y evaluación de un módulo reutilizable independiente. |' '| Evolución de notificaciones | Mejorar trazabilidad de entrega, observabilidad, preferencias y resiliencia de canales ya implementados. |'
Reemplazar '| Infraestructura | Evaluar Oracle contenerizado, túnel integrado, pruebas Linux reproducibles y despliegue permanente. |' "| Internacionalización | Localización de interfaces Flutter y web; evaluar traducción controlada de contenido dinámico. |`n| Infraestructura | Evaluar Oracle contenerizado, túnel integrado, pruebas Linux reproducibles y despliegue permanente. |"
Reemplazar '**Repositorio:** [andesteban09-eng/sistemaAgendamiento](https://github.com/andesteban09-eng/sistemaAgendamiento).' "**Repositorio web y API:** [andesteban09-eng/sistemaAgendamiento](https://github.com/andesteban09-eng/sistemaAgendamiento).`n`n**Repositorio móvil:** [andesteban09-eng/sigac-mobile](https://github.com/andesteban09-eng/sigac-mobile)."
# Validacion antes de sobrescribir; nunca dejar README parcial.
foreach ($k in @('## Ecosistema SIGAC','37 rutas','1116 de 1116','4489','sigac:citas-recordatorios','sigac-mobile','Firebase Cloud Messaging')) {
    if (-not $readme.Contains($k)) { throw "Falta seccion esperada: $k" }
}
$expected = ([regex]::Matches($api,'\| (GET|POST|DELETE|PATCH|PUT) \| `/')).Count
if ($expected -ne 37) { throw "La tabla API no contiene 37 rutas: $expected" }
$backup = Join-Path $env:TEMP 'SIGAC_README_backup_20261217.md'
[System.IO.File]::WriteAllText($backup, [System.IO.File]::ReadAllText($path, [System.Text.Encoding]::UTF8),$utf8)
[System.IO.File]::WriteAllText($path, $readme,$utf8)
Write-Host 'README.md actualizado conservando el documento original.' -ForegroundColor Green
Write-Host "Copia original: $backup"
Write-Host 'Revisa: git --no-pager diff -- README.md'
