# Mapa técnico del Sistema de Semilleros

[Volver a la guía de exposición](GUIA_EXPOSICION.md)

## Arquitectura

El proyecto es una aplicación web cliente-servidor. Laravel reúne el acceso, las reglas y los módulos en un mismo proyecto. La interfaz es Vue. Inertia enlaza una respuesta de Laravel con una página Vue y sus datos. Las vistas Blade se usan para el HTML inicial y para documentos o correos generados en el servidor.

```mermaid
flowchart LR
    A["Navegador · Vue 3"] -->|"Solicitud HTTP"| B["Laravel · rutas y middleware"]
    B --> C["Controladores · validación y permisos"]
    C --> D["Modelos Eloquent y servicios"]
    D --> E[("MariaDB")]
    D --> F["Almacenamiento de archivos"]
    C -->|"Inertia · página y datos"| A
    G["Laravel Scheduler"] --> D
    D --> H["Cola de correo"]
```

| Capa | Qué abrir primero |
| --- | --- |
| Entrada HTTP y acceso | [routes/web.php](../routes/web.php), [routes/auth.php](../routes/auth.php), [bootstrap/app.php](../bootstrap/app.php), [app/Policies](../app/Policies) |
| Lógica y validación | [Controladores](../app/Http/Controllers), [Form Requests](../app/Http/Requests), [Servicios](../app/Services) |
| Datos | [Modelos Eloquent](../app/Models), [Migraciones](../database/migrations), [Seeders](../database/seeders) |
| Interfaz y navegación | [app.js](../resources/js/app.js), [páginas Vue](../resources/js/Pages), [AppLayout.vue](../resources/js/Layouts/AppLayout.vue), [Sidebar.vue](../resources/js/Components/Sidebar.vue) |
| Documentos, correos y tareas | [Vistas Blade](../resources/views), [Mailables](../app/Mail), [routes/console.php](../routes/console.php), [AlertasObserver.php](../app/Observers/AlertasObserver.php) |
| Dependencias y pruebas | [composer.json](../composer.json), [package.json](../package.json), [phpunit.xml](../phpunit.xml), [pruebas funcionales](../tests/Feature) |

### Versiones de referencia

| Herramienta | Versión comprobada |
| --- | --- |
| Laravel | 12.75.0 |
| PHP de XAMPP | 8.2.12 |
| Vue | 3.5.46 |
| Inertia | 2.0.28 del lado Laravel y 2.2.5 del lado Vue |
| Vite / Tailwind CSS | 5.4.21 / 3.4.18 |
| MariaDB en XAMPP | 10.4.32 |
| Spatie Permission / Ziggy | 6.25.0 / 2.7.0 |
| Laravel DomPDF / BaconQrCode / Laravel Excel | 3.1.2 / 3.1.1 / 3.1.70 |

Las versiones de las dependencias salen de [composer.lock](../composer.lock) y [package-lock.json](../package-lock.json). PHP 8.2 es el mínimo declarado por el proyecto. Composer administra las librerías PHP. npm instala las dependencias de la interfaz. Vite genera los archivos que Laravel publica desde `public/build`.

## Dónde está cada módulo

