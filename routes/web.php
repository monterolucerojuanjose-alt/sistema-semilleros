<?php

use App\Http\Controllers\CertificateController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EvaluacionController;
use App\Http\Controllers\EventoController;
use App\Http\Controllers\HistorialInscripcionesController;
use App\Http\Controllers\InscripcionEventoController;
use App\Http\Controllers\MisNotasController;
use App\Http\Controllers\NotificacionController;
use App\Http\Controllers\PagoController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProyectoController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\ResultadosEvaluacionController;
use App\Http\Controllers\RubricaController;
use App\Http\Controllers\SemilleroController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VerificacionCertificadoController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

// Verificación PÚBLICA de certificados (sin iniciar sesión): el QR del PDF
// apunta aquí. Máximo 30 consultas por minuto por visitante.
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/verificar', [VerificacionCertificadoController::class, 'index'])->name('certificados.verificar.form');
    Route::get('/verificar/{codigo}', [VerificacionCertificadoController::class, 'show'])
        ->where('codigo', '[A-Za-z0-9\-]{4,64}')
        ->name('certificados.verificar');
});

// Webhook de la pasarela de pagos (servidor a servidor, sin sesión). No lleva
// token CSRF (excluido en bootstrap/app.php): lo protege la firma del evento.
Route::post('/webhooks/pagos/wompi', [PagoController::class, 'webhookWompi'])
    ->middleware('throttle:120,1')
    ->name('webhooks.pagos.wompi');

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

