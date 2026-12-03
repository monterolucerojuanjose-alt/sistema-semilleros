<?php

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Models\InscripcionEvento;
use App\Models\Evaluacion;
use App\Models\User;
use App\Models\Semillero;
use App\Models\Evento;
use App\Models\EventoParticipante;
use App\Support\CatalogoAcademico;
use App\Support\CatalogosEvento;
use App\Support\Etiquetas;
use App\Support\ReportePostulaciones;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\TablaExport;
use App\Models\Certificate;
use App\Support\Reportes\TablaReporte;

class ReporteController extends Controller
{
    use \App\Support\NumeracionPdf;

    /**
     * Filtros que respeta cada tipo de reporte, y a qué fecha se refiere el
     * rango «desde/hasta» en cada uno.
     *
     * Antes la pantalla dejaba elegir cualquier filtro con cualquier reporte y
     * el documento lo anunciaba como aplicado aunque la consulta lo ignorara
     * (un reporte de semilleros decía «Evento: …» sin filtrar por evento). Los
     * filtros que no aplican se descartan aquí, y la pantalla recibe esta
     * misma tabla para mostrar sólo los que tienen efecto.
     */
    public const FILTROS_POR_TIPO = [
        'postulaciones' => ['evento_id', 'semillero_id', 'estado', 'modalidad', 'facultad', 'programa', 'estado_evaluacion', 'fecha_inicio', 'fecha_fin'],
        'semilleros' => ['semillero_id', 'fecha_inicio', 'fecha_fin'],
        'proyectos' => ['evento_id', 'semillero_id', 'estado', 'fecha_inicio', 'fecha_fin'],
        'eventos' => ['evento_id', 'estado', 'fecha_inicio', 'fecha_fin'],
        'inscripciones' => ['evento_id', 'semillero_id', 'estado', 'tipo', 'fecha_inicio', 'fecha_fin'],
        'evaluaciones' => ['evento_id', 'semillero_id', 'estado', 'fecha_inicio', 'fecha_fin'],
        'participantes' => ['evento_id', 'semillero_id', 'estado', 'facultad', 'programa', 'fecha_inicio', 'fecha_fin'],
        'certificados' => ['evento_id', 'semillero_id', 'tipo_certificado', 'estado', 'facultad', 'programa', 'fecha_inicio', 'fecha_fin'],
    ];

    public const FECHA_POR_TIPO = [
        'postulaciones' => 'fecha del primer envío de la propuesta',
        'semilleros' => 'fecha de creación del semillero',
        'proyectos' => 'fecha de registro del proyecto',
        'eventos' => 'fecha de inicio del evento',
        'inscripciones' => 'fecha de inscripción',
        'evaluaciones' => 'fecha de evaluación',
        'participantes' => 'fecha de registro del usuario',
        'certificados' => 'fecha de emisión del certificado',
    ];

    public function __construct()
    {
        $this->middleware('auth');
    }

    /** Conserva sólo los filtros con valor que el tipo de reporte respeta. */
    private function filtrosAplicables(string $tipoReporte, array $filtros): array
    {
        return array_filter(
            array_intersect_key($filtros, array_flip(self::FILTROS_POR_TIPO[$tipoReporte] ?? [])),
            fn ($valor) => $valor !== null && $valor !== ''
        );
    }

    /**
     * Mostrar vista de reportes
     */
    public function index()
    {
        $user = auth()->user();

        if (!$user->hasAnyRole(['Administrador', 'Coordinador'])) {
            abort(403, 'No tienes permisos para acceder a los reportes.');
        }

        // El coordinador solo elige entre los semilleros de su programa.
        $programa = $this->programaRestringido();
        $semilleros = Semillero::select('id', 'nombre', 'programa')
            ->when($programa !== null, fn ($q) => $q->where('programa', $programa))
            ->orderBy('nombre')->get();
        $eventos = Evento::select('id', 'titulo', 'fecha_inicio', 'fecha_fin', 'estado')
            ->orderBy('fecha_inicio', 'desc')
            ->get()
            ->each->append('estado_dinamico');
        // Cada entidad tiene su propio conjunto de estados en el esquema de la
        // base de datos, por eso la lista depende del tipo de reporte elegido.
        $estadosPorTipo = [
            'postulaciones' => ReportePostulaciones::ESTADOS,
            'semilleros' => ['activo', 'inactivo'],
            'proyectos' => ['Inscrito', 'En revisión', 'Aprobado', 'Rechazado'],
            'eventos' => ['activo', 'en_curso', 'inactivo', 'finalizado'],
            'inscripciones' => ['Inscrito', 'En revisión', 'Aceptado', 'Rechazado'],
            'evaluaciones' => ['Pendiente', 'Evaluado'],
            'participantes' => ['activo', 'pendiente', 'inactivo'],
            'certificados' => ['vigente', 'revocado'],
        ];
        $tipos = ['ponencia', 'poster'];

        return Inertia::render('Reportes/Index', [
            'auth' => [
                'user' => $user->load('roles')
            ],
            'semilleros' => $semilleros,
            'eventos' => $eventos,
            'estadosPorTipo' => $estadosPorTipo,
            'tipos' => $tipos,
            'modalidades' => CatalogosEvento::MODALIDADES,
            'estadosEvaluacion' => ReportePostulaciones::ESTADOS_EVALUACION,
            'tiposCertificado' => \App\Models\Certificate::TIPOS,
            'facultadesProgramas' => $programa === null
                ? CatalogoAcademico::FACULTADES
                : [$user->facultad => [$user->programa]],
            'filtrosPorTipo' => self::FILTROS_POR_TIPO,
            'fechaPorTipo' => self::FECHA_POR_TIPO,
            'panorama' => $this->panorama($user),
        ]);
    }

