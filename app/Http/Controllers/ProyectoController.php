<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProyectoRequest;
use App\Http\Requests\UpdateProyectoRequest;
use App\Models\Proyecto;
use App\Models\Semillero;
use App\Models\User;
use App\Models\VersionProyecto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProyectoController extends Controller
{
    use AuthorizesRequests;

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if ($user->hasRole('Estudiante') && ! $user->hasRole(['Administrador', 'Coordinador', 'Docente/Tutor'])) {
            return redirect()->route('mi-semillero');
        }
        if ($this->esSoloTutor($user)) {
            return redirect()->route('mis-semilleros');
        }
        $gestionaProyectos = $user->hasRole(['Administrador', 'Coordinador']);
        $tieneSemillerosACargo = $user->hasRole(['Docente/Tutor', 'Coordinador']);
        $search = trim($request->string('search')->toString());
        $estado = $request->string('estado')->toString();
        $semillero = $gestionaProyectos || $tieneSemillerosACargo ? $request->integer('semillero') : 0;
        // El administrador puede ver los proyectos de una facultad o carrera.
        $esAdmin = $user->hasRole('Administrador');
        $facultad = $esAdmin && array_key_exists((string) $request->query('facultad'), \App\Support\CatalogoAcademico::FACULTADES) ? $request->query('facultad') : '';
        $programa = $esAdmin && in_array($request->query('programa'), $facultad ? \App\Support\CatalogoAcademico::programasDe($facultad) : array_merge(...array_values(\App\Support\CatalogoAcademico::FACULTADES)), true)
            ? $request->query('programa') : '';
        $visibles = $this->proyectosVisibles($user);

        $proyectos = (clone $visibles)->with([
            'autor:id,name',
            'coautores:id,name',
            'semillero:id,nombre,facultad,programa',
            'ultimaVersion' => fn ($version) => $version->select([
                'versiones_proyecto.id',
                'versiones_proyecto.proyecto_id',
                'versiones_proyecto.created_at',
            ]),
        ])
            ->withCount('versiones')
            ->when($search !== '', fn (Builder $q) => $q->where(function (Builder $q) use ($search) {
                $q->where('titulo', 'like', "%{$search}%")
                    ->orWhere('codigo', 'like', "%{$search}%")
                    ->orWhere('resumen', 'like', "%{$search}%")
                    ->orWhereHas('autor', fn (Builder $autor) => $autor->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"))
                    ->orWhereHas('coautores', fn (Builder $coautor) => $coautor->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
            }))
            ->when($estado, fn (Builder $q) => $q->where('estado', $estado))
            ->when($semillero, fn (Builder $q) => $q->where('semillero_id', $semillero))
            ->when($facultad, fn (Builder $q) => $q->whereHas('semillero', fn ($s) => $s->where('facultad', $facultad)))
            ->when($programa, fn (Builder $q) => $q->whereHas('semillero', fn ($s) => $s->where('programa', $programa)))
            ->latest()
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $semilleros = $gestionaProyectos || $tieneSemillerosACargo
            ? Semillero::select('id', 'nombre')
                ->visiblesPara($user)
                ->when(! $gestionaProyectos, fn (Builder $q) => $q->where('tutor_id', $user->id))
                ->when($programa, fn (Builder $q) => $q->where('programa', $programa))
                ->when($facultad && ! $programa, fn (Builder $q) => $q->where('facultad', $facultad))
                ->orderBy('nombre')
                ->get()
            : collect();

        return Inertia::render('Proyectos/Index', [
            'proyectos' => $proyectos,
            'semilleros' => $semilleros,
            'facultades' => $esAdmin ? \App\Support\CatalogoAcademico::FACULTADES : null,
            // Totales por estado sobre TODO lo que el usuario puede ver, sin
            // aplicar los filtros: sirve de panorama fijo mientras se navega
            // entre páginas, que era justo lo que costaba ver de un vistazo.
            'resumen' => $this->resumenPorEstado($visibles),
            'filters' => [
                'search' => $search,
                'estado' => $estado,
                'semillero' => $semillero,
                'facultad' => $facultad,
                'programa' => $programa,
            ],
            'auth' => [
                'user' => $user->load('roles'),
            ],
        ]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        $user = auth()->user();
        if ($user?->hasRole('Estudiante') && ! $user->hasRole(['Administrador', 'Coordinador', 'Docente/Tutor'])) {
            return redirect()->route('mi-semillero', array_filter(['semillero' => $request->integer('semillero_id')]));
        }

        if (!$user) {
            abort(401, 'Usuario no autenticado');
        }

        $semilleros = $this->availableSemillerosFor($user);

        $semilleroInicial = $semilleros->firstWhere('id', $request->integer('semillero_id'))
            ?? ($semilleros->count() === 1 ? $semilleros->first() : null);

        return Inertia::render('Proyectos/Create', [
            'semilleros' => $semilleros,
            'puedeCrear' => $semilleros->isNotEmpty(),
            'semilleroInicial' => $semilleroInicial?->id,
            'auth' => [
                'user' => $user->load('roles'),
            ],
        ]);
    }

    public function store(StoreProyectoRequest $request): RedirectResponse
    {
        $user = auth()->user();
        $semilleroId = $request->integer('semillero_id');

        if (!$user->hasRole(['Administrador', 'Coordinador'])) {
            $esMiembro = $user->semillerosAprobados()->whereKey($semilleroId)->exists();

            if (!$esMiembro) {
                return redirect()->back()
                    ->with('error', 'No tienes permisos para crear proyectos en este semillero.');
            }
        }

        $proyecto = DB::transaction(function () use ($request, $semilleroId, $user) {
            Semillero::query()->lockForUpdate()->findOrFail($semilleroId);
            $this->validarUnProyectoPorSemillero($semilleroId, [$user->id], 'titulo');

            return Proyecto::crearConCodigo([
                'titulo' => $request->string('titulo')->toString(),
                'resumen' => $request->string('resumen')->toString(),
                'semillero_id' => $semilleroId,
                'autor_id' => $user->id,
                'estado' => 'Inscrito',
            ]);
        });

        // El estudiante sigue gestionándolo desde «Mi Semillero».
        return ($user->hasRole('Estudiante')
            ? redirect()->route('mi-semillero', ['semillero' => $semilleroId])
            : redirect()->route('proyectos.show', $proyecto))
            ->with('success', 'Proyecto creado. Ahora sube el documento para que tu tutor lo revise.');
    }

    public function show(Request $request, Proyecto $proyecto): Response|RedirectResponse
    {
        $user = auth()->user();

        abort_unless($this->puedeVerProyecto($user, $proyecto), 403, 'No tienes permisos para ver este proyecto.');
        if ($this->esSoloEstudiante($user)) {
            return redirect()->route('mi-semillero', ['semillero' => $proyecto->semillero_id]);
        }
        if ($this->esSoloTutor($user) && $proyecto->semillero?->tutor_id === $user->id) {
            return redirect()->route('mis-semilleros.show', $proyecto->semillero_id);
        }

        $proyecto->load(['autor:id,name,avatar_path', 'semillero:id,nombre,facultad,programa', 'coautores:id,name,avatar_path', 'versiones' => fn ($q) => $q
            ->latest()->latest('id')->with('creador:id,name')
            ->withExists('postulacionesVigentes as inscrita_en_evento_vigente')]);
        $proyecto->versiones->each(function ($version) {
            $version->nombre_archivo = $version->nombre_archivo;
            $version->extension = $version->extension;
            $version->tamaño_archivo = $version->tamaño_archivo;
        });

        $versionInicial = $request->integer('version');

        return Inertia::render('Proyectos/Show', [
            'proyecto' => $proyecto,
            'puedeEditar' => $this->puedeModificarProyecto($user, $proyecto),
            'versionInicial' => $versionInicial,
            'auth' => [
                'user' => $user->load('roles'),
            ],
        ]);
    }

    public function edit(Proyecto $proyecto): Response|RedirectResponse
    {
        $user = auth()->user();
        if ($this->esSoloEstudiante($user)) {
            return redirect()->route('mi-semillero', ['semillero' => $proyecto->semillero_id]);
        }

        abort_unless($this->puedeModificarProyecto($user, $proyecto), 403, 'No tienes permisos para editar este proyecto.');

        $proyecto->load(['semillero:id,nombre,facultad,programa,linea_tematica', 'autor:id,name', 'coautores:id,name']);
        $puedeAsignarCoautores = $proyecto->semillero && $user->can('gestionarEquipos', $proyecto->semillero);

        return Inertia::render('Proyectos/Edit', [
            'proyecto' => $proyecto,
            'puedeAsignarCoautores' => $puedeAsignarCoautores,
            'coautoresDisponibles' => $puedeAsignarCoautores ? $this->coautoresDisponibles($proyecto, $user) : [],
            'auth' => [
                'user' => $user->load('roles'),
            ],
        ]);
    }

    public function update(UpdateProyectoRequest $request, Proyecto $proyecto): RedirectResponse
    {
        $user = auth()->user();

        abort_unless($this->puedeModificarProyecto($user, $proyecto), 403, 'No tienes permisos para editar este proyecto.');

        DB::transaction(function () use ($request, $proyecto, $user) {
            $actual = Proyecto::query()->lockForUpdate()->findOrFail($proyecto->id);
            abort_unless($this->puedeModificarProyecto($user, $actual), 403);
            $actual->update($request->safe()->only(['titulo', 'resumen']));
        });

        return ($this->esSoloEstudiante($user)
            ? redirect()->route('mi-semillero', ['semillero' => $proyecto->semillero_id])
            : redirect()->route('proyectos.show', $proyecto))
            ->with('success', 'Proyecto actualizado.');
    }

    public function actualizarEquipo(Request $request, Proyecto $proyecto): RedirectResponse
    {
        $this->authorize('gestionarEquipos', $proyecto->semillero);
        $datos = $request->validate([
            'coautores' => ['present', 'array'],
            'coautores.*' => ['required', 'integer', 'distinct'],
        ]);

        DB::transaction(function () use ($proyecto, $datos, $request) {
            $semillero = Semillero::query()->lockForUpdate()->findOrFail($proyecto->semillero_id);
            $this->authorize('gestionarEquipos', $semillero);
            $actual = Proyecto::query()->lockForUpdate()->findOrFail($proyecto->id);
            $nuevos = array_values(array_diff($datos['coautores'], $actual->coautores()->pluck('users.id')->all()));
            $this->validarCoautores($semillero, $actual->autor_id, $nuevos, $request->user());
            $this->validarUnProyectoPorSemillero($semillero->id, $nuevos, 'coautores');
            $actual->coautores()->sync($datos['coautores']);
        });

        return redirect()->route('proyectos.show', $proyecto)
            ->with('success', 'Equipo del proyecto actualizado.');
    }

    public function destroy(Proyecto $proyecto): RedirectResponse
    {
        $user = auth()->user();

        abort_unless($this->puedeModificarProyecto($user, $proyecto), 403, 'No tienes permisos para eliminar este proyecto.');

        $archivos = DB::transaction(function () use ($proyecto) {
            $actual = Proyecto::query()->lockForUpdate()->findOrFail($proyecto->id);
            $archivos = $actual->versiones()->get(['archivo', 'retroalimentacion_archivo']);
            $actual->delete();

            return $archivos;
        });
        Storage::delete($archivos->pluck('archivo')->all());
        Storage::disk('local')->delete($archivos->pluck('retroalimentacion_archivo')->filter()->values()->all());

        return redirect()->route('proyectos.index')
            ->with('success', 'Proyecto eliminado exitosamente.');
    }

    public function uploadVersion(Request $request, Proyecto $proyecto): RedirectResponse
    {
        $user = $request->user();
        $this->autorizarEntrega($user, $proyecto);

        $request->validate([
            'archivo' => [...\App\Support\Archivos::reglasDocumento(), function ($atributo, $archivo, $falla) {
                if (str_starts_with($archivo->getClientOriginalName(), '~$')) {
                    $falla('Ese es un archivo temporal de Word (empieza por «~$»). Elige el documento original.');
                }
            }],
            'comentario' => 'nullable|string|max:500',
        ], [
            'archivo.mimes' => 'El archivo debe ser PDF, DOC o DOCX. Si el nombre empieza por «~$», es un archivo temporal de Word: elige el documento original.',
            'archivo.max' => \App\Support\Archivos::mensajeTamano(),
            'archivo.uploaded' => \App\Support\Archivos::mensajeTamano(),
        ]);

        $archivo = $request->file('archivo');
        $rutaArchivo = $archivo->storeAs("proyectos/{$proyecto->id}/" . Str::uuid(), $archivo->getClientOriginalName());
        if ($rutaArchivo === false) {
            return back()->withErrors(['archivo' => 'No se pudo guardar el documento.']);
        }

        try {
            DB::transaction(function () use ($proyecto, $rutaArchivo, $request, $user) {
                $actual = Proyecto::query()->lockForUpdate()->findOrFail($proyecto->id);
                $this->autorizarEntrega($user, $actual);
                $actual->versiones()->create([
                    'archivo' => $rutaArchivo,
                    'comentario' => $request->comentario,
                    'creado_por' => $user->id,
                ]);
            });
        } catch (\Throwable $error) {
            Storage::delete($rutaArchivo);
            throw $error;
        }

        return redirect()->back()
            ->with('success', 'Versión subida correctamente.');
    }

    public function history(Proyecto $proyecto): Response
    {
        $user = auth()->user();

        abort_unless($this->puedeVerProyecto($user, $proyecto), 403, 'No tienes permisos para ver este proyecto.');

        $versiones = $proyecto->versiones()->with('creador')
            ->withExists('postulacionesVigentes as inscrita_en_evento_vigente')
            ->latest()->latest('id')->get();
        $versiones->each(function ($version) {
            $version->nombre_archivo = $version->nombre_archivo;
            $version->extension = $version->extension;
            $version->tamaño_archivo = $version->tamaño_archivo;
        });

        return Inertia::render('Proyectos/History', [
            'proyecto' => $proyecto,
            'versiones' => $versiones,
            'auth' => [
                'user' => $user->load('roles'),
            ],
        ]);
    }

    public function changeStatus(Request $request, Proyecto $proyecto): RedirectResponse
    {
        $user = auth()->user();

        // El coordinador solo cambia el estado de proyectos de su facultad.
        if (!$user->hasRole(['Administrador', 'Coordinador']) || !$this->puedeVerProyecto($user, $proyecto)) {
            abort(403, 'No tienes permisos para cambiar el estado del proyecto.');
        }

        $request->validate([
            'estado' => 'required|in:Inscrito,En revisión,Aprobado,Rechazado',
        ]);

        $proyecto->update(['estado' => $request->estado]);

        return redirect()->back()
            ->with('success', 'Estado del proyecto actualizado exitosamente.');
    }

    public function downloadVersion(VersionProyecto $version)
    {
        $this->autorizarDescarga($version->proyecto);

        abort_unless(Storage::exists($version->archivo), 404);

        return Storage::download($version->archivo, $version->nombre_archivo);
    }

    public function descargarRetroalimentacion(VersionProyecto $version)
    {
        $this->autorizarDescarga($version->proyecto);

        $disco = Storage::disk('local');
        abort_unless($version->retroalimentacion_archivo && $disco->exists($version->retroalimentacion_archivo), 404);

        return $disco->download($version->retroalimentacion_archivo, $version->nombre_retroalimentacion);
    }

    private function autorizarDescarga(Proyecto $proyecto): void
    {
        // Misma regla que para ver el proyecto: coordinador de su facultad,
        // tutor del semillero, autor o coautor.
        abort_unless($this->puedeVerProyecto(auth()->user(), $proyecto), 403, 'No tienes permisos para descargar este archivo.');
    }

    public function deleteVersion(VersionProyecto $version)
    {
        $user = auth()->user();
        $this->autorizarDescarga($version->proyecto);

        if (!$user->hasRole(['Administrador', 'Coordinador'])) {
            if ($user->hasRole('Docente/Tutor')) {
                $esTutor = $user->semillerosComoTutor()->where('id', $version->proyecto->semillero_id)->exists();
                if (!$esTutor) {
                    abort(403, 'No tienes permisos para eliminar esta versión.');
                }
            } elseif ($version->proyecto->autor_id !== $user->id) {
                abort(403, 'Solo puedes eliminar versiones de tus propios proyectos.');
            }
        }

        try {
            $entrega = DB::transaction(function () use ($version) {
                Proyecto::query()->lockForUpdate()->findOrFail($version->proyecto_id);
                $entrega = $version->fresh();
                if ($entrega?->postulacionesVigentes()->exists()) {
                    return false;
                }
                $entrega?->delete();

                return $entrega;
            });
            if ($entrega === false) {
                return back()->with('error', 'Esta entrega está inscrita en un evento que aún no finaliza.');
            }
            if ($entrega) {
                Storage::delete($entrega->archivo);
                if ($entrega->retroalimentacion_archivo) {
                    Storage::disk('local')->delete($entrega->retroalimentacion_archivo);
                }
            }

            return redirect()->back()
                ->with('success', 'Versión eliminada correctamente.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Error al eliminar la versión: ' . $e->getMessage());
        }
    }

    /**
     * Proyectos que el usuario puede ver en el listado. Misma regla que
     * puedeVerProyecto(), que protege el detalle y el historial.
     */
    private function proyectosVisibles(User $user): Builder
    {
        $consulta = Proyecto::query();

        if ($user->hasRole('Administrador')) {
            return $consulta;
        }

        // Corrección 2: el coordinador solo ve su facultad (los semilleros que
        // le son visibles), igual que en «Semilleros».
        if ($user->hasRole('Coordinador')) {
            return $consulta->whereIn('semillero_id', Semillero::visiblesPara($user)->select('id'));
        }

        if ($user->hasRole('Docente/Tutor')) {
            return $consulta->whereIn('semillero_id', $user->semillerosComoTutor()->select('id'));
        }

        // Estudiante: los suyos y aquellos en los que figura como coautor.
        return $consulta->where(fn (Builder $q) => $q
            ->where('autor_id', $user->id)
            ->orWhereHas('coautores', fn (Builder $c) => $c->whereKey($user->id)));
    }

    /** ¿Puede abrir el detalle o el historial de este proyecto? */
    private function puedeVerProyecto(User $user, Proyecto $proyecto): bool
    {
        if ($user->hasRole('Administrador')) {
            return true;
        }

        if ($user->hasRole('Coordinador')) {
            return Semillero::visiblesPara($user)->whereKey($proyecto->semillero_id)->exists();
        }

        if ($user->hasRole('Docente/Tutor')) {
            return $user->semillerosComoTutor()->where('id', $proyecto->semillero_id)->exists();
        }

        return $proyecto->autor_id === $user->id
            || $proyecto->coautores()->whereKey($user->id)->exists();
    }

    private function puedeModificarProyecto(User $user, Proyecto $proyecto): bool
    {
        if ($user->hasRole(['Administrador', 'Coordinador'])) {
            return $this->puedeVerProyecto($user, $proyecto);
        }

        return $proyecto->autor_id === $user->id;
    }

    private function autorizarEntrega(User $user, Proyecto $proyecto): void
    {
        abort_unless(
            $this->esSoloEstudiante($user)
                && ($proyecto->autor_id === $user->id || $proyecto->coautores()->whereKey($user->id)->exists()),
            403,
            'Solo un estudiante del equipo puede subir versiones de este proyecto.'
        );
    }

    private function resumenPorEstado(Builder $consulta): array
    {
        $porEstado = (clone $consulta)
            ->selectRaw('estado, COUNT(*) as total')
            ->groupBy('estado')
            ->pluck('total', 'estado');

        return [
            'total' => (int) $porEstado->sum(),
            'inscritos' => (int) ($porEstado['Inscrito'] ?? 0),
            'en_revision' => (int) ($porEstado['En revisión'] ?? 0),
            'aprobados' => (int) ($porEstado['Aprobado'] ?? 0),
            'rechazados' => (int) ($porEstado['Rechazado'] ?? 0),
            // Cuántas personas distintas tienen proyecto: da idea de la
            // participación real, no solo del número de trabajos.
            'autores' => (int) (clone $consulta)->distinct()->count('autor_id'),
        ];
    }

    private function availableSemillerosFor($user)
    {
        if ($user->hasRole(['Administrador', 'Coordinador'])) {
            return Semillero::activos()->get();
        }

        return $user->semillerosAprobados()->activos()->get();
    }

    private function coautoresDelSemillero(Semillero $semillero, int $autorId, User $gestor): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $semillero->miembrosAprobados()
            ->role('Estudiante')
            ->verificados()
            ->incorporablesPor($gestor)
            ->where('users.id', '!=', $autorId);
    }

    private function coautoresDisponibles(Proyecto $proyecto, User $gestor): \Illuminate\Support\Collection
    {
        $otrosProyectos = $proyecto->semillero->proyectos()->where('proyectos.id', '!=', $proyecto->id);
        $otrosCoautores = DB::table('proyecto_coautor')
            ->whereIn('proyecto_id', (clone $otrosProyectos)->select('proyectos.id'))
            ->select('user_id');

        $disponibles = $this->coautoresDelSemillero($proyecto->semillero, $proyecto->autor_id, $gestor)
            ->whereNotIn('users.id', (clone $otrosProyectos)->select('autor_id')->whereNotNull('autor_id'))
            ->whereNotIn('users.id', $otrosCoautores)
            ->get(['users.id', 'users.name']);

        return $disponibles->merge($proyecto->coautores)
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->map->only(['id', 'name'])->values();
    }

    /** Docente tutor sin rol de gestión: usa «Mis Semilleros». */
    private function esSoloTutor(?User $user): bool
    {
        return (bool) $user?->hasRole('Docente/Tutor') && ! $user->hasRole(['Administrador', 'Coordinador']);
    }

    /** Estudiante sin otro rol de gestión: usa «Mi Semillero». */
    private function esSoloEstudiante(?User $user): bool
    {
        return (bool) $user?->hasRole('Estudiante') && ! $user->hasRole(['Administrador', 'Coordinador', 'Docente/Tutor']);
    }

    /**
     * Cada estudiante maneja un solo proyecto por semillero: ni el autor ni
     * sus coautores pueden tener ya uno (como autor o coautor) en ese semillero.
     */
    private function validarUnProyectoPorSemillero(int $semilleroId, array $ids, string $campo): void
    {
        $ocupados = User::whereIn('id', $ids)->whereHas('roles', fn ($r) => $r->where('name', 'Estudiante'))->get(['id', 'name'])
            ->filter(fn (User $u) => Proyecto::proyectoDelEstudianteEn($u, $semilleroId));

        if ($ocupados->isNotEmpty()) {
            throw ValidationException::withMessages([$campo => $campo === 'titulo'
                ? 'Ya tienes un proyecto en este semillero. Cada estudiante maneja un solo proyecto por semillero: gestiónalo desde «Mi Semillero».'
                : 'Ya tienen proyecto en este semillero: ' . $ocupados->pluck('name')->implode(', ') . '. Cada estudiante maneja un solo proyecto por semillero.']);
        }
    }

    private function validarCoautores(Semillero $semillero, int $autorId, array $ids, User $gestor): void
    {
        if ($ids && $this->coautoresDelSemillero($semillero, $autorId, $gestor)->whereIn('users.id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['coautores' => 'Selecciona estudiantes de tu programa inscritos en el semillero.']);
        }
    }
}