// «verified» (corrección de los jurados): además de iniciar sesión, la cuenta
// debe tener el correo confirmado. Si no lo está, Laravel redirige a la
// pantalla «Verifica tu correo» (routes/auth.php, verification.notice), que
// queda fuera de este grupo para que siempre se pueda abrir y reenviar el enlace.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar.update');
    Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::resource('semilleros', SemilleroController::class);
    Route::put('semilleros/{semillero}/aprobar/{user}', [SemilleroController::class, 'approveJoin'])->name('semilleros.approve-join');
    // Corrección 2: el coordinador (o el administrador) inscribe y retira
    // estudiantes directamente. La política «gestionarMiembros» exige además
    // que sea de la misma facultad del semillero.
    Route::post('semilleros/{semillero}/miembros', [SemilleroController::class, 'agregarMiembro'])
        ->middleware('role:Administrador,Coordinador')
        ->name('semilleros.miembros.agregar');
    Route::delete('semilleros/{semillero}/miembros/{user}', [SemilleroController::class, 'quitarMiembro'])
        ->middleware('role:Administrador,Coordinador')
        ->name('semilleros.miembros.quitar');

    // «Mis Semilleros» del docente tutor: sus semilleros y las entregas de sus estudiantes.
    Route::middleware('role:Docente/Tutor')->group(function () {
        Route::get('mis-semilleros', [\App\Http\Controllers\MisSemillerosController::class, 'index'])->name('mis-semilleros');
        Route::get('mis-semilleros/{semillero}', [\App\Http\Controllers\MisSemillerosController::class, 'show'])->name('mis-semilleros.show');
    });

    // «Mi Semillero»: el semillero del estudiante y su proyecto, en un solo lugar.
    Route::get('mi-semillero', [\App\Http\Controllers\MiSemilleroController::class, 'index'])->middleware('role:Estudiante')->name('mi-semillero');
    Route::get('nuevo-proyecto', [ProyectoController::class, 'create'])->name('proyectos.create');
    Route::get('proyectos', [ProyectoController::class, 'index'])->name('proyectos.index');
    Route::post('proyectos', [ProyectoController::class, 'store'])->name('proyectos.store');
    Route::get('proyectos/{proyecto}', [ProyectoController::class, 'show'])->name('proyectos.show');
    Route::get('proyectos/{proyecto}/historial', [ProyectoController::class, 'history'])->name('proyectos.history');
    Route::get('proyectos/{proyecto}/edit', [ProyectoController::class, 'edit'])->name('proyectos.edit');
    Route::put('proyectos/{proyecto}', [ProyectoController::class, 'update'])->name('proyectos.update');
    Route::put('proyectos/{proyecto}/equipo', [ProyectoController::class, 'actualizarEquipo'])
        ->middleware('role:Coordinador')->name('proyectos.equipo.update');
    Route::delete('proyectos/{proyecto}', [ProyectoController::class, 'destroy'])->name('proyectos.destroy');
    Route::put('proyectos/{proyecto}/estado', [ProyectoController::class, 'changeStatus'])
        ->middleware('role:Administrador,Coordinador')
        ->name('proyectos.change-status');
    Route::post('proyectos/{proyecto}/version', [ProyectoController::class, 'uploadVersion'])->name('proyectos.upload-version');
    Route::get('versiones/{version}/descargar', [ProyectoController::class, 'downloadVersion'])->name('versiones.download');
    Route::get('versiones/{version}/retroalimentacion', [ProyectoController::class, 'descargarRetroalimentacion'])->name('versiones.retroalimentacion');
    Route::delete('versiones/{version}', [ProyectoController::class, 'deleteVersion'])->name('versiones.delete');

    // parameters() es obligatorio aquí: Route::resource singulariza en inglés y
    // generaba {inscripcione}, que no coincide con el $inscripcion del
    // controlador. Al no coincidir el nombre, Laravel inyectaba un modelo vacío
    // y «ver detalle» reventaba con «property autor_id on null».
    Route::resource('inscripciones', InscripcionEventoController::class)
        // Sin «edit»: el controlador no tiene esa pantalla (el estado se cambia
        // desde el detalle) y la ruta respondía con error 500.
        ->except(['create', 'store', 'edit'])
        ->parameters(['inscripciones' => 'inscripcion']);
    Route::get('inscripciones/{inscripcion}/comprobante', [InscripcionEventoController::class, 'comprobante'])->name('inscripciones.comprobante');
    Route::get('mis-inscripciones', [InscripcionEventoController::class, 'index'])->name('mis-inscripciones');

    // Pagos de inscripción: el estudiante paga su orden; el coordinador puede
    // confirmar a mano un pago recibido por otro medio.
    Route::get('pagos/{pago}/pagar', [PagoController::class, 'pagar'])->middleware('role:Estudiante')->name('pagos.pagar');
    // Pasarela de PRUEBAS (solo con PAGOS_DEMO=true; sin dinero real).
    Route::get('pagos/{pago}/pasarela-pruebas', [PagoController::class, 'pasarelaPruebas'])->middleware('role:Estudiante')->name('pagos.pasarela-pruebas');
    Route::post('pagos/{pago}/pasarela-pruebas', [PagoController::class, 'procesarPasarelaPruebas'])
        ->middleware(['role:Estudiante', 'throttle:20,1'])->name('pagos.pasarela-pruebas.procesar');
    Route::post('pagos/{pago}/confirmar', [PagoController::class, 'confirmarManual'])
        ->middleware('role:Administrador,Coordinador')->name('pagos.confirmar');

    Route::resource('certificados', CertificateController::class);
    Route::get('certificados/{certificado}/descargar', [CertificateController::class, 'descargar'])->name('certificados.descargar');
    // La verificación por código se retiró: la ruta apuntaba a un componente
    // «Certificados/Verificar» que no existe (el archivo es Verify.vue), así
    // que el botón siempre llevaba a una pantalla rota.
    Route::get('mis-certificados', [CertificateController::class, 'index'])->name('mis-certificados');

    Route::middleware('role:Estudiante')->group(function () {
        Route::get('mis-notas', [MisNotasController::class, 'index'])->name('mis-notas');
        Route::get('mis-notas/proyecto/{evaluacion}', [MisNotasController::class, 'showProyecto'])->name('mis-notas.proyecto');
        Route::get('mis-notas/{propuesta}', [MisNotasController::class, 'show'])->name('mis-notas.show');
        Route::post('eventos/{evento}/inscribir', [EventoController::class, 'inscribir'])->name('eventos.inscribir');
        Route::post('eventos/{evento}/cancelar-inscripcion', [EventoController::class, 'cancelarInscripcion'])->name('eventos.cancelar-inscripcion');
    });

    Route::middleware('role:Administrador,Coordinador,Docente/Tutor')->group(function () {
        Route::get('resultados-evaluacion', [ResultadosEvaluacionController::class, 'index'])->name('resultados-evaluacion.index');
        Route::get('resultados-evaluacion/{id}', [ResultadosEvaluacionController::class, 'show'])->name('resultados-evaluacion.show');
        Route::get('api/estadisticas-evaluacion', [ResultadosEvaluacionController::class, 'estadisticasGenerales'])->name('resultados-evaluacion.estadisticas');
    });

    Route::middleware('role:Administrador,Coordinador')->group(function () {
        Route::get('historial-inscripciones', [HistorialInscripcionesController::class, 'index'])->name('historial-inscripciones.index');
        Route::get('historial-inscripciones/{id}', [HistorialInscripcionesController::class, 'show'])->name('historial-inscripciones.show');


        Route::get('eventos/create', [EventoController::class, 'create'])->name('eventos.create');
        Route::post('eventos', [EventoController::class, 'store'])->name('eventos.store');
        Route::get('eventos/{evento}/participantes', [EventoController::class, 'participantes'])->name('eventos.participantes');
        Route::get('eventos/{evento}/edit', [EventoController::class, 'edit'])->name('eventos.edit');
        Route::put('eventos/{evento}', [EventoController::class, 'update'])->name('eventos.update');
        Route::delete('eventos/{evento}', [EventoController::class, 'destroy'])->name('eventos.destroy');

        Route::get('propuestas', [EventoController::class, 'propuestas'])->name('propuestas.index');
        Route::get('propuestas/pendientes', [EventoController::class, 'propuestas'])->name('propuestas.pendientes');
        Route::get('propuestas/{participante}', [EventoController::class, 'verPropuesta'])->name('propuestas.ver');
        Route::post('propuestas/{participante}/aprobar', [EventoController::class, 'aprobarPropuesta'])->name('propuestas.aprobar');
        Route::post('propuestas/{participante}/rechazar', [EventoController::class, 'rechazarPropuesta'])->name('propuestas.rechazar');
    });

    // Formato de inscripción diligenciado (PDF): gestión del programa, jurados
    // asignados y el propio equipo. El controlador verifica quién puede verlo.
    Route::get('propuestas/{participante}/formato', [EventoController::class, 'formatoInscripcionPdf'])->name('propuestas.formato');

    // Rúbricas: solo Administrador y Coordinador. Se CREAN únicamente al crear
    // un evento (y ahí se puede reutilizar una anterior); aquí se consultan,
    // editan o eliminan.
    Route::middleware('role:Administrador,Coordinador')->group(function () {
        Route::resource('rubricas', RubricaController::class)->except(['create', 'store']);
    });

    // IMPORTANTE: las rutas con nombre fijo (ranking, create, ...) deben ir
    // ANTES de evaluaciones/{evaluacion}. Si no, el comodín captura la palabra
    // como si fuera un id y la página responde 404.
    Route::get('evaluaciones', [EvaluacionController::class, 'index'])->name('evaluaciones.index');
    Route::get('evaluaciones/proyectos-asignados', [EvaluacionController::class, 'proyectosAsignados'])->name('evaluaciones.proyectos-asignados');
    Route::get('evaluaciones/create', [EvaluacionController::class, 'create'])->name('evaluaciones.create');
    Route::get('evaluaciones/ranking', [EvaluacionController::class, 'ranking'])->name('evaluaciones.ranking');
    Route::get('evaluaciones/proyecto/{id}/resultados', [EvaluacionController::class, 'projectResults'])->name('evaluaciones.project-results');
    Route::get('evaluaciones/jurado/{id}', [EvaluacionController::class, 'juradoEvaluations'])->name('evaluaciones.jurado');
    Route::post('evaluaciones', [EvaluacionController::class, 'store'])->name('evaluaciones.store');
    Route::get('evaluaciones/{evaluacion}', [EvaluacionController::class, 'show'])->name('evaluaciones.show');

    Route::get('api/dashboard/resumen-general', [DashboardController::class, 'getResumenGeneral'])->name('dashboard.resumen-general');
    Route::get('api/dashboard/proyectos-por-estado', [DashboardController::class, 'getProyectosPorEstado'])->name('dashboard.proyectos-por-estado');
    Route::get('api/dashboard/proyectos-por-semillero', [DashboardController::class, 'getProyectosPorSemillero'])->name('dashboard.proyectos-por-semillero');
    Route::get('api/dashboard/ranking-proyectos', [DashboardController::class, 'getRankingProyectos'])->name('dashboard.ranking-proyectos');
    Route::get('api/dashboard/participacion-por-rol', [DashboardController::class, 'getParticipacionPorRol'])->name('dashboard.participacion-por-rol');
    Route::get('api/dashboard/evaluaciones-por-rubrica', [DashboardController::class, 'getEvaluacionesPorRubrica'])->name('dashboard.evaluaciones-por-rubrica');
    Route::get('api/dashboard/inscripciones-por-tipo', [DashboardController::class, 'getInscripcionesPorTipo'])->name('dashboard.inscripciones-por-tipo');
    Route::get('api/dashboard/estadisticas-mensuales', [DashboardController::class, 'getEstadisticasMensuales'])->name('dashboard.estadisticas-mensuales');

    Route::get('reportes', [ReporteController::class, 'index'])->name('reportes.index');
    Route::post('reportes/exportar', [ReporteController::class, 'exportarPDF'])->name('reportes.exportar');
    Route::get('reportes/preview', [ReporteController::class, 'preview'])->name('reportes.preview');

    // Bandeja propia: cualquier usuario autenticado gestiona sus notificaciones.
    Route::get('notificaciones', [NotificacionController::class, 'index'])->name('notificaciones.index');
    Route::put('notificaciones/marcar-todas-leidas', [NotificacionController::class, 'markAllAsRead'])->name('notificaciones.mark-all-read');
    Route::put('notificaciones/{id}/leida', [NotificacionController::class, 'markAsRead'])->name('notificaciones.mark-read');
    Route::delete('notificaciones/eliminar-leidas', [NotificacionController::class, 'destroyRead'])->name('notificaciones.destroy-read');
    Route::delete('notificaciones/{id}', [NotificacionController::class, 'destroy'])->name('notificaciones.destroy');

    // Emitir anuncios está restringido al Administrador (HU-09). Recibirlas y
    // gestionarlas es de todos los usuarios autenticados (HU-37 y HU-38).
    Route::middleware('role:Administrador')->group(function () {
        Route::get('notificaciones/crear', [NotificacionController::class, 'create'])->name('notificaciones.create');
        Route::post('notificaciones/enviar', [NotificacionController::class, 'enviar'])->name('notificaciones.enviar');
    });

    Route::prefix('api')->group(function () {
        Route::get('notificaciones/no-leidas', [NotificacionController::class, 'noLeidas'])->name('api.notificaciones.no-leidas');
        Route::get('notificaciones/stats', [NotificacionController::class, 'stats'])->name('api.notificaciones.stats');

        Route::middleware('role:Administrador,Coordinador')->group(function () {
        });
    });

    Route::middleware('role:Administrador')->group(function () {
        Route::resource('users', UserController::class);
        Route::post('users/{user}/assign-role', [UserController::class, 'assignRole'])->name('users.assign-role');
        Route::delete('users/{user}/remove-role', [UserController::class, 'removeRole'])->name('users.remove-role');
        Route::post('users/{user}/toggle-estado', [UserController::class, 'toggleEstado'])->name('users.toggle-estado');
        Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
        Route::get('users/role/{role}', [UserController::class, 'getByRole'])->name('users.by-role');
        Route::get('users/stats/roles', [UserController::class, 'getRoleStats'])->name('users.role-stats');
    });

    Route::middleware('role:Docente/Tutor')->group(function () {
        Route::redirect('estudiantes', '/mis-semilleros');
    });

    Route::middleware('role:Jurado,Docente/Tutor')->group(function () {
        Route::get('mis-proyectos-evaluar', [EventoController::class, 'proyectosAsignados'])->name('proyectos.asignados');
        Route::get('proyectos/{participante}/evaluar', [EventoController::class, 'mostrarFormularioEvaluacion'])->name('proyectos.formulario-evaluacion');
        Route::post('proyectos/{participante}/evaluar', [EventoController::class, 'evaluarProyecto'])->name('proyectos.evaluar');
    });

    Route::get('eventos', [EventoController::class, 'index'])->name('eventos.index');
    Route::get('eventos/{evento}', [EventoController::class, 'show'])->name('eventos.show');
});

require __DIR__ . '/auth.php';