    /**
     * Cifras generales para la cabecera de Reportes: lo que hay en el
     * sistema y cómo se reparte (propuestas por estado, estudiantes por
     * facultad y los eventos con más propuestas).
     */
    private function panorama(User $usuario): array
    {
        // El coordinador ve solo su programa; el administrador, todo.
        $programa = $this->programaRestringido();
        $estudiantes = User::whereHas('roles', fn ($r) => $r->where('name', 'Estudiante'))
            ->when($programa !== null, fn ($q) => $q->where('programa', $programa));
        $semilleros = Semillero::query()->when($programa !== null, fn ($q) => $q->where('programa', $programa));
        $proyectos = $this->soloDelPrograma(Proyecto::query(), 'semillero');
        $certificados = \App\Models\Certificate::paraGestion($usuario)->where('estado', 'activo');
        $propuestas = EventoParticipante::paraGestion($usuario);
        $evaluadas = (clone $propuestas)->where('estado_evaluacion', 'evaluado');

        $etiquetas = ['pendiente' => 'Pendientes', 'aprobado' => 'Aprobadas', 'rechazado' => 'Rechazadas', 'inscrito' => 'Inscritas', 'asistio' => 'Asistieron', 'cancelado' => 'Canceladas'];

        return [
            'cifras' => [
                ['clave' => 'semilleros', 'etiqueta' => 'Semilleros', 'valor' => (clone $semilleros)->count()],
                ['clave' => 'estudiantes', 'etiqueta' => 'Estudiantes', 'valor' => (clone $estudiantes)->count()],
                ['clave' => 'proyectos', 'etiqueta' => 'Proyectos', 'valor' => (clone $proyectos)->count()],
                ['clave' => 'eventos', 'etiqueta' => 'Eventos', 'valor' => Evento::count()],
                ['clave' => 'propuestas', 'etiqueta' => 'Propuestas', 'valor' => (clone $propuestas)->count()],
                ['clave' => 'certificados', 'etiqueta' => 'Certificados', 'valor' => (clone $certificados)->count()],
            ],
            'promedio' => ($p = (clone $evaluadas)->avg('nota_final')) !== null ? round((float) $p, 1) : null,
            'evaluadas' => (clone $evaluadas)->count(),
            'propuestasPorEstado' => (clone $propuestas)->selectRaw('estado, COUNT(*) as total')->groupBy('estado')->pluck('total', 'estado')
                ->map(fn ($total, $estado) => ['etiqueta' => $etiquetas[$estado] ?? ucfirst($estado), 'clave' => $estado, 'total' => (int) $total])
                ->sortByDesc('total')->values(),
            'estudiantesPorFacultad' => (clone $estudiantes)->selectRaw("COALESCE(facultad, 'Sin facultad') as facultad, COUNT(*) as total")
                ->groupBy('facultad')->orderByDesc('total')->get()
                ->map(fn ($f) => ['etiqueta' => $f->facultad, 'total' => (int) $f->total]),
            'eventosTop' => Evento::withCount(['participantes' => fn ($q) => $q->paraGestion($usuario)])
                ->orderByDesc('participantes_count')->limit(5)->get(['id', 'titulo'])
                ->map(fn ($e) => ['etiqueta' => $e->titulo, 'total' => $e->participantes_count]),
        ];
    }

    /**
     * Exportar reporte en PDF
     */
    public function exportarPDF(Request $request)
    {
        $user = auth()->user();

        if (!$user->hasAnyRole(['Administrador', 'Coordinador'])) {
            abort(403, 'No tienes permisos para exportar reportes.');
        }

        [$tipoReporte, $filtros] = $this->parametrosReporte($request, exportar: true);

        return $request->formato === 'pdf'
            ? $this->generarPDF($tipoReporte, $filtros)
            : $this->generarExcel($tipoReporte, $filtros);
    }

    private function parametrosReporte(Request $request, bool $exportar = false): array
    {
        $tipos = implode(',', array_keys(self::FILTROS_POR_TIPO));
        $datos = $request->validate([
            'tipo_reporte' => ($exportar ? 'required' : 'sometimes') . "|in:{$tipos}",
            'formato' => $exportar ? 'required|in:pdf,excel' : 'exclude',
            'fecha_inicio' => 'nullable|date_format:Y-m-d',
            'fecha_fin' => 'nullable|date_format:Y-m-d' . ($request->filled('fecha_inicio') ? '|after_or_equal:fecha_inicio' : ''),
            'semillero_id' => 'nullable|integer|exists:semilleros,id',
            'evento_id' => 'nullable|integer|exists:eventos,id',
            'estado' => 'nullable|string|max:80',
            'tipo' => 'nullable|string|max:80',
            'modalidad' => 'nullable|in:' . implode(',', CatalogosEvento::MODALIDADES),
            'facultad' => 'nullable|string|max:255',
            'programa' => 'nullable|string|max:255',
            'estado_evaluacion' => 'nullable|in:' . implode(',', ReportePostulaciones::ESTADOS_EVALUACION),
            'tipo_certificado' => 'nullable|in:' . implode(',', array_keys(\App\Models\Certificate::TIPOS)),
        ]);
        $tipo = $datos['tipo_reporte'] ?? 'proyectos';
        $filtros = $this->filtrosAplicables($tipo, $datos);

        // El coordinador queda fijo en su facultad y programa: aunque envíe
        // otro, el reporte solo trae los datos de su programa.
        if (($programa = $this->programaRestringido()) !== null
            && in_array('programa', self::FILTROS_POR_TIPO[$tipo] ?? [], true)) {
            $filtros['facultad'] = auth()->user()->facultad;
            $filtros['programa'] = $programa;
        }

        return [$tipo, $filtros];
    }

