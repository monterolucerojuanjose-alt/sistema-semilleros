<?php

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Models\Semillero;
use App\Models\User;
use App\Policies\SemilleroPolicy;
use App\Support\CatalogoAcademico;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Semilleros de investigación.
 *
 * Corrección 2 de los jurados — semilleros por facultad:
 *   - Cada semillero pertenece a una facultad y a un programa (obligatorios).
 *   - El administrador ve todos y los filtra por facultad y programa.
 *   - El coordinador solo ve, crea y gestiona los de SU facultad.
 *   - Al crear o editar, el coordinador elige al tutor (docente o
 *     coordinador) y marca a los estudiantes, que quedan inscritos de una vez.
 *     Todos deben ser de la misma facultad del semillero.
 * Las reglas de «quién puede qué» están en App\Policies\SemilleroPolicy.
 */
class SemilleroController extends Controller
{
    use AuthorizesRequests;

    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Listado de semilleros, con filtros por facultad y programa.
     */
    public function index(Request $request): Response|\Illuminate\Http\RedirectResponse
    {
        $user = $request->user();
        // El docente tutor usa «Mis Semilleros» y el estudiante «Mi Semillero».
        if (SemilleroPolicy::soloSemillerosACargo($user)) {
            return redirect()->route('mis-semilleros');
        }
        if (SemilleroPolicy::soloSemillerosInscritos($user)) {
            return redirect()->route('mi-semillero');
        }

        // Solo el administrador ve todas las facultades. El coordinador (y
        // cualquier otro rol) ve todos los semilleros de SU facultad, de
        // todos sus programas; aunque escriba otra facultad en la dirección,
        // se ignora.
        $veTodas = SemilleroPolicy::veTodasLasFacultades($user);
        $facultad = $veTodas ? $request->query('facultad') : $user->facultad;
        if ($facultad && ! array_key_exists($facultad, CatalogoAcademico::FACULTADES)) {
            $facultad = null;
        }
        // El coordinador queda fijo en SU programa.
        $programaFijo = SemilleroPolicy::programaDelCoordinador($user);
        $programa = $programaFijo ?? $request->query('programa');
        if ($programa && ! in_array($programa, $facultad ? CatalogoAcademico::programasDe($facultad) : array_merge(...array_values(CatalogoAcademico::FACULTADES)), true)) {
            $programa = null;
        }
        $estado = in_array($request->query('estado'), ['activo', 'inactivo'], true) ? $request->query('estado') : null;
        $buscar = trim((string) $request->query('q', ''));

        $alcance = Semillero::query()
            ->when(! $veTodas, fn ($q) => $q->where('facultad', $user->facultad ?? '__sin_facultad__'))
            ->when($programaFijo, fn ($q) => $q->where('programa', $programaFijo));

        $semilleros = (clone $alcance)
            ->with('tutor:id,name,email,avatar_path')
            ->withCount(['miembrosAprobados', 'proyectos', 'solicitudesPendientes'])
            ->when($facultad, fn ($q) => $q->where('facultad', $facultad))
            ->when($programa, fn ($q) => $q->where('programa', $programa))
            ->when($estado, fn ($q) => $q->where('estado', $estado))
            ->when($buscar !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('nombre', 'like', "%{$buscar}%")
                ->orWhere('linea_tematica', 'like', "%{$buscar}%")
                ->orWhere('programa', 'like', "%{$buscar}%")
                ->orWhereHas('tutor', fn ($t) => $t->where('name', 'like', "%{$buscar}%"))))
            ->orderBy('nombre')
            ->paginate(9)
            ->withQueryString()
            ->through(fn (Semillero $s) => [
                'id' => $s->id,
                'nombre' => $s->nombre,
                'linea_tematica' => $s->linea_tematica,
                'facultad' => $s->facultad,
                'programa' => $s->programa,
                'estado' => $s->estado,
                'tutor' => $s->tutor?->only(['id', 'name', 'avatar_url']),
                'integrantes' => $s->miembros_aprobados_count,
                'proyectos' => $s->proyectos_count,
                'solicitudes' => $s->solicitudes_pendientes_count,
                'puede_editar' => $user->can('update', $s),
                'puede_eliminar' => $user->can('delete', $s),
            ]);

