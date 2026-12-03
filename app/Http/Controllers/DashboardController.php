<?php

namespace App\Http\Controllers;

use App\Models\Semillero;
use App\Models\User;
use App\Models\Proyecto;
use App\Models\InscripcionEvento;
use App\Models\Evaluacion;
use App\Models\Certificate;
use App\Models\EventoParticipante;
use App\Models\Rubrica;
use App\Policies\SemilleroPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function index(): Response
    {
        $user = auth()->user();
        $user->load('roles');
        $rol = $user->roles->first()?->name ?? 'Estudiante';

        return Inertia::render('Dashboard', [
            'auth' => [
                'user' => $user,
            ],
            'puedeCrearSemillero' => $user->can('create', Semillero::class),
            'stats' => $this->getDashboardStats($user, $rol),
            // Trabajo pendiente del jurado, para que entre y sepa qué le falta.
            'pendientesJurado' => $rol === 'Jurado'
                ? EventoParticipante::porEvaluador($user->id)
                    ->where('estado', 'aprobado')
                    ->whereNot(fn ($q) => $q->evaluadasPor($user->id))
                    ->with(['evento:id,titulo,estado,fecha_inicio,fecha_fin', 'usuario:id,name'])
                    ->orderBy('created_at')
                    ->limit(5)
                    ->get()
                    ->map(fn ($p) => [
                        'id' => $p->id,
                        'titulo' => $p->titulo_proyecto ?: 'Proyecto sin título',
                        'estudiante' => $p->usuario?->name,
                        'evento' => $p->evento?->titulo,
                        'aula' => $p->aula,
                        'horario' => $p->horario,
                        'ventana' => $p->evento?->ventanaEvaluacion(),
                    ])
                : null,
            // Contenido real para que ningún rol entre a una pantalla vacía.
            'proximosEventos' => $rol === 'Jurado' ? [] : $this->proximosEventos($user),
            'actividadReciente' => $this->actividadReciente($user, $rol),
            'ultimasNotificaciones' => $this->ultimasNotificaciones($user),
        ]);
    }

    /**
     * Eventos académicos que están por comenzar.
     */
    private function proximosEventos(User $user): array
    {
        return \App\Models\Evento::where('estado', 'activo')
            ->visiblesPara($user)
            ->where('fecha_inicio', '>=', now())
            ->orderBy('fecha_inicio')
            ->limit(4)
            ->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'titulo' => $e->titulo,
                'ubicacion' => $e->ubicacion,
                'fecha_inicio' => $e->fecha_inicio,
                'dias_restantes' => max(0, (int) now()->startOfDay()->diffInDays($e->fecha_inicio->startOfDay(), false)),
            ])
            ->all();
    }

    /**
     * Últimos movimientos que el usuario puede ver según su rol.
     */
    private function actividadReciente(User $user, string $rol): array
    {
        if (in_array($rol, ['Administrador', 'Coordinador'], true)) {
            return EventoParticipante::paraGestion($user)
                ->whereIn('estado', ['pendiente', 'rechazado', ...EventoParticipante::ESTADOS_ACEPTADOS])
                ->with(['usuario:id,name', 'evento:id,titulo'])
                ->latest()
                ->limit(6)
                ->get()
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'texto' => $p->titulo_proyecto ?: 'Propuesta sin título',
                    'autor' => $p->usuario?->name ?? 'Estudiante',
                    'contexto' => $p->evento?->titulo,
                    'fecha' => $p->created_at,
                    'estado' => $p->estado_texto,
                    'url' => route('propuestas.ver', $p, false),
                ])
                ->all();
        }

        $proyectos = match ($rol) {
            'Docente/Tutor' => Proyecto::whereIn('semillero_id', $user->semillerosComoTutor()->select('semilleros.id')),
            'Estudiante' => $this->proyectosDelEstudiante($user),
            default => null,
        };
        if (! $proyectos) {
            return [];
        }

        return $proyectos->with([
            'autor:id,name',
            'semillero:id,nombre',
            'ultimaVersion' => fn ($version) => $version->select([
                'versiones_proyecto.id', 'versiones_proyecto.proyecto_id',
            ]),
        ])
            ->latest()
            ->limit(6)
            ->get()
            ->map(fn (Proyecto $proyecto) => [
                'id' => $proyecto->id,
                'texto' => $proyecto->titulo,
                'autor' => $proyecto->autor?->name,
                'contexto' => $proyecto->semillero?->nombre,
                'estado' => $proyecto->ultimaVersion ? 'Con entrega' : 'Sin entrega',
                'fecha' => $proyecto->created_at,
                'url' => $rol === 'Estudiante'
                    ? route('mi-semillero', ['semillero' => $proyecto->semillero_id], false)
                    : route('mis-semilleros.show', $proyecto->semillero_id, false),
            ])->all();
    }

    private function proyectosDelEstudiante(User $user): Builder
    {
        return Proyecto::delEstudiante($user)
            ->whereIn('semillero_id', $user->semillerosAprobados()->select('semilleros.id'));
    }

    /**
     * Avisos sin leer, para que se vean apenas entra.
     */
    private function ultimasNotificaciones($user): array
    {
        return \App\Models\Notificacion::where('usuario_id', $user->id)
            ->where('leida', false)
            ->latest()
            ->limit(4)
            ->get()
            ->map(fn ($n) => [
                'id' => $n->id,
                'titulo' => $n->titulo,
                'mensaje' => $n->mensaje,
                'tipo' => $n->tipo,
                'fecha' => $n->created_at,
                'url' => $n->datos_adicionales['url'] ?? null,
            ])
            ->all();
    }

    /**
     * Obtener resumen general del sistema
     */
    public function getResumenGeneral(): JsonResponse
    {
        $user = auth()->user();

        if (!$user->hasAnyRole(['Administrador', 'Coordinador'])) {
            abort(403, 'No tienes permisos para acceder a estas estadísticas.');
        }

        $resumen = [
            'totalUsuarios' => User::count(),
            'totalProyectos' => Proyecto::count(),
            'totalSemilleros' => Semillero::count(),
            'totalInscripciones' => InscripcionEvento::count(),
            'totalEvaluaciones' => Evaluacion::count(),
            'totalCertificados' => Certificate::count(),
            'proyectosAprobados' => Proyecto::where('estado', 'Aprobado')->count(),
            'proyectosPendientes' => Proyecto::whereIn('estado', ['Inscrito', 'En revisión'])->count(),
            'proyectosRechazados' => Proyecto::where('estado', 'Rechazado')->count(),
            'semillerosActivos' => Semillero::where('estado', 'activo')->count(),
        ];

        return response()->json($resumen);
    }

    /**
     * Obtener proyectos por estado
     */
    public function getProyectosPorEstado(): JsonResponse
    {
        $user = auth()->user();

        if (!$user->hasAnyRole(['Administrador', 'Coordinador'])) {
            abort(403, 'No tienes permisos para acceder a estas estadísticas.');
        }

        $proyectos = Proyecto::selectRaw('estado, COUNT(*) as cantidad')
            ->groupBy('estado')
            ->get()
            ->mapWithKeys(function ($item) {
                return [$item->estado => $item->cantidad];
            });

        return response()->json($proyectos);
    }

    /**
     * Obtener proyectos por semillero
     */
    public function getProyectosPorSemillero(): JsonResponse
    {
        $user = auth()->user();

        if (!$user->hasAnyRole(['Administrador', 'Coordinador'])) {
            abort(403, 'No tienes permisos para acceder a estas estadísticas.');
        }

        $proyectos = Proyecto::join('semilleros', 'proyectos.semillero_id', '=', 'semilleros.id')
            ->selectRaw('semilleros.nombre, COUNT(*) as cantidad')
            ->groupBy('semilleros.nombre')
            ->orderBy('cantidad', 'desc')
            ->get();

        return response()->json($proyectos);
    }

    /**
     * Obtener ranking de proyectos de eventos evaluados por jurados
     */
    public function getRankingProyectos(): JsonResponse
    {
        $user = auth()->user();

        if (!$user->hasAnyRole(['Administrador', 'Coordinador'])) {
            abort(403, 'No tienes permisos para acceder a estas estadísticas.');
        }

        // Obtener proyectos de eventos evaluados por jurados
        $ranking = \App\Models\EventoParticipante::paraGestion($user)->with(['usuario', 'evento'])
            ->whereNotNull('evaluador_id')
            ->where('estado_evaluacion', 'evaluado')
            ->whereNotNull('nota_final')
            ->orderBy('nota_final', 'desc')
            ->limit(10)
            ->get()
            ->map(function ($participante, $index) {
                return [
                    'posicion' => $index + 1,
                    'titulo' => $participante->titulo_proyecto ?: 'Proyecto de Evento',
                    'autor' => $participante->usuario->name,
                    'semillero' => $participante->evento->titulo, // Usar el nombre del evento como "semillero"
                    'nota_promedio' => round($participante->nota_final, 2),
                    'total_evaluaciones' => 1, // Cada participante tiene una evaluación
                ];
            });

        return response()->json($ranking);
    }

    /**
     * Obtener participación por rol
     */
    public function getParticipacionPorRol(): JsonResponse
    {
        $user = auth()->user();

        if (!$user->hasAnyRole(['Administrador', 'Coordinador'])) {
            abort(403, 'No tienes permisos para acceder a estas estadísticas.');
        }

        $participacion = User::join('model_has_roles', 'users.id', '=', 'model_has_roles.model_id')
            ->join('roles', 'model_has_roles.role_id', '=', 'roles.id')
            ->whereIn('roles.name', \App\Support\RolesDisponibles::nombres())
            ->selectRaw('roles.name as rol, COUNT(*) as cantidad')
            ->groupBy('roles.name')
            ->get();

        return response()->json($participacion);
    }

    /**
     * Obtener estadísticas de evaluaciones por rúbrica
     */
    public function getEvaluacionesPorRubrica(): JsonResponse
    {
        $user = auth()->user();

        if (!$user->hasAnyRole(['Administrador', 'Coordinador'])) {
            abort(403, 'No tienes permisos para acceder a estas estadísticas.');
        }

        $evaluaciones = Evaluacion::join('rubricas', 'evaluaciones.rubrica_id', '=', 'rubricas.id')
            ->selectRaw('rubricas.nombre, AVG(evaluaciones.nota_final) as promedio, COUNT(*) as total')
            ->groupBy('rubricas.id', 'rubricas.nombre')
            ->get()
            ->map(function ($item) {
                return [
                    'rubrica' => $item->nombre,
                    'promedio' => round($item->promedio, 2),
                    'total' => $item->total,
                ];
            });

        return response()->json($evaluaciones);
    }

    /**
     * Obtener inscripciones por tipo
     */
    public function getInscripcionesPorTipo(): JsonResponse
    {
        $user = auth()->user();

        if (!$user->hasAnyRole(['Administrador', 'Coordinador'])) {
            abort(403, 'No tienes permisos para acceder a estas estadísticas.');
        }

        $inscripciones = InscripcionEvento::selectRaw('tipo, COUNT(*) as cantidad')
            ->groupBy('tipo')
            ->get()
            ->mapWithKeys(function ($item) {
                return [$item->tipo => $item->cantidad];
            });

        return response()->json($inscripciones);
    }

    /**
     * Obtener estadísticas mensuales
     */
    public function getEstadisticasMensuales(): JsonResponse
    {
        $user = auth()->user();

        if (!$user->hasAnyRole(['Administrador', 'Coordinador'])) {
            abort(403, 'No tienes permisos para acceder a estas estadísticas.');
        }

        $meses = [];
        for ($i = 11; $i >= 0; $i--) {
            $fecha = now()->subMonths($i);
            $meses[] = [
                'mes' => $fecha->format('Y-m'),
                'nombre' => $fecha->format('M Y'),
                'proyectos' => Proyecto::whereYear('created_at', $fecha->year)
                    ->whereMonth('created_at', $fecha->month)
                    ->count(),
                'inscripciones' => InscripcionEvento::whereYear('created_at', $fecha->year)
                    ->whereMonth('created_at', $fecha->month)
                    ->count(),
                'evaluaciones' => Evaluacion::whereYear('created_at', $fecha->year)
                    ->whereMonth('created_at', $fecha->month)
                    ->count(),
            ];
        }

        return response()->json($meses);
    }

    private function getDashboardStats(User $user, string $role): array
    {
        switch ($role) {
            case 'Administrador':
                return [
                    'totalUsuarios' => User::count(),
                    'totalProyectos' => Proyecto::count(),
                    'totalSemilleros' => Semillero::count(),
                    'totalCertificados' => Certificate::count(),
                    'semillerosActivos' => Semillero::where('estado', 'activo')->count(),
                    'proyectosAprobados' => Proyecto::where('estado', 'Aprobado')->count(),
                    'totalEvaluaciones' => Evaluacion::count(),
                    'totalInscripciones' => InscripcionEvento::count(),
                ];

            case 'Coordinador':
                $semilleros = Semillero::where('facultad', $user->facultad ?? '__sin_facultad__')
                    ->when(SemilleroPolicy::programaDelCoordinador($user), fn ($q, $programa) => $q->where('programa', $programa));
                $proyectos = Proyecto::whereIn('semillero_id', Semillero::visiblesPara($user)->select('id'));

                return [
                    'totalUsuarios' => User::count(),
                    'totalProyectos' => (clone $proyectos)->count(),
                    'totalSemilleros' => (clone $semilleros)->count(),
                    'totalCertificados' => Certificate::count(),
                    'semillerosActivos' => $semilleros->activos()->count(),
                    'proyectosAprobados' => $proyectos->where('estado', 'Aprobado')->count(),
                    'totalEvaluaciones' => EventoParticipante::paraGestion($user)->whereNotNull('evaluador_id')->count(),
                    'totalInscripciones' => InscripcionEvento::count(),
                ];

            case 'Docente/Tutor':
                return [
                    'misSemilleros' => Semillero::where('tutor_id', $user->id)->count(),
                    'semillerosActivos' => Semillero::where('tutor_id', $user->id)->where('estado', 'activo')->count(),
                    'evaluacionesPendientes' => EventoParticipante::porEvaluador($user->id)
                        ->where('estado', 'aprobado')
                        ->whereNot(fn ($q) => $q->evaluadasPor($user->id))
                        ->count(),
                    'misProyectos' => Proyecto::whereHas('semillero', function($query) use ($user) {
                        $query->where('tutor_id', $user->id);
                    })->count(),
                ];

            case 'Estudiante':
                return [
                    'misProyectos' => $this->proyectosDelEstudiante($user)->count(),
                    'inscripcionesActivas' => $user->semillerosAprobados()->count(),
                    'misInscripciones' => InscripcionEvento::porUsuario($user->id)->count()
                        + EventoParticipante::porUsuario($user->id)
                            ->whereIn('estado', ['pendiente', 'rechazado', ...EventoParticipante::ESTADOS_ACEPTADOS])
                            ->count(),
                    'misCertificados' => Certificate::where('user_id', $user->id)->count(),
                ];

            case 'Jurado':
                // Los proyectos que evalúa un jurado son los que le asignan
                // desde los eventos; el rol no emite certificados, así que ese
                // indicador no aplica aquí.
                $asignados = EventoParticipante::porEvaluador($user->id)->where('estado', 'aprobado');

                $notasPropias = (clone $asignados)
                    ->evaluadasPor($user->id)
                    ->with(['evaluaciones' => fn ($q) => $q->where('jurado_id', $user->id)->where('estado', 'Evaluado')])
                    ->get()
                    ->map(fn ($p) => $p->evaluaciones->first()?->nota_final ?? $p->nota_final)
                    ->filter(fn ($nota) => $nota !== null);

                return [
                    'evaluacionesPendientes' => (clone $asignados)
                        ->whereNot(fn ($q) => $q->evaluadasPor($user->id))
                        ->count(),
                    'proyectosEvaluados' => $notasPropias->count(),
                    'calificacionPromedio' => round($notasPropias->avg() ?? 0, 2),
                    'totalAsignados' => (clone $asignados)->count(),
                ];

            default:
                return [];
        }
    }
}