    /**
     * Programa al que se limitan los reportes: el del coordinador. null para
     * el administrador, que ve todo el sistema.
     */
    private function programaRestringido(): ?string
    {
        $user = auth()->user();
        if ($user->hasRole('Administrador')) {
            return null;
        }

        return $user->programa ?: '__sin_programa__';
    }

    /** Limita una consulta con relación a semillero al programa del coordinador. */
    private function soloDelPrograma($query, string $relacionSemillero)
    {
        $programa = $this->programaRestringido();

        return $programa === null ? $query
            : $query->whereHas($relacionSemillero, fn ($s) => $s->where('programa', $programa));
    }

    /**
     * Generar PDF
     */
    private function generarPDF(string $tipoReporte, array $filtros): Response
    {
        [$registros, $agrupado] = $this->separarDatos($this->obtenerDatosReporte($tipoReporte, $filtros));

        $pdf = Pdf::loadView('reportes.pdf', [
            'tipo_reporte' => $tipoReporte,
            'titulo_reporte' => TablaReporte::TITULOS[$tipoReporte] ?? ucfirst($tipoReporte),
            'tabla' => TablaReporte::armar($tipoReporte, $registros),
            'datos' => $registros,
            'agrupado_por_programa' => $agrupado,
            'filtros' => $filtros,
            'filtros_aplicados' => \App\Support\Etiquetas::filtrosAplicados($filtros),
            'indicadores' => $this->indicadores($tipoReporte, collect($registros)),
            'logo' => \App\Support\RecursosPdf::logo(),
            'fecha_generacion' => now()->format('d/m/Y \a \l\a\s H:i'),
        ])->setPaper('A4', 'landscape');

        $nombreArchivo = 'reporte_' . $tipoReporte . '_' . now()->format('Y_m_d_H_i_s') . '.pdf';

        return $this->numerarPaginas($pdf)->download($nombreArchivo);
    }

    /**
     * Generar Excel
     */
    private function generarExcel(string $tipoReporte, array $filtros)
    {
        $nombreArchivo = 'reporte_' . $tipoReporte . '_' . now()->format('Y_m_d_H_i_s') . '.xlsx';

        // El Excel se arma con la MISMA tabla que el PDF y la vista previa
        // (App\Support\Reportes\TablaReporte): mismos registros, mismas
        // columnas y mismos textos en los tres formatos.
        [$registros] = $this->separarDatos($this->obtenerDatosReporte($tipoReporte, $filtros));
        $exportacion = new TablaExport(
            TablaReporte::armar($tipoReporte, $registros),
            TablaReporte::TITULOS[$tipoReporte] ?? ucfirst($tipoReporte),
            $filtros,
        );

        return Excel::download($exportacion, $nombreArchivo);
    }

    /**
     * Cifras de resumen que encabezan el PDF: cuatro indicadores por tipo de
     * reporte, para que quien lo lea entienda el panorama sin contar filas.
     *
     * @return array<int, array{etiqueta: string, valor: string|int}>
     */
    private function indicadores(string $tipoReporte, $registros): array
    {
        $contar = fn (string $campo, array $valores) => $registros
            ->filter(fn ($r) => in_array(mb_strtolower((string) data_get($r, $campo)), $valores, true))
            ->count();

        $total = ['etiqueta' => 'Total de registros', 'valor' => $registros->count()];

        return match ($tipoReporte) {
            'postulaciones' => ReportePostulaciones::indicadores($registros),
            'semilleros' => [
                $total,
                ['etiqueta' => 'Con estudiantes', 'valor' => $registros->where('miembros_aprobados_count', '>', 0)->count()],
                ['etiqueta' => 'Estudiantes', 'valor' => (int) $registros->sum('miembros_aprobados_count')],
                ['etiqueta' => 'Proyectos', 'valor' => (int) $registros->sum('proyectos_count')],
                ['etiqueta' => 'Propuestas a eventos', 'valor' => (int) $registros->sum('postulaciones_reporte')],
            ],
            'proyectos' => [
                $total,
                ['etiqueta' => 'Aprobados', 'valor' => $contar('estado', ['aprobado'])],
                ['etiqueta' => 'Inscritos o en revisión', 'valor' => $contar('estado', ['en revisión', 'inscrito'])],
                ['etiqueta' => 'Rechazados', 'valor' => $contar('estado', ['rechazado'])],
            ],
            'eventos' => [
                $total,
                ['etiqueta' => 'Eventos abiertos', 'valor' => $contar('estado_dinamico', ['activo'])],
                ['etiqueta' => 'Propuestas recibidas', 'valor' => (int) $registros->sum('participantes_count')],
                ['etiqueta' => 'Propuestas evaluadas', 'valor' => (int) $registros->sum('propuestas_evaluadas_count')],
                ['etiqueta' => 'Certificados emitidos', 'valor' => (int) $registros->sum('certificados_reporte')],
            ],
            'inscripciones' => [
                $total,
                ['etiqueta' => 'Aceptadas', 'valor' => $contar('estado', ['aceptado'])],
                ['etiqueta' => 'Inscritas o en revisión', 'valor' => $contar('estado', ['en revisión', 'inscrito'])],
                ['etiqueta' => 'Rechazadas', 'valor' => $contar('estado', ['rechazado'])],
            ],
            'evaluaciones' => (function () use ($registros, $total) {
                $notas = $registros->pluck('nota_final')->filter(fn ($n) => $n !== null)->map(fn ($n) => (float) $n);

                return [
                    $total,
                    ['etiqueta' => 'Nota promedio', 'valor' => $notas->isEmpty() ? '—' : \App\Support\Etiquetas::nota($notas->avg())],
                    ['etiqueta' => 'Nota más alta', 'valor' => $notas->isEmpty() ? '—' : \App\Support\Etiquetas::nota($notas->max())],
                    ['etiqueta' => 'Nota más baja', 'valor' => $notas->isEmpty() ? '—' : \App\Support\Etiquetas::nota($notas->min())],
                ];
            })(),
            'participantes' => [
                ['etiqueta' => 'Estudiantes', 'valor' => $registros->count()],
                ['etiqueta' => 'Cuentas activas', 'valor' => $registros->filter(fn ($u) => TablaReporte::estadoCuenta($u) === 'Activo')->count()],
                ['etiqueta' => 'En un semillero', 'valor' => $registros->filter(fn ($u) => $u->semillerosAprobados->isNotEmpty())->count()],
                ['etiqueta' => 'Con propuestas a eventos', 'valor' => $registros->filter(fn ($u) => ($u->propuestas_reporte ?? 0) > 0)->count()],
                ['etiqueta' => 'Con certificado', 'valor' => $registros->filter(fn ($u) => ($u->certificados_reporte ?? 0) > 0)->count()],
            ],
            'certificados' => [
                ['etiqueta' => 'Certificados', 'valor' => $registros->count()],
                ['etiqueta' => 'Vigentes', 'valor' => $registros->where('estado', 'activo')->count()],
                ['etiqueta' => 'Revocados', 'valor' => $registros->where('estado', 'revocado')->count()],
                ['etiqueta' => 'Estudiantes certificados', 'valor' => $registros->pluck('user_id')->unique()->count()],
                ['etiqueta' => 'Eventos', 'valor' => $registros->pluck('evento_id')->filter()->unique()->count()],
            ],
            default => [$total],
        };
    }