| Pantalla o proceso | Código que decide qué ocurre | Interfaz |
| --- | --- | --- |
| **Inicio por rol** | [DashboardController.php](../app/Http/Controllers/DashboardController.php) prepara los indicadores y la actividad que corresponde al usuario. | [Dashboard.vue](../resources/js/Pages/Dashboard.vue) define los accesos y las tarjetas. |
| **Login, registro y confirmación** | [routes/auth.php](../routes/auth.php), [RegisteredUserController.php](../app/Http/Controllers/Auth/RegisteredUserController.php), [VerifyEmailController.php](../app/Http/Controllers/Auth/VerifyEmailController.php) y [User.php](../app/Models/User.php). | [Auth](../resources/js/Pages/Auth) |
| **Gestión de usuarios y perfil** | [UserController.php](../app/Http/Controllers/UserController.php) para altas y filtros, [CatalogoAcademico.php](../app/Support/CatalogoAcademico.php) para dominio y carreras, [ProfileUpdateRequest.php](../app/Http/Requests/ProfileUpdateRequest.php) para datos editables. | [Usuarios](../resources/js/Pages/Users) y [Perfil](../resources/js/Pages/Profile) |
| **Crear semillero y asignar integrantes** | [SemilleroController.php](../app/Http/Controllers/SemilleroController.php) y [SemilleroPolicy.php](../app/Policies/SemilleroPolicy.php). | [Semilleros](../resources/js/Pages/Semilleros) |
| **Mi Semillero y Mis Semilleros** | [MiSemilleroController.php](../app/Http/Controllers/MiSemilleroController.php) para el estudiante y [MisSemillerosController.php](../app/Http/Controllers/MisSemillerosController.php) para el tutor. | [Mi Semillero](../resources/js/Pages/MiSemillero/Index.vue) y [detalle para el tutor](../resources/js/Pages/MisSemilleros/Show.vue) |
| **Proyectos, entregas y revisión** | [ProyectoController.php](../app/Http/Controllers/ProyectoController.php) en `store`, `uploadVersion`, `revisarVersion` y `descargarRetroalimentacion`. [VersionProyecto.php](../app/Models/VersionProyecto.php) vincula las postulaciones que bloquean una revisión. | [Proyectos](../resources/js/Pages/Proyectos) y [Mi Semillero](../resources/js/Pages/MiSemillero/Index.vue) |
| **Eventos, facultades, modalidades y rúbrica** | [EventoController.php](../app/Http/Controllers/EventoController.php) en `store` y `show`, [StoreEventoRequest.php](../app/Http/Requests/StoreEventoRequest.php) y [Evento.php](../app/Models/Evento.php) en `visiblesPara` y `rubricaParaModalidad`. | [Crear evento](../resources/js/Pages/Eventos/Create.vue) y [detalle del evento](../resources/js/Pages/Eventos/Show.vue) |
| **Enviar propuesta y decidir su admisión** | [EventoController.php](../app/Http/Controllers/EventoController.php) en `inscribir`, `aprobarPropuesta`, `rechazarPropuesta` y `cancelarInscripcion`. [VencimientoPropuestas.php](../app/Services/VencimientoPropuestas.php) cierra las pendientes al inicio del evento. | [Eventos](../resources/js/Pages/Eventos/Index.vue), [Propuestas](../resources/js/Pages/Eventos/Propuestas.vue) y [detalle para coordinación](../resources/js/Pages/Eventos/VerPropuesta.vue) |
| **Mis inscripciones e historial** | [InscripcionEventoController.php](../app/Http/Controllers/InscripcionEventoController.php) combina historial y propuestas del estudiante. [HistorialInscripcionesController.php](../app/Http/Controllers/HistorialInscripcionesController.php) prepara la vista de gestión. | [Mis inscripciones](../resources/js/Pages/Inscripciones/MisInscripciones.vue) y [Historial](../resources/js/Pages/HistorialInscripciones) |
| **Evaluación y calificaciones** | [EventoController.php](../app/Http/Controllers/EventoController.php) en `proyectosAsignados` y `evaluarProyecto`, [Evaluacion.php](../app/Models/Evaluacion.php) en `calcularNotaFinal`, [MisNotasController.php](../app/Http/Controllers/MisNotasController.php) y [ResultadosEvaluacionController.php](../app/Http/Controllers/ResultadosEvaluacionController.php). | [Asignaciones](../resources/js/Pages/Eventos/ProyectosAsignados.vue), [formulario del evaluador](../resources/js/Pages/Eventos/EvaluarProyecto.vue), [Mis notas](../resources/js/Pages/Estudiante/MisNotas.vue) y [Mis evaluaciones](../resources/js/Pages/Evaluaciones/Index.vue) |
| **Pagos por modalidad** | [PagoController.php](../app/Http/Controllers/PagoController.php) y [ConfirmacionPagos.php](../app/Services/Pagos/ConfirmacionPagos.php). [Wompi.php](../app/Services/Pagos/Wompi.php) implementa la integración. | [Mis inscripciones](../resources/js/Pages/Inscripciones/MisInscripciones.vue) y [pasarela de pruebas](../resources/js/Pages/Pagos/PasarelaPruebas.vue) |
| **Certificados** | [EmisionCertificadosEventos.php](../app/Services/EmisionCertificadosEventos.php), [CertificateController.php](../app/Http/Controllers/CertificateController.php), [PdfCertificado.php](../app/Support/PdfCertificado.php) y [VerificacionCertificadoController.php](../app/Http/Controllers/VerificacionCertificadoController.php). | [Mis certificados](../resources/js/Pages/Certificados/MisCertificados.vue) y [verificador](../resources/js/Pages/Certificados/Verificar.vue) |
| **Notificaciones y reportes** | [AlertasObserver.php](../app/Observers/AlertasObserver.php), [NotificacionController.php](../app/Http/Controllers/NotificacionController.php), [ReporteController.php](../app/Http/Controllers/ReporteController.php), [ReportePostulaciones.php](../app/Support/ReportePostulaciones.php) y [exportaciones](../app/Exports). | [Notificaciones](../resources/js/Pages/Notificaciones) y [Reportes](../resources/js/Pages/Reportes) |

