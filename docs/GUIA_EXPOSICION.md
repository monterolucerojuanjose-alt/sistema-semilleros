# Guía de exposición y mapa del proyecto

Documento de apoyo para presentar el sistema: qué es, dónde está cada cosa en el código, cómo mostrarlo en vivo y qué preguntas son probables.

## 1. En una frase

Aplicación web que gestiona **semilleros de investigación**: proyectos con versiones, eventos con propuestas, evaluación por rúbricas (jurados), certificados, notificaciones, auditoría y reportes, con cinco roles de usuario.

**Stack:** Laravel 11 (PHP) + Vue 3 con Inertia.js + Tailwind + MySQL/MariaDB. Inertia permite que Laravel sirva las pantallas Vue sin construir una API aparte: el controlador devuelve `Inertia::render('Pagina', datos)`.

## 2. Arranque antes de exponer (hacerlo 30 min antes)

1. Doble clic en `iniciar_sistema.command` (abre MariaDB, Laravel y Vite, y el navegador en `http://127.0.0.1:8000/login`).
2. Si se quieren datos de ejemplo: `php artisan db:seed --class=DatosDemostracionSeeder` (ver cuentas en el README).
3. Si se cambió algún `.vue` y se va a mostrar en el celular: `recompilar_interfaz.command`.
4. Probar el inicio de sesión **con cada rol** una vez, para no descubrir nada en vivo.

Mostrar en el celular: `abrir_en_celular.command` (celular y Mac en la misma red Wi-Fi; la dirección queda en pantalla).

## 3. Qué hace cada archivo de la raíz

| Archivo / carpeta | Para qué sirve |
|---|---|
| `iniciar_sistema.command` / `iniciar.sh` | Arrancan el sistema (doble clic / terminal) |
| `abrir_en_celular.command` | Sirve la app en la red local para verla en el celular |
| `recompilar_interfaz.command` | Recompila el frontend (`npm run build`) |
| `correr_pruebas.command` | Ejecuta las dos suites de pruebas y guarda la salida en `resultados_pruebas/` |
| `preparar_prueba_usabilidad.command` | Deja listo el escenario de la prueba de usabilidad |
| `resultados_pruebas/` | Evidencia de las pruebas (resultado en texto y XML) |
| `app/`, `routes/`, `database/`, `resources/`, `lang/`, `config/` | Código del sistema (sección 4) |
| `docs/` | Documentación técnica, anexos de la tesis y manual de usuario |
| `scripts/` | Respaldo (`backup-semilleros.sh`) y copia de BD para pruebas |
| `tests/` | Pruebas automáticas |
| `.env` | Configuración local (contraseñas). **No se sube a git** |
| `backups/` | Respaldos locales de la BD (no se sube a git; contienen datos reales) |
| `vendor/`, `node_modules/`, `public/build/` | Dependencias y compilados; se regeneran con `composer install` / `npm install` / `npm run build` |

## 4. Dónde está cada cosa (por módulo)

Todas las rutas están en `routes/web.php` (autenticación en `routes/auth.php`). Los permisos se aplican con los middleware `CheckRole` y `CheckPermission` (`app/Http/Middleware/`).

| Módulo | Controlador (`app/Http/Controllers/`) | Modelos (`app/Models/`) | Pantallas Vue (`resources/js/Pages/`) |
|---|---|---|---|
| Inicio / estadísticas | `DashboardController` | — | `Dashboard.vue`, `Components/Charts/` |
| Usuarios y roles | `UserController`, `Auth/*` | `User` | `Users/`, `Auth/` |
| Perfil y foto | `ProfileController` | `User` | `Profile/` |
| Semilleros | `SemilleroController` | `Semillero` | `Semilleros/` |
| Proyectos y versiones | `ProyectoController` | `Proyecto`, `VersionProyecto` | `Proyectos/` |
| Eventos y propuestas | `EventoController` | `Evento`, `EventoParticipante` | `Eventos/` |
| Inscripciones de proyectos | `InscripcionEventoController`, `HistorialInscripcionesController` | `InscripcionEvento` | `Inscripciones/`, `HistorialInscripciones/` |
| Rúbricas | `RubricaController` | `Rubrica`, `CriterioRubrica` | `Rubricas/` |
| Evaluaciones (jurado) | `EvaluacionController`, `ResultadosEvaluacionController`, `MisNotasController` | `Evaluacion`, `DetalleEvaluacion` | `Evaluaciones/`, `ResultadosEvaluacion/`, `Estudiante/` |
| Certificados | `CertificateController` | `Certificate` (ver nota) | `Certificados/` |
| Notificaciones | `NotificacionController` | `Notificacion` | `Notificaciones/` |
| Auditoría | `AuditoriaController` | `Auditoria` | `Auditoria/` |
| Reportes (Excel/PDF) | `ReporteController` | — | `Reportes/` |

Otros lugares importantes:

- **Evaluación de propuestas de evento:** métodos `mostrarFormularioEvaluacion` y `evaluarProyecto` en `EventoController`; pantalla `Pages/Eventos/EvaluarProyecto.vue`.
- **Aprobar / rechazar propuestas:** `aprobarPropuesta` y `rechazarPropuesta` en `EventoController` (al rechazar, el estudiante puede corregir y reenviar).
- **Escala de notas (0 a 100):** `resources/js/utils/notas.js` (frontend) y los controladores de evaluación (backend).
- **Auditoría automática:** `app/Observers/AuditoriaObserver.php`, registrado para cada modelo en `app/Providers/AppServiceProvider.php`; los inicios de sesión los registra `app/Listeners/RegistrarAuditoriaAutenticacion.php`.
- **Exportaciones Excel:** `app/Exports/`. **PDF** (reportes, certificados, comprobantes, auditoría): `resources/views/*/pdf.blade.php` y `app/Support/RecursosPdf.php`.
- **Correos:** clases en `app/Mail/`, plantillas en `resources/views/emails/`, envío en cola con `app/Jobs/`.
- **Textos en español:** `lang/es/` y `app/Support/Etiquetas.php`.
- **Catálogos de eventos (modalidades, áreas):** `app/Support/CatalogosEvento.php`.
- **Roles y permisos:** se crean en `database/seeders/RolesAndPermissionsSeeder.php`; matriz completa en `docs/ROLES_Y_PERMISOS.md`.
- **Componentes reutilizables Vue:** `resources/js/Components/` (por ejemplo `Avatar`, `AvisoFlash`, `NotaCircular`, `Pagination`). Menú lateral: `Components/Sidebar.vue`; plantilla general: `Layouts/AppLayout.vue`.
- **Comandos propios:** `app/Console/Commands/` (`semilleros:crear-administrador`, `user:assign-role`, `db:check`, `sistema:estado`).

> **Nota sobre `Certificate` y `Certificado`:** existen los dos modelos. El que usa el sistema es `Certificate` (tabla `certificates`); `Certificado` (tabla `certificados`) es el sistema anterior, que se conserva por compatibilidad (tiene su observer de auditoría y su seeder de datos). Así lo explica el comentario en la cabecera de ambos modelos. Si preguntan, esa es la respuesta.

## 5. Los cinco roles

| Rol | Qué hace en el sistema |
|---|---|
| Administrador | Todo: usuarios, roles, auditoría, configuración |
| Coordinador | Semilleros, aprobar propuestas, asignar jurados, reportes y certificados |
| Docente/Tutor | Acompaña semilleros y proyectos, revisa versiones |
| Estudiante | Se une a semilleros, crea proyectos, envía propuestas a eventos, ve sus notas y certificados |
| Jurado | Califica propuestas y proyectos con rúbricas; solo ve sus propias evaluaciones |

## 6. Guion sugerido para la demostración (≈10 min)

1. **Estudiante:** inicia sesión → se une a un semillero → crea un proyecto → se inscribe a un evento con una propuesta (modalidad y área).
2. **Coordinador:** abre *Propuestas pendientes* → aprueba una (aula, horario, jurado) y rechaza otra con motivo.
3. **Estudiante:** ve el rechazo, corrige y reenvía.
4. **Jurado:** entra a *Mis proyectos a evaluar* → califica con la rúbrica (nota sobre 100).
5. **Estudiante:** ve su nota en *Mis notas*.
6. **Coordinador/Administrador:** emite un certificado y descarga el PDF; abre *Reportes* y exporta a Excel/PDF; muestra la *Auditoría* con lo que acaba de pasar.
7. Cierre: mostrar el sistema en el celular (diseño adaptable) y `resultados_pruebas/` como evidencia de pruebas.

## 7. Preguntas probables y respuesta corta

- **¿Por qué Laravel + Vue con Inertia?** Un solo proyecto, sin API duplicada; Laravel maneja rutas, seguridad y base de datos, y Vue la interfaz reactiva.
- **¿Cómo controlan los permisos?** Spatie Laravel Permission (roles/permisos en BD) + middleware en las rutas + políticas (`app/Policies/`) + validaciones en cada controlador.
- **¿Cómo garantizan que un jurado solo vea lo suyo?** Las consultas de `EvaluacionController` filtran por el jurado autenticado, no solo se oculta en pantalla.
- **¿Cómo se calcula la nota?** Cada criterio de la rúbrica tiene un peso; cada puntaje se lleva a escala 100 y se pondera por el peso del criterio (ejemplo en `app/Models/Evaluacion.php`, cálculo de la nota). La nota mínima aprobatoria es **60**.
- **¿Qué pasa si se rechaza una propuesta?** No es definitiva: el estudiante corrige y reenvía (campo `intentos_envio`).
- **¿Cómo se audita?** Un *observer* de Eloquent registra crear/editar/eliminar de las entidades principales, más inicios y cierres de sesión; el administrador filtra y exporta.
- **¿Cómo probaron el sistema?** 30 pruebas de funcionalidad y una suite de usabilidad con una prueba por historia de usuario; resultados en `resultados_pruebas/`. Las pruebas no tocan la base real.
- **¿Y la seguridad?** Contraseñas con hash, protección CSRF de Laravel, validación de formularios (`app/Http/Requests/`), `.env` fuera del repositorio, páginas de error propias.
- **¿Respaldos?** `scripts/backup-semilleros.sh` (ver `docs/BACKUPS_AUTOMATICOS.md`).

## 8. Documentación complementaria

- `README.md`: instalación y ejecución.
- `docs/manual/`: manual de usuario (PDF y Word).
- `docs/ANEXO_ARQUITECTURA_TESIS.md` y `docs/DIAGRAMAS_ARQUITECTURA_TESIS.md`: arquitectura y diagramas.
- `docs/ROLES_Y_PERMISOS.md`, `docs/MODULO_EVENTOS.md`, `docs/MODULO_EVALUACION_PROYECTOS_EVENTOS.md`, `docs/BACKUPS_AUTOMATICOS.md`.