    /**
     * Separa la colección de registros de la agrupación por programa.
     *
     * obtenerDatosReporte() devuelve un arreglo con ambas cosas cuando se filtra
     * por evento, y una colección simple en caso contrario. Sin esta separación,
     * la vista PDF recorre el arreglo contenedor en lugar de los registros.
     *
     * @return array{0: mixed, 1: mixed} [registros, agrupación por programa]
     */
    private function separarDatos($datos): array
    {
        foreach (['proyectos', 'inscripciones', 'evaluaciones', 'participantes', 'certificados'] as $clave) {
            if (is_array($datos) && isset($datos[$clave])) {
                return [$datos[$clave], $datos['agrupado_por_programa'] ?? collect()];
            }
        }

        return [$datos, collect()];
    }

    /**
     * Obtener datos para el reporte
     */
    private function obtenerDatosReporte(string $tipoReporte, array $filtros)
    {
        switch ($tipoReporte) {
            case 'postulaciones':
                return ReportePostulaciones::registros($filtros, auth()->user());
            case 'semilleros':
                return $this->obtenerDatosSemilleros($filtros);
            case 'proyectos':
                return $this->obtenerDatosProyectos($filtros);
            case 'eventos':
                return $this->obtenerDatosEventos($filtros);
            case 'inscripciones':
                return $this->obtenerDatosInscripciones($filtros);
            case 'evaluaciones':
                return $this->obtenerDatosEvaluaciones($filtros);
            case 'participantes':
                return $this->obtenerDatosParticipantes($filtros);
            case 'certificados':
                return $this->obtenerDatosCertificados($filtros);
            default:
                return [];
        }
    }

    /**
     * Semilleros con su tutor, cifras de integrantes y proyectos, y cuántas
     * propuestas enviaron a eventos y cuántos certificados tienen sus
     * estudiantes.
     */
    private function obtenerDatosSemilleros(array $filtros)
    {
        $semilleros = Semillero::consulta($filtros)
            ->when($this->programaRestringido() !== null, fn ($q) => $q->where('programa', $this->programaRestringido()))
            ->get();
        $ids = $semilleros->pluck('id');

        $propuestas = EventoParticipante::paraGestion(auth()->user())
            ->join('versiones_proyecto', 'versiones_proyecto.id', '=', 'evento_participantes.version_proyecto_id')
            ->join('proyectos', 'proyectos.id', '=', 'versiones_proyecto.proyecto_id')
            ->whereIn('proyectos.semillero_id', $ids)
            ->selectRaw('proyectos.semillero_id, COUNT(DISTINCT evento_participantes.id) as total')
            ->groupBy('proyectos.semillero_id')->pluck('total', 'proyectos.semillero_id');

        $certificados = Certificate::paraGestion(auth()->user())->where('certificates.estado', 'activo')
            ->join('semillero_user', 'semillero_user.user_id', '=', 'certificates.user_id')
            ->where('semillero_user.estado_solicitud', 'aprobado')
            ->whereIn('semillero_user.semillero_id', $ids)
            ->selectRaw('semillero_user.semillero_id, COUNT(DISTINCT certificates.id) as total')
            ->groupBy('semillero_user.semillero_id')->pluck('total', 'semillero_user.semillero_id');

        return $semilleros->each(function (Semillero $semillero) use ($propuestas, $certificados) {
            $semillero->postulaciones_reporte = (int) ($propuestas[$semillero->id] ?? 0);
            $semillero->certificados_reporte = (int) ($certificados[$semillero->id] ?? 0);
        });
    }

