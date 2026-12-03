<?php

namespace App\Http\Controllers;

use App\Models\Evaluacion;
use App\Models\EventoParticipante;
use App\Models\Proyecto;
use App\Models\Rubrica;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class EvaluacionController extends Controller
{
    use AuthorizesRequests;

    public function __construct()
    {
        $this->middleware(['auth', 'verified']);
    }

    /**
     * Mostrar lista de evaluaciones
     */
    public function index(Request $request): Response
    {
        $user = auth()->user();
        $esGestor = $user->hasRole(['Administrador', 'Coordinador']);
        $esEvaluador = $user->hasRole(['Jurado', 'Docente/Tutor']);
        // Jurados y tutores: solo las propuestas de evento que se les asignaron.
        $soloEventos = ! $esGestor;

        abort_unless($esGestor || $esEvaluador, 403, 'No tienes permisos para ver evaluaciones.');

        // Esta tabla es sólo para evaluaciones de proyectos de catálogo: las
        // de propuestas de evento (evento_participante_id) ya se muestran
        // aparte, en «Propuestas de evento calificadas» más abajo. Sin este
        // filtro aparecían aquí también, con el proyecto en blanco («Proyecto
        // eliminado») porque esas filas no tienen proyecto_id.
        $query = Evaluacion::with(['proyecto.autor', 'jurado', 'rubrica'])->whereNotNull('proyecto_id');

        if (! $esGestor) {
            $query->where('jurado_id', $user->id);
        }

        // Los filtros de búsqueda y rúbrica no se aplicaban: el botón «Aplicar
        // filtros» recargaba la pantalla sin cambiar nada. Se corrige aquí.
        $search = trim($request->string('search')->toString());
        $rubricaId = $request->get('rubrica_id');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('proyecto', fn ($p) => $p->where('titulo', 'like', "%{$search}%")
                        ->orWhere('codigo', 'like', "%{$search}%"))
                    ->orWhereHas('jurado', fn ($j) => $j->where('name', 'like', "%{$search}%"));
            });
        }

        if ($rubricaId) {
            $query->where('rubrica_id', $rubricaId);
        }

        // Resumen sobre TODO lo que el filtro deja ver, no solo la página
        // actual, para que los indicadores no cambien al pasar de página.
        $notas = $soloEventos ? collect() : (clone $query)->pluck('nota_final')->map(fn ($n) => (float) $n);

        $evaluaciones = $soloEventos ? null : $query->orderByDesc('created_at')->paginate(15)->withQueryString();

        $evaluacionesEventos = null;
        if ($esEvaluador) {
            $evaluacionPropia = fn ($q) => $q->where('jurado_id', $user->id)->where('estado', 'Evaluado');
            $evaluacionesEventos = EventoParticipante::porEvaluador($user->id)
                ->evaluadasPor($user->id)
                ->when($search, fn ($q) => $q->where(function ($q) use ($search) {
                    $q->where('titulo_proyecto', 'like', "%{$search}%")
                        ->orWhereHas('evento', fn ($q) => $q->where('titulo', 'like', "%{$search}%"))
                        ->orWhereHas('usuario', fn ($q) => $q->where('name', 'like', "%{$search}%"));
                }))
                ->when($rubricaId, fn ($q) => $q->whereHas('evaluaciones', fn ($q) => $evaluacionPropia($q)->where('rubrica_id', $rubricaId)))
                ->with(['evento:id,titulo,nota_aprobatoria', 'usuario:id,name,avatar_path', 'evaluaciones' => fn ($q) => $evaluacionPropia($q)->latest('id')])
                ->orderByDesc('fecha_evaluacion')
                ->get()
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'evaluacion_id' => $p->evaluaciones->first()?->id,
                    'titulo' => $p->titulo_proyecto ?: 'Proyecto sin título',
                    'estudiante' => $p->usuario?->name,
                    'usuario' => $p->usuario?->only(['id', 'name', 'avatar_url']),
                    'evento' => $p->evento?->titulo,
                    'modalidad' => $p->modalidad,
                    'nota_aprobatoria' => (float) ($p->evento?->nota_aprobatoria ?? 60),
                    ...($p->calificacionDelEvaluador($p->evaluaciones->first()) ?? []),
                ])->sortByDesc('fecha_evaluacion')->values();
        }

        // Notas de las propuestas de evento, para sumarlas al resumen del
        // jurado: para él, ambas son simplemente "proyectos que calificó".
        $notasEventos = $evaluacionesEventos?->pluck('nota_final')->map(fn ($n) => (float) $n) ?? collect();
        $notasCombinadas = $notas->concat($notasEventos);

        // Lo que aún le falta por calificar (para el botón de la cabecera).
        $pendientes = $esEvaluador
            ? EventoParticipante::porEvaluador($user->id)->where('estado', 'aprobado')
                ->whereNot(fn ($q) => $q->evaluadasPor($user->id))->count()
            : 0;

        return Inertia::render('Evaluaciones/Index', [
            'pendientes' => $pendientes,
            'evaluaciones' => $evaluaciones,
            'evaluacionesEventos' => $evaluacionesEventos,
            'soloEventos' => $soloEventos,
            'puedeVerResultadosSemilleros' => $user->hasRole('Docente/Tutor'),
            'resumen' => [
                'total' => $notasCombinadas->count(),
                'promedio' => $notasCombinadas->isEmpty() ? null : round($notasCombinadas->avg(), 2),
                'mejor_nota' => $notasCombinadas->isEmpty() ? null : round($notasCombinadas->max(), 2),
                // Sólo tiene sentido para el administrador o el coordinador,
                // que ven evaluaciones de varios jurados a la vez.
                'jurados_distintos' => $esGestor
                    ? (clone $query)->distinct('jurado_id')->count('jurado_id')
                    : null,
            ],
            'rubricas' => Rubrica::select('id', 'nombre')->orderBy('nombre')->get(),
            'filters' => [
                'search' => $search,
                'rubrica_id' => $rubricaId,
            ],
        ]);
    }

    /**
     * Mostrar proyectos asignados a un jurado para evaluar
     */
    public function proyectosAsignados(): RedirectResponse
    {
        // Antes listaba todos los proyectos aprobados. Los jurados y tutores
        // solo califican lo que se les asigna: «Evaluar proyectos».
        return redirect()->route('proyectos.asignados');
    }

    /**
     * Ya no se califican proyectos de semillero sueltos: los jurados y tutores
     * solo califican las propuestas de evento que se les asignan
     * (EventoController::evaluarProyecto). Estas rutas antiguas llevan a la
     * bandeja de lo asignado o se rechazan.
     */
    public function create(): RedirectResponse
    {
        return redirect()->route('proyectos.asignados');
    }

    public function store(): never
    {
        abort(403, 'Solo puedes calificar las propuestas de evento que se te asignan.');
    }

    /**
     * Mostrar evaluación específica
     */
    public function show(Evaluacion $evaluacion): Response
    {
        $user = auth()->user();

        // Verificar permisos
        if (!$user->hasRole(['Administrador', 'Coordinador']) &&
            $evaluacion->jurado_id !== $user->id) {
            abort(403, 'No tienes permisos para ver esta evaluación.');
        }

        $evaluacion->load([
            'proyecto.autor',
            // La pantalla muestra el semillero del proyecto; sin cargarlo,
            // la página quedaba en blanco.
            'proyecto.semillero',
            'eventoParticipante.evento',
            'eventoParticipante.usuario',
            'jurado',
            'rubrica.criterios',
            'detalleEvaluaciones.criterio'
        ]);

        return Inertia::render('Evaluaciones/Show', [
            'evaluacion' => $evaluacion,
        ]);
    }

    /**
     * Obtener resultados de un proyecto específico
     */
    public function projectResults($proyectoId)
    {
        $proyecto = Proyecto::with([
            'evaluaciones.jurado',
            'evaluaciones.detalleEvaluaciones.criterio',
            'autor',
            'semillero'
        ])->findOrFail($proyectoId);

        $evaluacionesCompletas = $proyecto->evaluaciones()
            ->where('estado', 'Evaluado')
            ->get();

        $promedio = $proyecto->promedio_evaluaciones;
        $totalEvaluaciones = $proyecto->total_evaluaciones;

        // Calcular estadísticas por criterio
        $estadisticasCriterios = [];
        if ($evaluacionesCompletas->isNotEmpty()) {
            $criterios = $proyecto->evaluaciones->first()->rubrica->criterios;

            foreach ($criterios as $criterio) {
                $puntajes = [];
                foreach ($evaluacionesCompletas as $evaluacion) {
                    $detalle = $evaluacion->detalleEvaluaciones
                        ->where('criterio_id', $criterio->id)
                        ->first();

                    if ($detalle) {
                        $puntajes[] = $detalle->puntaje;
                    }
                }

                $estadisticasCriterios[] = [
                    'criterio' => $criterio->criterio,
                    'peso' => $criterio->peso,
                    'puntaje_promedio' => count($puntajes) > 0 ? round(array_sum($puntajes) / count($puntajes), 2) : 0,
                    'puntaje_maximo' => $criterio->puntaje_maximo,
                    'total_evaluaciones' => count($puntajes),
                ];
            }
        }

        return response()->json([
            'proyecto' => $proyecto,
            'promedio' => $promedio,
            'total_evaluaciones' => $totalEvaluaciones,
            'estadisticas_criterios' => $estadisticasCriterios,
            'evaluaciones' => $evaluacionesCompletas,
        ]);
    }

    /**
     * Obtener evaluaciones de un jurado específico
     */
    public function juradoEvaluations($juradoId)
    {
        $user = auth()->user();

        // Verificar permisos
        if (!$user->hasRole(['Administrador', 'Coordinador']) &&
            $user->id != $juradoId) {
            abort(403, 'No tienes permisos para ver estas evaluaciones.');
        }

        $evaluaciones = Evaluacion::where('jurado_id', $juradoId)
            ->with(['proyecto.autor', 'rubrica'])
            ->orderBy('created_at', 'desc')
            ->get();

        $jurado = \App\Models\User::findOrFail($juradoId);

        return response()->json([
            'jurado' => $jurado,
            'evaluaciones' => $evaluaciones,
            'total_evaluaciones' => $evaluaciones->count(),
            'promedio_notas' => $evaluaciones->where('estado', 'Evaluado')->avg('nota_final'),
        ]);
    }

    /**
     * Obtener ranking de proyectos
     */
    public function ranking()
    {
        // No existe una EvaluacionPolicy, así que authorize() denegaba esta
        // pantalla a todos los roles. Se controla por rol, igual que index().
        if (! auth()->user()->hasRole(['Administrador', 'Coordinador', 'Docente/Tutor'])) {
            abort(403, 'No tienes permisos para consultar el ranking de proyectos.');
        }

        $proyectos = Proyecto::where('estado', 'Aprobado')
            ->with(['autor', 'semillero'])
            ->get()
            ->map(function ($proyecto) {
                return [
                    'id' => $proyecto->id,
                    'titulo' => $proyecto->titulo,
                    'codigo' => $proyecto->codigo,
                    'autor' => $proyecto->autor->name,
                    'semillero' => $proyecto->semillero->nombre,
                    'promedio' => $proyecto->promedio_evaluaciones,
                    'total_evaluaciones' => $proyecto->total_evaluaciones,
                    'evaluado' => $proyecto->evaluado,
                ];
            })
            ->filter(function ($proyecto) {
                return $proyecto['evaluado']; // Solo proyectos evaluados
            })
            ->sortByDesc('promedio')
            ->values();

        return response()->json([
            'ranking' => $proyectos,
            'total_proyectos' => $proyectos->count(),
        ]);
    }
}