## Base de datos

La conexión de la aplicación usa el controlador `mysql` de Laravel para comunicarse con MariaDB. La base local consultada tiene **29 tablas** al contar las tablas del negocio y las internas. La estructura se obtiene de las migraciones en orden y puede consultarse en phpMyAdmin.

| Tabla o grupo | Información y relaciones importantes |
| --- | --- |
| `users` | Nombre, correo, contraseña con hash, facultad, programa, estado y verificación de correo. El tiempo de verificación se controla mediante `email_verification_expires_at`. |
| `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` | Tablas de Spatie. `model_has_roles` vincula cuentas y roles. |
| `semilleros` y `semillero_user` | `semilleros` tiene tutor, coordinación y sector académico. La tabla intermedia guarda la membresía y su estado. |
| `proyectos`, `proyecto_coautor`, `versiones_proyecto` | El proyecto referencia semillero y autor. La tabla intermedia registra coautores. Cada versión registra el archivo, su fecha y quién lo subió. Se conservan los campos de observaciones y retroalimentación histórica. |
| `eventos` | Fechas, organizador, ubicación, cupo, nota mínima, facultades permitidas y modalidades. Las facultades y las modalidades con tarifas se guardan como datos JSON. |
| `evento_participantes` | Es la tabla principal de propuestas. Referencia evento, usuario, versión presentada y evaluadores. Guarda una copia de los integrantes, el sector, el estado de admisión, el estado de evaluación y el estado de pago. |
| `inscripciones_evento` | Historial del flujo anterior. **Mis inscripciones** reúne sus registros con las propuestas actuales de `evento_participantes`. |
| `rubricas` y `criterio_rubricas` | La rúbrica registra a qué evento aplica. Los criterios definen nombre, peso y puntaje máximo. |
| `evaluaciones` y `detalle_evaluaciones` | Una evaluación registra evaluador, rúbrica y propuesta o proyecto. El detalle guarda el puntaje por criterio. |
| `certificates` | Certificados vigentes o revocados, con código, titular, evento y fecha. El identificador de la propuesta que originó la emisión automática queda en `metadata`. |
| `pagos` | Órdenes de pago con referencia, monto, moneda, estado y vínculo al participante. |
| `notificaciones` | Avisos por usuario, remitente, enlace asociado cuando existe y fecha de lectura. |
| `sessions`, `password_reset_tokens`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations` | Infraestructura de Laravel para sesiones, recuperación de contraseña, caché, colas y seguimiento de migraciones. |

```mermaid
erDiagram
    USERS ||--o{ MODEL_HAS_ROLES : recibe
    ROLES ||--o{ MODEL_HAS_ROLES : asigna
    USERS ||--o{ SEMILLERO_USER : pertenece
    SEMILLEROS ||--o{ SEMILLERO_USER : agrupa
    SEMILLEROS ||--o{ PROYECTOS : contiene
    USERS ||--o{ PROYECTOS : autoria
    PROYECTOS ||--o{ PROYECTO_COAUTOR : integra
    USERS ||--o{ PROYECTO_COAUTOR : coautoria
    PROYECTOS ||--o{ VERSIONES_PROYECTO : entrega
    EVENTOS ||--o{ EVENTO_PARTICIPANTES : recibe
    USERS ||--o{ EVENTO_PARTICIPANTES : presenta
    VERSIONES_PROYECTO o|--o{ EVENTO_PARTICIPANTES : documenta
    EVENTOS o|--o{ RUBRICAS : define
    RUBRICAS ||--o{ CRITERIO_RUBRICAS : contiene
    EVENTO_PARTICIPANTES o|--o{ EVALUACIONES : recibe
    RUBRICAS ||--o{ EVALUACIONES : aplica
    EVALUACIONES ||--o{ DETALLE_EVALUACIONES : registra
    CRITERIO_RUBRICAS ||--o{ DETALLE_EVALUACIONES : puntua
    EVENTO_PARTICIPANTES ||--o{ PAGOS : genera
    EVENTOS o|--o{ CERTIFICATES : origina
    USERS ||--o{ CERTIFICATES : recibe
```

El diagrama resume las relaciones del recorrido principal. En `certificates` la procedencia de la propuesta es un vínculo lógico mediante JSON. La tabla antigua `certificados` y el módulo de auditoría se retiraron mediante migraciones. Los respaldos de una instalación anterior pueden conservar otra estructura.

| Cambio del esquema | Migraciones para abrir en el editor |
| --- | --- |
| Propuestas y equipo | [Crear evento_participantes](../database/migrations/2025_10_09_150419_create_evento_participantes_table.php) y [crear proyecto_coautor](../database/migrations/2026_12_08_000000_create_proyecto_coautor_table.php) |
| Revisión académica | [Revisión del tutor](../database/migrations/2026_12_06_000000_add_revision_tutor_a_versiones_de_proyecto.php) y [archivo de retroalimentación](../database/migrations/2026_12_07_000000_add_retroalimentacion_archivo_to_versiones_de_proyecto.php) |
| Rúbricas y evaluadores | [Vincular evaluaciones a propuestas](../database/migrations/2026_10_02_120200_add_evento_participante_a_evaluaciones_table.php), [ampliar evaluación de propuestas](../database/migrations/2026_12_09_000000_ampliar_evaluacion_de_propuestas.php) y [marcar la rúbrica principal](../database/migrations/2026_12_10_000000_agregar_rubrica_principal_a_eventos.php) |
| Datos de operación | [Crear certificates](../database/migrations/2025_10_13_044323_create_certificates_table.php) y [crear pagos](../database/migrations/2026_12_14_000000_create_pagos_table.php) |

### Consulta corta para mostrar la relación entre eventos y propuestas

```sql
SELECT e.titulo AS evento, p.estado, COUNT(*) AS propuestas
FROM eventos AS e
JOIN evento_participantes AS p ON p.evento_id = e.id
GROUP BY e.id, e.titulo, p.estado
ORDER BY e.id DESC, p.estado;
```

## Reglas y decisiones de implementación

- **Acceso.** El middleware de las rutas comprueba sesión y correo verificado. Las políticas y las consultas restringen las acciones y los registros por rol. Coordinación ve propuestas del programa que le corresponde. El menú presenta las opciones de cada rol y el servidor aplica los permisos incluso al abrir una URL directamente.
- **Identidad.** El alta valida el dominio institucional y la pareja de facultad y carrera contra un catálogo. El enlace de verificación es firmado y tiene un plazo de 90 minutos. Cambiar los datos de perfil pasa por una validación propia. `User::visiblesEnGestion` determina qué altas pendientes aparecen en Usuarios.
- **Documento entregado.** El estudiante crea su proyecto dentro del semillero asignado. Cuando el autor postula el proyecto, el servidor copia la última entrega y los nombres y correos del equipo. Mientras haya una postulación vigente en un evento que aún no termina, esa versión queda protegida contra eliminación.
- **Admisión.** La postulación empieza como `pendiente`. Al aprobarla, coordinación configura aula, hora y uno o dos jurados o tutores del sector académico. Al rechazarla, se registra el motivo. La tarea periódica rechaza las pendientes cuyo evento activo ya comenzó. Los controladores vuelven a comprobar el plazo cuando se intenta resolver o retirar una propuesta.
- **Evaluación.** Durante la ventana del evento se valida en el servidor que el usuario esté asignado y use la rúbrica correspondiente. Los pesos deben sumar 100. Con un criterio de peso 40 y puntaje 8 de 10, el aporte es `8 / 10 × 40 = 32` puntos. Cuando hay dos evaluadores se guarda cada calificación por separado y la propuesta publica el promedio al completar ambas.
- **Pago.** Un evento puede tener modalidades gratuitas y de pago. En una modalidad paga se crea una orden. El aviso de Wompi se valida por firma, monto y moneda antes de registrar el pago. `estado_pago` se guarda por separado del estado de admisión. Existe una pasarela de pruebas y un enlace opcional definido en el evento. [Servicio de confirmación](../app/Services/Pagos/ConfirmacionPagos.php)
- **Reportes.** La consulta de [ReportePostulaciones.php](../app/Support/ReportePostulaciones.php) aplica los filtros de propuestas y prepara indicadores de estudiantes, admisiones, rechazos y evaluaciones para consultar o exportar. En **Mis notas** se consultan calificaciones de ambos orígenes, proyectos y eventos, con búsqueda por título.

## Recorrido técnico del certificado automático

| Paso | Archivo y punto de entrada | Qué hace |
| --- | --- | --- |
| Detectar eventos terminados | [routes/console.php](../routes/console.php), comando `certificados:emitir-eventos` | Programa una revisión cada cinco minutos. [CertificateController.php](../app/Http/Controllers/CertificateController.php) también llama al servicio al abrir el listado. |
| Buscar las propuestas aptas | [EmisionCertificadosEventos.php](../app/Services/EmisionCertificadosEventos.php), `emitirPendientes`, `terminados` y `certificables` | Comprueba la fecha de cierre y toma las propuestas `aprobado` y `evaluado`. Para eventos antiguos sin fecha final, el servicio considera el cierre al acabar el día de inicio. |
| Emitir por integrante | El mismo servicio en `integrantes` y `emitir` | Resuelve el autor y a los coautores registrados. En una transacción busca si existe un certificado de ese usuario, evento y propuesta. Si falta, registra el certificado en `certificates`. |
| Construir el PDF | [PdfCertificado.php](../app/Support/PdfCertificado.php) y [pdf.blade.php](../resources/views/certificados/pdf.blade.php) | DomPDF genera la página A4 horizontal con el membrete, los datos del certificado y un QR que apunta al enlace de verificación. |
| Avisar y enviar correo | [AlertasObserver.php](../app/Observers/AlertasObserver.php), [CertificadoEmitidoMail.php](../app/Mail/CertificadoEmitidoMail.php) | Al guardar se registra el aviso en la aplicación. El correo con el PDF se encola tras confirmar la transacción. La tarea de cola se programa cada minuto. |
| Verificar vigencia | [VerificacionCertificadoController.php](../app/Http/Controllers/VerificacionCertificadoController.php) | `/verificar/{codigo}` consulta el código y muestra estado, titular y datos del certificado. El QR contiene el enlace, y la vigencia se comprueba contra los datos guardados. |

La **nota mínima** clasifica el resultado en **Mis notas**. El criterio de emisión automática de la constancia de **ponencia** es distinto y se basa en la admisión y la evaluación completa de la propuesta.

## Operación y verificación

| Comando | Cuándo se usa |
| --- | --- |
| `php artisan --version` | Confirmar la versión de Laravel instalada. |
| `php artisan route:list --except-vendor` | Mostrar las rutas del proyecto y sus controladores. |
| `php artisan migrate:status` | Ver cuáles migraciones están aplicadas. |
| `php artisan schedule:list` | Mostrar los intervalos programados del sistema. |
| `php artisan test` | Ejecutar las suites Unit y Feature sobre SQLite en memoria con la configuración estándar. |
| `npm run build` | Compilar Vue y los estilos cuando cambia la interfaz. |

El arranque local de Windows está en [iniciar_sistema_windows.bat](../iniciar_sistema_windows.bat). En esa instalación Laravel sirve la aplicación por `127.0.0.1:8000` y el programador corre con `php artisan schedule:work`. [La guía de despliegue](../despliegue_hostinger/GUIA_HOSTINGER.md) explica la configuración de servidor.

Las pruebas cercanas a los puntos de la exposición están en [DashboardTest.php](../tests/Feature/DashboardTest.php), [EventoManagementTest.php](../tests/Feature/EventoManagementTest.php), [AreaYCertificadosAutomaticosTest.php](../tests/Feature/AreaYCertificadosAutomaticosTest.php), [VerificacionYCorreoCertificadosTest.php](../tests/Feature/VerificacionYCorreoCertificadosTest.php) y [ReportePostulacionesTest.php](../tests/Feature/ReportePostulacionesTest.php). Los datos de conexión y SMTP viven en `.env`. Para mostrar la estructura de la configuración se puede abrir [.env.example](../.env.example).