    /**
     * Certificados emitidos: quién lo recibió, por qué evento, con qué nota y
     * su código de verificación. El coordinador solo ve los de su programa.
     */
    private function obtenerDatosCertificados(array $filtros)
    {
        $query = Certificate::paraGestion(auth()->user())
            ->with(['usuario:id,name,email,facultad,programa', 'evento:id,titulo,fecha_inicio', 'emisor:id,name']);

        if (! empty($filtros['evento_id'])) {
            $query->where('evento_id', $filtros['evento_id']);
        }
        if (! empty($filtros['tipo_certificado'])) {
            $query->where('tipo', $filtros['tipo_certificado']);
        }
        if (! empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado'] === 'revocado' ? 'revocado' : 'activo');
        }
        foreach (['facultad', 'programa'] as $campo) {
            if (! empty($filtros[$campo])) {
                $query->whereHas('usuario', fn ($u) => $u->where($campo, $filtros[$campo]));
            }
        }
        if (! empty($filtros['semillero_id'])) {
            $query->whereHas('usuario.semillerosAprobados', fn ($s) => $s->where('semilleros.id', $filtros['semillero_id']));
        }
        if (! empty($filtros['fecha_inicio'])) {
            $query->whereDate('fecha_emision', '>=', $filtros['fecha_inicio']);
        }
        if (! empty($filtros['fecha_fin'])) {
            $query->whereDate('fecha_emision', '<=', $filtros['fecha_fin']);
        }

        $certificados = $query->orderByDesc('fecha_emision')->orderByDesc('id')->get();

        // La propuesta que originó cada certificado (nota, modalidad y
        // semillero) se guarda en sus metadatos al emitirlo.
        $propuestas = EventoParticipante::with('versionProyecto.proyecto.semillero:id,nombre')
            ->whereIn('id', $certificados->map(fn ($c) => $c->metadata['evento_participante_id'] ?? null)->filter()->unique())
            ->get(['id', 'modalidad', 'nota_final', 'version_proyecto_id'])->keyBy('id');
        $certificados->each(fn (Certificate $c) => $c->propuesta_reporte = $propuestas[$c->metadata['evento_participante_id'] ?? 0] ?? null);

        if (! empty($filtros['evento_id'])) {
            return [
                'certificados' => $certificados,
                'agrupado_por_programa' => $certificados->groupBy(fn ($c) => $c->usuario?->programa ?: 'Sin programa')
                    ->map(fn ($items, $programa) => ['programa' => $programa, 'cantidad' => $items->count()])->values(),
            ];
        }

        return $certificados;
    }

    private function obtenerDatosEventos(array $filtros)
    {
        $usuario = auth()->user();
        $eventos = Evento::consulta(Arr::except($filtros, ['estado']))
            ->with('rubricas:id,evento_id,nombre')
            ->withCount([
                'participantes as propuestas_visibles_count' => fn ($q) => $q->paraGestion($usuario),
                'participantes as propuestas_admitidas_count' => fn ($q) => $q->paraGestion($usuario)->whereIn('estado', ReportePostulaciones::ESTADOS_ADMITIDOS),
                'participantes as propuestas_rechazadas_count' => fn ($q) => $q->paraGestion($usuario)->where('estado', 'rechazado'),
                'participantes as propuestas_pendientes_count' => fn ($q) => $q->paraGestion($usuario)->where('estado', 'pendiente'),
                'participantes as propuestas_evaluadas_count' => fn ($q) => $q->paraGestion($usuario)->where('estado_evaluacion', 'evaluado'),
            ])
            ->withAvg(['participantes as promedio_reporte' => fn ($q) => $q->paraGestion($usuario)->where('estado_evaluacion', 'evaluado')], 'nota_final')
            ->get();

        $certificados = Certificate::paraGestion($usuario)->where('estado', 'activo')
            ->whereIn('evento_id', $eventos->pluck('id'))
            ->selectRaw('evento_id, COUNT(*) as total')->groupBy('evento_id')->pluck('total', 'evento_id');
        $eventos->each(fn (Evento $e) => $e->certificados_reporte = (int) ($certificados[$e->id] ?? 0));

        return $eventos->filter(fn (Evento $evento) => !isset($filtros['estado']) || $evento->estado_dinamico === $filtros['estado'])
            ->values()->each(function (Evento $evento) {
                $evento->append('estado_dinamico');
                $evento->participantes_count = $evento->propuestas_visibles_count;
                $evento->rubricas_reporte = $evento->rubricas->pluck('nombre')->implode(', ') ?: null;
                $evento->facultades_reporte = $evento->facultades_permitidas === null
                    ? 'Todas las facultades' : implode(', ', $evento->facultades_permitidas);
                $evento->tarifas_reporte = $evento->modalidades_participacion === null
                    ? ['Todas las modalidades · ' . Etiquetas::tarifaEvento((float) $evento->precio)]
                    : array_map(fn ($opcion) => $opcion['modalidad'] . ' · ' . Etiquetas::tarifaEvento($opcion['precio']), $evento->opcionesParticipacion());
            });
    }