        $ids = (clone $alcance)->pluck('id');

        return Inertia::render('Semilleros/Index', [
            'semilleros' => $semilleros,
            'resumen' => [
                'semilleros' => $ids->count(),
                'activos' => (clone $alcance)->where('estado', 'activo')->count(),
                'estudiantes' => \DB::table('semillero_user')->whereIn('semillero_id', $ids)->where('estado_solicitud', 'aprobado')->distinct()->count('user_id'),
                'proyectos' => Proyecto::whereIn('semillero_id', $ids)->count(),
            ],
            'facultades' => CatalogoAcademico::FACULTADES,
            'filtros' => ['facultad' => $facultad, 'programa' => $programa, 'estado' => $estado, 'q' => $buscar],
            // null = puede elegir cualquier facultad; texto = fijo en esa facultad.
            'facultadFija' => $veTodas ? null : $user->facultad,
            'programaFijo' => $programaFijo,
            'puedeCrear' => $user->can('create', Semillero::class),
            'auth' => [
                'user' => $user->load('roles'),
            ],
        ]);
    }

    /**
     * Formulario de creación.
     *
     * Corrección 2: el formulario recibe los tutores posibles (docentes y
     * coordinadores) y los estudiantes que se pueden inscribir, cada uno con
     * su facultad, para que la pantalla muestre solo los de la facultad
     * elegida. Ya no hay cupo ni clave: el coordinador inscribe directamente.
     */
    public function create(): Response
    {
        $this->authorize('create', Semillero::class);

        $user = auth()->user();

        return Inertia::render('Semilleros/Create', [
            'tutores' => $this->tutoresPosibles($user),
            'estudiantes' => $this->estudiantesPosibles($user),
            'facultades' => CatalogoAcademico::FACULTADES,
            'facultadFija' => $user->hasRole('Administrador') ? null : $user->facultad,
            'programaFijo' => SemilleroPolicy::programaDelCoordinador($user),
            'auth' => [
                'user' => $user->load('roles'),
            ],
        ]);
    }

    /**
     * Guarda un semillero nuevo y deja inscritos a los estudiantes elegidos.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Semillero::class);

        $user = $request->user();

        // El coordinador no elige facultad ni programa: el semillero queda en los suyos.
        if (! $user->hasRole('Administrador')) {
            $request->merge(['facultad' => $user->facultad]);
        }
        if ($programaFijo = SemilleroPolicy::programaDelCoordinador($user)) {
            $request->merge(['programa' => $programaFijo]);
        }

        $datos = $request->validate($this->reglasSemillero($request), $this->mensajesSemillero());

        $this->validarTutor($user, (int) $datos['tutor_id'], $datos['facultad']);
        $estudiantes = $this->validarEstudiantes(
            $user,
            $datos['estudiantes'] ?? [],
            $datos['facultad'],
            (bool) ($datos['permitir_otras_facultades'] ?? false),
        );

        DB::transaction(function () use ($datos, $user, $estudiantes) {
            $semillero = Semillero::create([
                'nombre' => $datos['nombre'],
                'descripcion' => $datos['descripcion'],
                'linea_tematica' => $datos['linea_tematica'],
                'facultad' => $datos['facultad'],
                'programa' => $datos['programa'],
                'tutor_id' => $datos['tutor_id'],
                'coordinador_id' => $user->hasRole('Coordinador') ? $user->id : null,
                'estado' => 'activo',
            ]);

            $this->sincronizarEstudiantes($semillero, $estudiantes);
        });

        $n = count($estudiantes);

        return redirect()->route('semilleros.index')
            ->with('success', 'Semillero creado exitosamente' . ($n ? " con {$n} estudiante(s) inscrito(s)." : '.'));
    }

    /**
     * Detalle de un semillero, con la gestión de integrantes.
     */
    public function show(Semillero $semillero): Response|\Illuminate\Http\RedirectResponse
    {
        $this->authorize('view', $semillero);

        $user = auth()->user();
        if (SemilleroPolicy::soloSemillerosACargo($user) && $semillero->tutor_id === $user->id) {
            return redirect()->route('mis-semilleros.show', $semillero);
        }
        if (SemilleroPolicy::soloSemillerosInscritos($user)) {
            return redirect()->route('mi-semillero', ['semillero' => $semillero->id]);
        }
        $puedeGestionar = $user->can('gestionarMiembros', $semillero);
        $semillero->load([
            'tutor:id,name,email,avatar_path',
            'miembrosAprobados' => fn ($q) => $q
                ->select('users.id', 'users.name', 'users.email', 'users.facultad', 'users.programa', 'users.avatar_path', 'users.email_verified_at')
                ->orderBy('users.name'),
        ]);
        if ($puedeGestionar) {
            $semillero->load('solicitudesPendientes');
        }

        return Inertia::render('Semilleros/Show', [
            'semillero' => $semillero,
            'puedeEditar' => $user->can('update', $semillero),
            'puedeGestionarMiembros' => $puedeGestionar,
            'puedeAmpliarBusqueda' => $user->hasRole('Administrador'),
            'candidatos' => $puedeGestionar ? $this->candidatosAMiembro($user, $semillero) : [],
            'auth' => [
                'user' => $user->load('roles'),
            ],
        ]);
    }

    /**
     * Formulario de edición.
     */
    public function edit(Semillero $semillero): Response
    {
        $this->authorize('update', $semillero);

        $user = auth()->user();
        $puedeGestionar = $user->can('gestionarMiembros', $semillero);

        return Inertia::render('Semilleros/Edit', [
            'semillero' => $semillero,
            'tutores' => $puedeGestionar ? $this->tutoresPosibles($user, $semillero) : [$user->only('id', 'name')],
            'facultades' => CatalogoAcademico::FACULTADES,
            // Solo el administrador puede pasar un semillero a otra facultad.
            'facultadFija' => $user->hasRole('Administrador') ? null : $semillero->facultad,
            'programaFijo' => SemilleroPolicy::programaDelCoordinador($user) ? $semillero->programa : null,
            // Inscripción de estudiantes: solo administrador y coordinador.
            'puedeGestionarMiembros' => $puedeGestionar,
            'estudiantes' => $puedeGestionar ? $this->estudiantesPosibles($user, $semillero) : [],
            'estudiantesInscritos' => $puedeGestionar ? $this->estudiantesInscritos($semillero)->all() : [],
            'auth' => [
                'user' => $user->load('roles'),
            ],
        ]);
    }

    /**
     * Actualiza un semillero y, si quien edita puede gestionar integrantes,
     * deja inscritos exactamente a los estudiantes marcados.
     */
    public function update(Request $request, Semillero $semillero): RedirectResponse
    {
        $this->authorize('update', $semillero);

        $user = $request->user();
        $reglaEstado = 'required|in:activo,inactivo';

        if (! $user->can('gestionarMiembros', $semillero)) {
            $semillero->update($request->validate([
                ...$this->reglasInformacionSemillero(),
                'estado' => $reglaEstado,
            ]));

            return redirect()->route('semilleros.show', $semillero)
                ->with('success', 'Semillero actualizado exitosamente.');
        }

        if (! $user->hasRole('Administrador')) {
            $request->merge(['facultad' => $semillero->facultad]);
        }
        if (SemilleroPolicy::programaDelCoordinador($user)) {
            $request->merge(['programa' => $semillero->programa]);
        }

        $datos = $request->validate([
            ...$this->reglasSemillero($request),
            'estado' => $reglaEstado,
        ], $this->mensajesSemillero());

        $this->validarTutor($user, (int) $datos['tutor_id'], $datos['facultad'], $semillero);

        $gestiona = $request->has('estudiantes');
        $estudiantes = $gestiona
            ? $this->validarEstudiantes(
                $user,
                $datos['estudiantes'] ?? [],
                $datos['facultad'],
                (bool) ($datos['permitir_otras_facultades'] ?? false),
                $semillero,
            )
            : [];

        DB::transaction(function () use ($semillero, $datos, $gestiona, $estudiantes) {
            // Campo por campo, nunca $request->all(): así no se cuela ningún
            // atributo que no venga del formulario.
            $semillero->update([
                'nombre' => $datos['nombre'],
                'descripcion' => $datos['descripcion'],
                'linea_tematica' => $datos['linea_tematica'],
                'facultad' => $datos['facultad'],
                'programa' => $datos['programa'],
                'tutor_id' => $datos['tutor_id'],
                'estado' => $datos['estado'],
            ]);

            if ($gestiona) {
                $this->sincronizarEstudiantes($semillero, $estudiantes, quitarLosDemas: true);
            }
        });

        return redirect()->route('semilleros.index')
            ->with('success', 'Semillero actualizado exitosamente.');
    }

    /**
     * Reglas comunes de crear y editar (corrección 2): el programa ahora es
     * OBLIGATORIO y debe pertenecer a la facultad elegida.
     */
    private function reglasSemillero(Request $request): array
    {
        return [
            ...$this->reglasInformacionSemillero(),
            ...CatalogoAcademico::reglas($request->input('facultad'), obligatorio: true, programaObligatorio: true),
            'tutor_id' => 'required|exists:users,id',
            // El tutor es obligatorio; los estudiantes no: primero se crea el
            // semillero y después se le agregan (desde aquí o desde su ficha).
            'estudiantes' => 'nullable|array',
            'estudiantes.*' => 'integer|distinct',
            // Excepción explícita: incluir estudiantes de otras facultades.
            'permitir_otras_facultades' => 'nullable|boolean',
        ];
    }

    private function reglasInformacionSemillero(): array
    {
        return [
            'nombre' => 'required|string|max:255',
            'descripcion' => 'required|string',
            'linea_tematica' => 'required|string|max:255',
        ];
    }

    private function mensajesSemillero(): array
    {
        return [
            'facultad.required' => 'Selecciona la facultad del semillero.',
            'programa.required' => 'Selecciona el programa del semillero.',
            'tutor_id.required' => 'Selecciona el coordinador responsable.',
        ];
    }

    /**
     * Elimina un semillero.
     */
    public function destroy(Semillero $semillero): RedirectResponse
    {
        $this->authorize('delete', $semillero);

        if ($semillero->proyectos()->count() > 0) {
            return redirect()->route('semilleros.index')
                ->with('error', 'No se puede eliminar el semillero porque tiene proyectos asociados.');
        }

        // Un semillero siempre tiene al menos un estudiante, así que ya no se
        // exige que esté vacío para eliminarlo (nunca se podría). Si no tiene
        // proyectos, se elimina y sus integrantes quedan libres para unirse a
        // otro semillero.
        $liberados = $semillero->miembrosAprobados()->count();

        DB::transaction(function () use ($semillero) {
            $semillero->usuarios()->detach();
            $semillero->delete();
        });

        return redirect()->route('semilleros.index')
            ->with('success', 'Semillero eliminado exitosamente.'
                . ($liberados ? " Sus {$liberados} integrante(s) quedaron libres para unirse a otro semillero." : ''));
    }

    /**
     * El coordinador (o el administrador) agrega un integrante desde la ficha
     * del semillero (corrección 2 de los jurados).
     *
     * Reglas:
     *   - Puede ser Estudiante o Docente/Tutor (un docente entra como
     *     co-investigador, rol «docente» en el semillero).
     *   - Por defecto debe ser de la MISMA facultad del semillero.
     *   - Excepción: alguien de OTRA facultad puede entrar (por ejemplo, un
     *     estudiante de Salud que se necesita en un proyecto de Ingeniería),
     *     pero solo si quien lo agrega lo confirma con «otra_facultad». Así la
     *     excepción es siempre una decisión explícita, nunca un error.
     *   - Si tenía una solicitud pendiente, queda aprobada.
     */
    public function agregarMiembro(Request $request, Semillero $semillero): RedirectResponse
    {
        $this->authorize('gestionarMiembros', $semillero);

        $datos = $request->validate([
            'user_id' => ['required', Rule::exists('users', 'id')],
            'otra_facultad' => 'nullable|boolean',
        ], [
            'user_id.required' => 'Selecciona a la persona que quieres agregar.',
        ]);

        $usuario = User::findOrFail($datos['user_id']);

        if (! $usuario->hasVerifiedEmail()) {
            return back()->with('error', "{$usuario->name} todavía está pendiente: debe confirmar su correo institucional antes de poder inscribirse en un semillero.");
        }

        $rol = match (true) {
            $usuario->hasRole('Estudiante') => 'estudiante',
            $usuario->hasRole('Docente/Tutor') && \App\Support\RolesDisponibles::docentesActivos() => 'docente',
            default => null,
        };

        if ($rol === null) {
            return back()->with('error', \App\Support\RolesDisponibles::docentesActivos() ? 'Solo se pueden agregar estudiantes o docentes.' : 'Solo se pueden agregar estudiantes.');
        }

        if (! User::incorporablesPor($request->user())->whereKey($usuario->id)->exists()) {
            return back()->with('error', 'Solo puedes agregar personas de tu programa académico.');
        }

        if ($rol === 'estudiante' && ($otro = $this->estudiantesEnOtroSemillero([$usuario->id], $semillero)->first())) {
            return back()->with('error', "{$usuario->name} ya pertenece al semillero «{$otro->semillero}». Un estudiante solo puede estar en un semillero.");
        }

        if ($usuario->id === $semillero->tutor_id) {
            return back()->with('error', "{$usuario->name} ya es el coordinador responsable de este semillero.");
        }

        $deOtraFacultad = $usuario->facultad !== $semillero->facultad;

        if ($deOtraFacultad && empty($datos['otra_facultad'])) {
            return back()->with('error', "{$usuario->name} es de «" . ($usuario->facultad ?? 'sin facultad') . "» y el semillero de «{$semillero->facultad}». Para agregarlo, confirma que entra como integrante de otra facultad.");
        }

        $semillero->usuarios()->syncWithoutDetaching([
            $usuario->id => [
                'rol_en_semillero' => $rol,
                'estado_solicitud' => 'aprobado',
                'fecha' => now(),
            ],
        ]);
        $this->avisarIngreso($semillero, [$usuario->id]);

        return back()->with('success', $deOtraFacultad
            ? "{$usuario->name} quedó agregado como integrante de otra facultad ({$usuario->facultad})."
            : "{$usuario->name} quedó agregado al semillero.");
    }

    /**
     * Retira a un estudiante del semillero (corrección 2 de los jurados).
     */
    public function quitarMiembro(Semillero $semillero, User $user): RedirectResponse
    {
        $this->authorize('gestionarMiembros', $semillero);

        $semillero->usuarios()->detach($user->id);

        return back()->with('success', "{$user->name} ya no pertenece al semillero.");
    }

    /**
     * Coordinación o administración resuelve solicitudes anteriores.
     */
    public function approveJoin(Request $request, Semillero $semillero, User $user): RedirectResponse
    {
        $this->authorize('approveJoin', $semillero);

        $request->validate([
            'estado' => 'required|in:aprobado,rechazado',
        ]);

        if ($request->estado === 'aprobado') {
            if (! $user->hasVerifiedEmail()) {
                return redirect()->back()
                    ->with('error', "{$user->name} todavía está pendiente: debe confirmar su correo antes de ser aceptado.");
            }
            if ($user->hasRole('Estudiante') && ($otro = $this->estudiantesEnOtroSemillero([$user->id], $semillero)->first())) {
                return redirect()->back()
                    ->with('error', "{$user->name} ya pertenece al semillero «{$otro->semillero}». Un estudiante solo puede estar en un semillero.");
            }
            if ($user->facultad !== $semillero->facultad) {
                return redirect()->back()
                    ->with('error', 'El estudiante no es de la facultad del semillero.');
            }
            if (! User::incorporablesPor($request->user())->whereKey($user->id)->exists()) {
                return back()->with('error', 'Solo puedes aceptar estudiantes de tu programa académico.');
            }

            if ($semillero->estaLleno()) {
                return redirect()->back()
                    ->with('error', 'El semillero ya alcanzó su cupo máximo de integrantes.');
            }
        }

        $semillero->solicitudesPendientes()->updateExistingPivot($user->id, [
            'estado_solicitud' => $request->estado,
        ]);

        $message = $request->estado === 'aprobado'
            ? 'Solicitud aprobada exitosamente.'
            : 'Solicitud rechazada.';

        return redirect()->back()
            ->with('success', $message);
    }

    /* ------------------------------------------------------------------ */

    /**
     * Docentes que pueden ser tutores, con su facultad para que la pantalla
     * filtre la lista según la facultad elegida. Coordinación incorpora
     * responsables de su programa y puede conservar el responsable actual.
     */
    private function tutoresPosibles(User $user, ?Semillero $semillero = null)
    {
        return User::role(\App\Support\RolesDisponibles::filtrar(['Docente/Tutor', 'Coordinador']))
            ->verificados()
            ->with('roles:id,name')
            ->when(! $user->hasRole('Administrador'), fn ($q) => $q->where(fn ($candidatos) => $candidatos
                ->incorporablesPor($user)
                ->orWhereIn('users.id', $semillero?->tutor_id ? [$semillero->tutor_id] : [])))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'facultad', 'programa']);
    }

    /**
     * Estudiantes que se pueden inscribir desde el formulario, con facultad y
     * programa. La pantalla muestra solo los de la facultad elegida y, si se
     * activa la excepción «Incluir otras facultades», también los demás.
     */
    private function estudiantesPosibles(User $user, ?Semillero $semillero = null)
    {
        // Un estudiante pertenece a un solo semillero: los que ya están en
        // otro no se ofrecen (en la edición sí aparecen los de este mismo).
        return User::role('Estudiante')
            ->verificados()
            ->whereNotIn('id', $this->idsEstudiantesConSemillero($semillero))
            ->whereNotNull('facultad')
            ->when(! $user->hasRole('Administrador'), fn ($q) => $q->where(fn ($candidatos) => $candidatos
                ->incorporablesPor($user)
                ->orWhereIn('users.id', $semillero ? $this->estudiantesInscritos($semillero) : [])))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'facultad', 'programa']);
    }

    /**
     * Personas que se pueden agregar desde la ficha: estudiantes y docentes
     * que aún no son integrantes aprobados ni el tutor del semillero.
     */
    private function candidatosAMiembro(User $gestor, Semillero $semillero)
    {
        $yaEstan = $semillero->usuarios()->wherePivot('estado_solicitud', 'aprobado')->pluck('users.id');

        return User::role(\App\Support\RolesDisponibles::filtrar(['Estudiante', 'Docente/Tutor']))
            ->verificados()
            ->incorporablesPor($gestor)
            ->with('roles:id,name')
            ->whereNotIn('id', $yaEstan)
            ->where('id', '!=', $semillero->tutor_id)
            // Estudiantes que ya están en otro semillero no se ofrecen; los
            // docentes sí, porque pueden acompañar varios semilleros.
            ->where(fn ($q) => $q->whereDoesntHave('roles', fn ($r) => $r->where('name', 'Estudiante'))
                ->orWhereNotIn('id', $this->idsEstudiantesConSemillero($semillero)))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'facultad', 'programa'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'facultad' => $u->facultad,
                'programa' => $u->programa,
                'rol' => $u->hasRole('Estudiante') ? 'Estudiante' : 'Docente',
            ])
            ->values();
    }

    /** IDs de los estudiantes que hoy están aprobados en el semillero. */
    private function estudiantesInscritos(Semillero $semillero)
    {
        return $semillero->usuarios()
            ->wherePivot('estado_solicitud', 'aprobado')
            ->whereHas('roles', fn ($q) => $q->where('name', 'Estudiante'))
            ->pluck('users.id');
    }

    /**
     * Cada estudiante marcado debe existir, tener rol Estudiante y ser de la
     * MISMA facultad del semillero, salvo que se active la excepción
     * $permitirOtras. Si uno no cumple, se rechaza todo el formulario con un
     * mensaje que dice cuál.
     */
    private function validarEstudiantes(User $gestor, array $ids, string $facultad, bool $permitirOtras = false, ?Semillero $semillero = null): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($ids === []) {
            return [];
        }

        $pendientes = User::whereIn('id', $ids)->whereNull('email_verified_at')->pluck('name');
        if ($pendientes->isNotEmpty()) {
            throw ValidationException::withMessages([
                'estudiantes' => 'Estas cuentas todavía están pendientes (no han confirmado su correo) y no se pueden inscribir: ' . $pendientes->implode(', ') . '.',
            ]);
        }

        $esAdministrador = $gestor->hasRole('Administrador');
        $validos = User::role('Estudiante')
            ->whereIn('id', $ids)
            ->when($esAdministrador && ! $permitirOtras, fn ($q) => $q->where('facultad', $facultad))
            ->when(! $esAdministrador, fn ($q) => $q->where(fn ($candidatos) => $candidatos
                ->incorporablesPor($gestor)
                ->orWhereIn('users.id', $semillero ? $this->estudiantesInscritos($semillero) : [])))
            ->pluck('id')
            ->all();

        $rechazados = array_diff($ids, $validos);

        if ($rechazados !== []) {
            $nombres = User::whereIn('id', $rechazados)->pluck('name')->implode(', ');
            $requisito = match (true) {
                ! $esAdministrador => 'Solo puedes inscribir estudiantes de tu programa académico.',
                $permitirOtras => 'Solo se pueden inscribir usuarios con rol Estudiante.',
                default => 'Solo se pueden inscribir estudiantes de ' . $facultad . ' (activa «Incluir otras facultades» para una excepción).',
            };

            throw ValidationException::withMessages([
                'estudiantes' => $requisito . ' No cumplen: ' . ($nombres ?: 'usuarios inexistentes') . '.',
            ]);
        }

        $ocupados = $this->estudiantesEnOtroSemillero($ids, $semillero);
        if ($ocupados->isNotEmpty()) {
            throw ValidationException::withMessages([
                'estudiantes' => 'Un estudiante solo puede pertenecer a un semillero. Ya están inscritos en otro: '
                    . $ocupados->map(fn ($o) => "{$o->name} («{$o->semillero}»)")->implode(', ') . '.',
            ]);
        }

        return $ids;
    }

    /**
     * Regla de la universidad: un ESTUDIANTE pertenece a un solo semillero
     * (los docentes, tutores y coordinadores sí pueden estar en varios).
     * Devuelve los estudiantes de $ids que ya están aprobados en otro
     * semillero distinto de $excepto, con el nombre de ese semillero.
     */
    private function estudiantesEnOtroSemillero(array $ids, ?Semillero $excepto = null): \Illuminate\Support\Collection
    {
        if ($ids === []) {
            return collect();
        }

        return DB::table('semillero_user')
            ->join('users', 'users.id', '=', 'semillero_user.user_id')
            ->join('semilleros', 'semilleros.id', '=', 'semillero_user.semillero_id')
            ->whereIn('semillero_user.user_id', $ids)
            ->where('semillero_user.estado_solicitud', 'aprobado')
            ->when($excepto, fn ($q) => $q->where('semillero_user.semillero_id', '!=', $excepto->id))
            ->whereIn('users.id', User::role('Estudiante')->select('id'))
            ->orderBy('users.name')
            ->get(['users.id', 'users.name', 'semilleros.nombre as semillero'])
            ->unique('id')
            ->values();
    }

    /** IDs de estudiantes aprobados en algún semillero distinto de $excepto. */
    private function idsEstudiantesConSemillero(?Semillero $excepto = null): \Illuminate\Support\Collection
    {
        return DB::table('semillero_user')
            ->where('estado_solicitud', 'aprobado')
            ->when($excepto, fn ($q) => $q->where('semillero_id', '!=', $excepto->id))
            ->distinct()
            ->pluck('user_id');
    }

    /**
     * Deja inscritos (aprobados) a los estudiantes indicados. Con
     * $quitarLosDemas, además retira a los estudiantes aprobados que ya no
     * están en la lista (así funciona el formulario de edición).
     */
    private function sincronizarEstudiantes(Semillero $semillero, array $ids, bool $quitarLosDemas = false): void
    {
        $inscritos = $this->estudiantesInscritos($semillero);

        if ($quitarLosDemas) {
            $retirar = $inscritos->diff($ids)->all();
            if ($retirar !== []) {
                $semillero->usuarios()->detach($retirar);
            }
        }

        // Los que ya estaban aprobados se dejan como están (conservan su fecha).
        $ids = array_values(array_diff($ids, $inscritos->all()));
        if ($ids === []) {
            return;
        }

        $pivote = [
            'rol_en_semillero' => 'estudiante',
            'estado_solicitud' => 'aprobado',
            'fecha' => now(),
        ];

        // syncWithoutDetaching: agrega o actualiza (una solicitud pendiente
        // pasa a aprobada) sin tocar a los demás integrantes.
        $semillero->usuarios()->syncWithoutDetaching(
            collect($ids)->mapWithKeys(fn ($id) => [$id => $pivote])->all()
        );
        $this->avisarIngreso($semillero, $ids);
    }

    /** Alerta a quienes acaban de entrar al semillero, con enlace a él. */
    private function avisarIngreso(Semillero $semillero, array $ids): void
    {
        \App\Services\Alertas::enviar(
            $ids,
            'Te agregaron a un semillero',
            "Ahora formas parte de «{$semillero->nombre}». Allí puedes registrar tus proyectos y ver a tu equipo.",
            'exito',
            \App\Services\Alertas::ruta('semilleros.show', $semillero->id),
            ['semillero_id' => $semillero->id],
        );
    }

    /**
     * El tutor debe ser docente (o coordinador) de la misma facultad del
     * semillero (corrección 2 de los jurados).
     */
    private function validarTutor(User $gestor, int $tutorId, string $facultad, ?Semillero $semillero = null): void
    {
        $tutor = User::find($tutorId);

        if (! $tutor || ! $tutor->hasRole(\App\Support\RolesDisponibles::filtrar(['Docente/Tutor', 'Coordinador']))) {
            throw ValidationException::withMessages(['tutor_id' => (\App\Support\RolesDisponibles::docentesActivos() ? 'El responsable debe ser un coordinador o un docente.' : 'El responsable debe ser un coordinador.')]);
        }

        if (! $tutor->hasVerifiedEmail()) {
            throw ValidationException::withMessages(['tutor_id' => "{$tutor->name} todavía está pendiente: debe confirmar su correo antes de ser el responsable del semillero."]);
        }

        if ($tutor->facultad !== $facultad) {
            throw ValidationException::withMessages([
                'tutor_id' => "El responsable es de la facultad «{$tutor->facultad}». Debe ser de la misma facultad del semillero ({$facultad}).",
            ]);
        }

        if ($tutorId !== $semillero?->tutor_id && ! User::incorporablesPor($gestor)->whereKey($tutorId)->exists()) {
            throw ValidationException::withMessages([
                'tutor_id' => 'Solo puedes asignar responsables de tu programa académico.',
            ]);
        }
    }
}