    /**
     * Obtener datos de proyectos
     */
    private function obtenerDatosProyectos(array $filtros)
    {
        $query = $this->soloDelPrograma(Proyecto::with(['autor', 'semillero.tutor:id,name', 'coautores:id,name', 'ultimaVersion'])->withCount('versiones'), 'semillero');

        if (!empty($filtros['evento_id'])) {
            $proyectosPostulados = EventoParticipante::query()
                ->paraGestion(auth()->user())
                ->join('versiones_proyecto', 'versiones_proyecto.id', '=', 'evento_participantes.version_proyecto_id')
                ->where('evento_participantes.evento_id', $filtros['evento_id'])
                ->select('versiones_proyecto.proyecto_id');

            $query->where(fn ($q) => $q
                ->whereHas('inscripciones', fn ($inscripciones) => $inscripciones->where('evento_id', $filtros['evento_id']))
                ->orWhereIn('proyectos.id', $proyectosPostulados));
        }

        if (!empty($filtros['fecha_inicio'])) {
            $query->whereDate('created_at', '>=', $filtros['fecha_inicio']);
        }

        if (!empty($filtros['fecha_fin'])) {
            $query->whereDate('created_at', '<=', $filtros['fecha_fin']);
        }

        if (!empty($filtros['semillero_id'])) {
            $query->where('semillero_id', $filtros['semillero_id']);
        }

        if (!empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado']);
        }

        $proyectos = $query->orderBy('created_at', 'desc')->get();

        // Cuántas veces se postuló cada proyecto a un evento.
        $postulaciones = EventoParticipante::paraGestion(auth()->user())
            ->join('versiones_proyecto', 'versiones_proyecto.id', '=', 'evento_participantes.version_proyecto_id')
            ->whereIn('versiones_proyecto.proyecto_id', $proyectos->pluck('id'))
            ->selectRaw('versiones_proyecto.proyecto_id, COUNT(DISTINCT evento_participantes.id) as total')
            ->groupBy('versiones_proyecto.proyecto_id')->pluck('total', 'versiones_proyecto.proyecto_id');
        $proyectos->each(fn (Proyecto $p) => $p->postulaciones_reporte = (int) ($postulaciones[$p->id] ?? 0));

        // Agrupar por programa (línea temática del semillero)
        if (!empty($filtros['evento_id'])) {
            $proyectosPorPrograma = $proyectos->groupBy(function($proyecto) {
                return $proyecto->semillero->linea_tematica ?? 'Sin programa';
            });

            return [
                'proyectos' => $proyectos,
                'agrupado_por_programa' => $proyectosPorPrograma->map(function($items, $programa) {
                    return [
                        'programa' => $programa,
                        'cantidad' => $items->count(),
                        'proyectos' => $items
                    ];
                })->values()
            ];
        }

        return $proyectos;
    }

    /**
     * Obtener datos de inscripciones
     */
    private function obtenerDatosInscripciones(array $filtros)
    {
        $query = $this->soloDelPrograma(InscripcionEvento::with(['proyecto.autor', 'proyecto.semillero', 'evento']), 'proyecto.semillero');

        // Si se filtra por evento específico
        if (!empty($filtros['evento_id'])) {
            $query->where('evento_id', $filtros['evento_id']);
        }

        if (!empty($filtros['fecha_inicio'])) {
            $query->whereDate('created_at', '>=', $filtros['fecha_inicio']);
        }

        if (!empty($filtros['fecha_fin'])) {
            $query->whereDate('created_at', '<=', $filtros['fecha_fin']);
        }

        if (!empty($filtros['semillero_id'])) {
            $query->whereHas('proyecto', function($q) use ($filtros) {
                $q->where('semillero_id', $filtros['semillero_id']);
            });
        }

        if (!empty($filtros['tipo'])) {
            $query->where('tipo', $filtros['tipo']);
        }

        if (!empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado']);
        }

        $inscripciones = $query->orderBy('created_at', 'desc')->get();

        // Agrupar por programa (línea temática del semillero) si hay evento seleccionado
        if (!empty($filtros['evento_id'])) {
            $inscripcionesPorPrograma = $inscripciones->groupBy(function($inscripcion) {
                return $inscripcion->proyecto && $inscripcion->proyecto->semillero
                    ? $inscripcion->proyecto->semillero->linea_tematica
                    : 'Sin programa';
            });

            return [
                'inscripciones' => $inscripciones,
                'agrupado_por_programa' => $inscripcionesPorPrograma->map(function($items, $programa) {
                    return [
                        'programa' => $programa,
                        'cantidad' => $items->count(),
                        'inscripciones' => $items
                    ];
                })->values()
            ];
        }

        return $inscripciones;
    }

    /**
     * Obtener datos de evaluaciones
     */
    /**
     * Evaluaciones de las DOS vías del sistema, normalizadas a un mismo formato:
     * las de rúbrica (tabla `evaluaciones`) y las que los jurados registran
     * sobre proyectos de eventos (tabla `evento_participantes`). El reporte
     * omitía estas últimas, así que no reflejaba lo ocurrido en los eventos.
     */
    private function obtenerDatosEvaluaciones(array $filtros)
    {
        $evaluaciones = $this->evaluacionesDeRubrica($filtros)
            ->concat($this->evaluacionesDeEventos($filtros))
            ->sortByDesc('fecha')
            ->values();

        if (!empty($filtros['evento_id'])) {
            $porPrograma = $evaluaciones->groupBy(fn ($e) => $e['programa'] ?: 'Sin programa');

            return [
                'evaluaciones' => $evaluaciones,
                'agrupado_por_programa' => $porPrograma->map(fn ($items, $programa) => [
                    'programa' => $programa,
                    'cantidad' => $items->count(),
                    'promedio_nota' => round($items->avg('nota_final'), 2),
                    'evaluaciones' => $items,
                ])->values(),
            ];
        }

        return $evaluaciones;
    }

    /** Evaluaciones hechas con rúbrica sobre proyectos del catálogo. */
    private function evaluacionesDeRubrica(array $filtros)
    {
        $query = $this->soloDelPrograma(Evaluacion::with(['proyecto.autor', 'proyecto.semillero', 'jurado', 'rubrica']), 'proyecto.semillero');

        if (!empty($filtros['evento_id'])) {
            $query->whereHas('proyecto.inscripciones', fn ($q) => $q->where('evento_id', $filtros['evento_id']));
        }

        if (!empty($filtros['fecha_inicio'])) {
            $query->whereDate('created_at', '>=', $filtros['fecha_inicio']);
        }

        if (!empty($filtros['fecha_fin'])) {
            $query->whereDate('created_at', '<=', $filtros['fecha_fin']);
        }

        if (!empty($filtros['semillero_id'])) {
            $query->whereHas('proyecto', fn ($q) => $q->where('semillero_id', $filtros['semillero_id']));
        }

        if (!empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado']);
        }

        // Sólo las evaluaciones de proyectos del catálogo: las de propuestas de
        // evento también usan rúbrica, pero se toman de evento_participantes
        // en evaluacionesDeEventos() y aquí saldrían repetidas.
        $query->whereNotNull('proyecto_id');

        return $query->get()->map(fn ($e) => [
            'proyecto' => $e->proyecto->titulo ?? 'Proyecto eliminado',
            'autor' => $e->proyecto->autor->name ?? 'Sin autor',
            'semillero' => $e->proyecto->semillero->nombre ?? 'Sin semillero',
            'jurado' => $e->jurado->name ?? 'Sin asignar',
            'origen' => $e->rubrica->nombre ?? 'Rúbrica',
            'nota_final' => $e->nota_final,
            'estado' => $e->estado,
            'observaciones' => $e->observaciones,
            'fecha' => $e->created_at,
            'programa' => $e->proyecto->semillero->linea_tematica ?? null,
            // La modalidad es propia de las convocatorias de eventos; un
            // proyecto del catálogo no la tiene.
            'modalidad' => 'No aplica',
            'resultado' => null,
        ]);
    }

    /** Calificaciones que los jurados registran en los proyectos de eventos. */
    private function evaluacionesDeEventos(array $filtros)
    {
        $query = EventoParticipante::paraGestion(auth()->user())->with([
            'evento:id,titulo,nota_aprobatoria', 'usuario:id,name', 'evaluador:id,name', 'segundoEvaluador:id,name',
            'versionProyecto:id,proyecto_id', 'versionProyecto.proyecto:id,semillero_id',
            'versionProyecto.proyecto.semillero:id,nombre',
            'evaluaciones.rubrica:id,nombre',
        ])
            ->where('estado_evaluacion', 'evaluado')
            ->whereNotNull('nota_final');

        if (!empty($filtros['semillero_id'])) {
            $query->whereHas('versionProyecto.proyecto', fn ($q) => $q->where('semillero_id', $filtros['semillero_id']));
        }

        if (!empty($filtros['evento_id'])) {
            $query->where('evento_id', $filtros['evento_id']);
        }

        if (!empty($filtros['fecha_inicio'])) {
            $query->whereDate('fecha_evaluacion', '>=', $filtros['fecha_inicio']);
        }

        if (!empty($filtros['fecha_fin'])) {
            $query->whereDate('fecha_evaluacion', '<=', $filtros['fecha_fin']);
        }

        if (!empty($filtros['estado']) && $filtros['estado'] !== 'Evaluado') {
            return collect();
        }

        return $query->get()->map(fn ($p) => [
            'proyecto' => $p->titulo_proyecto ?: 'Proyecto sin título',
            'autor' => $p->usuario->name ?? 'Sin autor',
            'semillero' => $p->versionProyecto?->proyecto?->semillero?->nombre ?? 'Sin semillero',
            'jurado' => $p->nombresEvaluadores() ?? 'Sin asignar',
            'origen' => collect([$p->evento?->titulo])
                ->concat($p->evaluaciones->pluck('rubrica.nombre'))->filter()->unique()->implode(' · ') ?: 'Evento sin título',
            'nota_final' => $p->nota_final,
            'estado' => 'Evaluado',
            'observaciones' => $p->analisis_proyecto,
            'fecha' => $p->fecha_evaluacion ?? $p->updated_at,
            'programa' => $p->programa_proyecto ?? $p->programa_reporte,
            // Las propuestas anteriores a la convocatoria RedCOLSI no la pedían.
            'modalidad' => $p->modalidad ?: 'Sin registrar',
            'resultado' => $p->nota_final === null ? null
                : ((float) $p->nota_final >= (float) ($p->evento?->nota_aprobatoria ?? 60) ? 'Aprobó' : 'No aprobó'),
        ]);
    }

    /**
     * Estudiantes: cuenta, semillero (por su inscripción aprobada), tutor,
     * proyectos (como autor o coautor), propuestas a eventos, nota promedio y
     * certificados. Con un evento elegido, sólo los que participaron en él.
     */
    private function obtenerDatosParticipantes(array $filtros)
    {
        $usuario = auth()->user();
        $query = User::role('Estudiante')->with(['semillerosAprobados:id,nombre,tutor_id', 'semillerosAprobados.tutor:id,name']);

        // Con un evento: el autor de cada propuesta y los integrantes de su equipo.
        if (! empty($filtros['evento_id'])) {
            $propuestasEvento = EventoParticipante::paraGestion($usuario)->where('evento_id', $filtros['evento_id'])->get(['id', 'user_id', 'participantes']);
            $correos = $propuestasEvento->flatMap(fn ($p) => collect($p->participantes ?? [])->pluck('email'))->filter()->map(fn ($c) => mb_strtolower(trim($c)));
            $query->where(fn ($q) => $q->whereIn('id', $propuestasEvento->pluck('user_id'))->orWhereIn('email', $correos));
        }

        if (! empty($filtros['semillero_id'])) {
            $id = $filtros['semillero_id'];
            $query->where(fn ($q) => $q->whereHas('semillerosAprobados', fn ($s) => $s->where('semilleros.id', $id))
                ->orWhereHas('proyectos', fn ($p) => $p->where('semillero_id', $id)));
        }

        match ($filtros['estado'] ?? null) {
            'activo' => $query->whereNotNull('email_verified_at')->where(fn ($q) => $q->whereNull('estado')->orWhere('estado', '!=', 'inactivo')),
            'pendiente' => $query->whereNull('email_verified_at'),
            'inactivo' => $query->where('estado', 'inactivo'),
            default => null,
        };

        foreach (['facultad', 'programa'] as $campo) {
            if (! empty($filtros[$campo])) {
                $query->where($campo, $filtros[$campo]);
            }
        }
        if (! empty($filtros['fecha_inicio'])) {
            $query->whereDate('created_at', '>=', $filtros['fecha_inicio']);
        }
        if (! empty($filtros['fecha_fin'])) {
            $query->whereDate('created_at', '<=', $filtros['fecha_fin']);
        }

        $estudiantes = $query->orderBy('name')->get();
        $ids = $estudiantes->pluck('id');

        // Proyectos de cada estudiante, como autor o como coautor.
        $comoAutor = Proyecto::whereIn('autor_id', $ids)->get(['id', 'titulo', 'autor_id'])
            ->map(fn ($p) => ['user_id' => $p->autor_id, 'id' => $p->id, 'titulo' => $p->titulo]);
        $comoCoautor = \DB::table('proyecto_coautor')->join('proyectos', 'proyectos.id', '=', 'proyecto_coautor.proyecto_id')
            ->whereIn('proyecto_coautor.user_id', $ids)->get(['proyecto_coautor.user_id', 'proyectos.id', 'proyectos.titulo'])
            ->map(fn ($p) => ['user_id' => $p->user_id, 'id' => $p->id, 'titulo' => $p->titulo]);
        $proyectosPorEstudiante = $comoAutor->concat($comoCoautor)->groupBy('user_id');

        // Propuestas a eventos de esos proyectos (o enviadas por el estudiante).
        $propuestas = EventoParticipante::paraGestion($usuario)
            ->leftJoin('versiones_proyecto', 'versiones_proyecto.id', '=', 'evento_participantes.version_proyecto_id')
            ->where(fn ($q) => $q->whereIn('evento_participantes.user_id', $ids)
                ->orWhereIn('versiones_proyecto.proyecto_id', $proyectosPorEstudiante->flatten(1)->pluck('id')->unique()))
            ->get(['evento_participantes.id', 'evento_participantes.user_id', 'evento_participantes.nota_final',
                'evento_participantes.estado_evaluacion', 'versiones_proyecto.proyecto_id']);

        $certificados = Certificate::paraGestion($usuario)->where('estado', 'activo')->whereIn('user_id', $ids)
            ->selectRaw('user_id, COUNT(*) as total')->groupBy('user_id')->pluck('total', 'user_id');

        $estudiantes->each(function (User $estudiante) use ($proyectosPorEstudiante, $propuestas, $certificados) {
            $suyos = $proyectosPorEstudiante[$estudiante->id] ?? collect();
            $idsProyectos = $suyos->pluck('id')->all();
            $propias = $propuestas->filter(fn ($p) => $p->user_id === $estudiante->id || in_array($p->proyecto_id, $idsProyectos, true))->unique('id');
            $notas = $propias->where('estado_evaluacion', 'evaluado')->pluck('nota_final')->filter(fn ($n) => $n !== null);

            $estudiante->proyectos_reporte = $suyos->pluck('titulo')->unique()->values()->all();
            $estudiante->propuestas_reporte = $propias->count();
            $estudiante->promedio_reporte = $notas->isEmpty() ? null : round((float) $notas->avg(), 2);
            $estudiante->certificados_reporte = (int) ($certificados[$estudiante->id] ?? 0);
        });

        if (! empty($filtros['evento_id'])) {
            return [
                'participantes' => $estudiantes,
                'agrupado_por_programa' => $estudiantes->groupBy(fn ($u) => $u->programa ?: 'Sin programa')
                    ->map(fn ($items, $programa) => ['programa' => $programa, 'cantidad' => $items->count(), 'participantes' => $items])->values(),
            ];
        }

        return $estudiantes;
    }

    /**
     * Vista previa del reporte
     */
    public function preview(Request $request)
    {
        $user = auth()->user();

        if (!$user->hasAnyRole(['Administrador', 'Coordinador'])) {
            abort(403, 'No tienes permisos para ver reportes.');
        }

        [$tipoReporte, $filtros] = $this->parametrosReporte($request);

        [$datosParaVista, $agrupado] = $this->separarDatos(
            $this->obtenerDatosReporte($tipoReporte, $filtros)
        );

        return response()->json([
            ...TablaReporte::armar($tipoReporte, $datosParaVista),
            'datos' => $datosParaVista,
            'total' => is_countable($datosParaVista) ? count($datosParaVista) : 0,
            'agrupado_por_programa' => $agrupado,
            'indicadores' => $this->indicadores($tipoReporte, collect($datosParaVista)),
            'filtros' => $filtros,
        ]);
    }
}
