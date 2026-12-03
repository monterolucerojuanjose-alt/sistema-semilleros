<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\CatalogoAcademico;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class UserController extends Controller
{
    // Todos los usuarios tienen facultad y carrera: así ninguna pantalla que
    // filtra o agrupa por ellas encuentra usuarios «sin carrera».
    private const ROLES_CON_FACULTAD = ['Administrador', 'Coordinador', 'Docente/Tutor', 'Estudiante', 'Jurado'];

    private const ROLES_CON_CARRERA = self::ROLES_CON_FACULTAD;

    public function __construct()
    {
        // La gestión de usuarios es sólo del administrador, salvo «estudiantes»:
        // esa pantalla es la del docente/tutor y su ruta ya la restringe a ese
        // rol. Sin este except, el tutor recibía 403 al pulsar su propio menú.
        $this->middleware('role:Administrador')->except('estudiantes');
    }

    /**
     * Muestra el listado de registros.
     */
    public function index(Request $request): Response
    {
        $query = User::visiblesEnGestion()->with('roles');

        // Filtro por búsqueda
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('programa', 'like', "%{$search}%");
            });
        }

        // Filtro por rol
        if ($request->filled('role')) {
            $query->role($request->role);
        }

        // Filtro por estado
        if ($request->input('estado') === 'pendiente') {
            $query->whereNull('email_verified_at');
        } elseif ($request->filled('estado')) {
            $query->whereNotNull('email_verified_at');
            $query->where('estado', $request->estado);
        }

        // Filtros por facultad y por carrera (programa) — corrección 2.
        if ($request->filled('facultad')) {
            $query->where('facultad', $request->facultad);
        }
        if ($request->filled('programa')) {
            $query->where('programa', $request->programa);
        }

        // Ordenar
        $sortField = $request->get('sort_field', 'created_at');
        $sortDirection = $request->get('sort_direction', 'desc');
        $query->orderBy($sortField, $sortDirection);

        $users = $query->paginate(15)->withQueryString();

        // Estadísticas por rol
        $roles = \App\Support\RolesDisponibles::modelos();
        $roleStats = [];
        foreach ($roles as $role) {
            $roleStats[$role->name] = User::visiblesEnGestion()->role($role->name)->count();
        }

        return Inertia::render('Users/Index', [
            'users' => $users,
            'roles' => $roles,
            'roleStats' => $roleStats,
            'filters' => $request->only(['search', 'role', 'estado', 'facultad', 'programa']),
            'facultades' => CatalogoAcademico::FACULTADES,
            'auth' => [
                'user' => auth()->user()->load('roles')
            ]
        ]);
    }

    /**
     * Muestra el formulario de creación.
     */
    public function create(): Response
    {
        $roles = \App\Support\RolesDisponibles::modelos();

        return Inertia::render('Users/Create', [
            'roles' => $roles,
            'facultades' => CatalogoAcademico::FACULTADES,
            'rolesConFacultad' => self::ROLES_CON_FACULTAD,
            'rolesConCarrera' => self::ROLES_CON_CARRERA,
            'dominio' => CatalogoAcademico::DOMINIO_INSTITUCIONAL,
            'auth' => [
                'user' => auth()->user()->load('roles')
            ]
        ]);
    }

    /**
     * Guarda un registro nuevo en la base de datos.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->normalizarCorreo($request);
        $rol = $request->input('role');
        $facultad = $request->input('facultad');
        $datos = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'string', 'email', 'max:255', 'ends_with:' . CatalogoAcademico::DOMINIO_INSTITUCIONAL, Rule::unique(User::class)],
            'password' => 'required|string|min:8|confirmed',
            'role' => ['required', 'string', Rule::in(\App\Support\RolesDisponibles::nombres())],
            ...CatalogoAcademico::reglas(is_string($facultad) ? $facultad : null, obligatorio: true, programaObligatorio: true),
        ], [
            'email.ends_with' => 'Ingresa un correo institucional ' . CatalogoAcademico::DOMINIO_INSTITUCIONAL . '.',
            'facultad.required' => 'Selecciona una facultad.',
            'programa.required' => 'Selecciona una carrera.',
            'programa.required_with' => 'Selecciona una carrera de la facultad elegida.',
        ]);

        $user = DB::transaction(function () use ($datos) {
            $user = User::create([
                'name' => $datos['name'],
                'email' => $datos['email'],
                'facultad' => $datos['facultad'] ?? null,
                'programa' => $datos['programa'] ?? null,
                'password' => bcrypt($datos['password']),
                'estado' => 'activo',
            ]);
            $user->assignRole($datos['role']);

            return $user;
        });

        return $this->enviarConfirmacion($user, 'Usuario creado.');
    }

    /**
     * Muestra el detalle de un registro concreto.
     */
    public function show(User $user): Response
    {
        // Al acotar columnas hay que incluir SIEMPRE la clave con la que
        // Eloquent empareja los registros (tutor_id, autor_id). Sin ella la
        // relación se carga vacía aunque existan filas.
        $user->load([
            'roles',
            'semillerosAprobados:semilleros.id,nombre,estado',
            'semillerosComoTutor:id,nombre,estado,tutor_id',
            'proyectos:id,titulo,codigo,estado,autor_id',
        ]);

        return Inertia::render('Users/Show', [
            'user' => $user,
            // Resumen de actividad, para que la ficha diga algo más que el correo.
            'resumen' => [
                'proyectos' => $user->proyectos()->count(),
                'semilleros' => $user->semillerosAprobados()->count(),
                'semillerosComoTutor' => $user->semillerosComoTutor()->count(),
                'participacionesEventos' => $user->participacionesEventos()->count(),
                // Tabla vigente («certificates»); la antigua ya no se usa al emitir.
                'certificados' => $user->certificados()->where('estado', 'activo')->count(),
            ],
        ]);
    }

    /**
     * Muestra el formulario de edicion.
     */
    public function edit(User $user): Response
    {
        $roles = \App\Support\RolesDisponibles::modelos();
        $user->load('roles');

        return Inertia::render('Users/Edit', [
            'user' => $user,
            'roles' => $roles,
            'facultades' => CatalogoAcademico::FACULTADES,
            'dominio' => CatalogoAcademico::DOMINIO_INSTITUCIONAL,
            'auth' => [
                'user' => auth()->user()->load('roles')
            ]
        ]);
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        if ($request->input('email') !== $user->email) {
            $this->normalizarCorreo($request);
        }

        $cambioCorreo = $request->input('email') !== $user->email;
        $facultad = $request->input('facultad');
        $datos = $request->validate([
            'name' => 'required|string|max:255',
            'email' => [
                'required', 'string', 'email', 'max:255',
                Rule::unique(User::class)->ignore($user),
                Rule::when($cambioCorreo, ['ends_with:' . CatalogoAcademico::DOMINIO_INSTITUCIONAL]),
            ],
            'role' => ['required', 'string', Rule::in(\App\Support\RolesDisponibles::nombres())],
            'estado' => 'required|in:activo,inactivo',
            ...CatalogoAcademico::reglas(is_string($facultad) ? $facultad : null, obligatorio: true, programaObligatorio: true),
        ], [
            'email.ends_with' => 'Ingresa un correo institucional ' . CatalogoAcademico::DOMINIO_INSTITUCIONAL . '.',
            'facultad.required' => 'Selecciona una facultad.',
            'programa.required' => 'Selecciona una carrera.',
        ]);

        DB::transaction(function () use ($datos, $user, $cambioCorreo) {
            $user->fill(Arr::except($datos, 'role'));
            if ($cambioCorreo) {
                $user->email_verified_at = null;
            }
            $user->save();
            $user->syncRoles([$datos['role']]);
        });

        if ($cambioCorreo) {
            return $this->enviarConfirmacion($user, 'Usuario actualizado.');
        }

        return redirect()->route('users.index')
            ->with('success', 'Usuario actualizado exitosamente.');
    }

    private function normalizarCorreo(Request $request): void
    {
        $correo = $request->input('email');
        if (is_string($correo)) {
            $request->merge(['email' => mb_strtolower(trim($correo))]);
        }
    }

    private function enviarConfirmacion(User $user, string $mensaje): RedirectResponse
    {
        $respuesta = redirect()->route('users.index');

        try {
            $user->sendEmailVerificationNotification();
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            return $respuesta->with(
                'error',
                $mensaje . ' No se pudo enviar el correo de confirmación. El usuario puede reenviarlo al iniciar sesión.'
            );
        }

        return $respuesta->with('success', $mensaje . ' Se envió el enlace de confirmación a su correo.');
    }

    /**
     * Elimina un registro de la base de datos.
     */
    public function destroy(User $user): RedirectResponse
    {
        // No permitir eliminar el propio usuario
        if ($user->id === auth()->id()) {
            return redirect()->route('users.index')
                ->with('error', 'No puedes eliminar tu propio usuario.');
        }

        $user->delete();

        return redirect()->route('users.index')
            ->with('success', 'Usuario eliminado exitosamente.');
    }

    /**
     * Asignar rol a un usuario
     */
    public function assignRole(Request $request, User $user): RedirectResponse
    {
        $request->validate([
            'role' => ['required', 'string', Rule::in(\App\Support\RolesDisponibles::nombres())],
        ]);

        $user->assignRole($request->role);

        return redirect()->back()
            ->with('success', 'Rol asignado exitosamente.');
    }

    /**
     * Remover rol de un usuario
     */
    public function removeRole(Request $request, User $user): RedirectResponse
    {
        $request->validate([
            'role' => ['required', 'string', Rule::in(\App\Support\RolesDisponibles::nombres())],
        ]);

        $user->removeRole($request->role);

        return redirect()->back()
            ->with('success', 'Rol removido exitosamente.');
    }

    /**
     * Obtener usuarios por rol
     */
    public function getByRole(string $role)
    {
        $users = User::role($role)->get();

        return response()->json($users);
    }

    /**
     * Obtener estadísticas de usuarios por rol
     */
    public function getRoleStats()
    {
        $stats = [];
        $roles = \App\Support\RolesDisponibles::modelos();

        foreach ($roles as $role) {
            $stats[$role->name] = User::role($role->name)->count();
        }

        return response()->json($stats);
    }

    /**
     * Cambiar estado de un usuario
     */
    public function toggleEstado(User $user): RedirectResponse
    {
        // No permitir cambiar el estado del propio usuario
        if ($user->id === auth()->id()) {
            return redirect()->back()
                ->with('error', 'No puedes cambiar tu propio estado.');
        }

        $nuevoEstado = $user->estado === 'activo' ? 'inactivo' : 'activo';
        $user->update(['estado' => $nuevoEstado]);

        return redirect()->back()
            ->with('success', "Usuario {$nuevoEstado} exitosamente.");
    }

    /**
     * Resetear contraseña de un usuario
     */
    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $request->validate([
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user->update([
            'password' => bcrypt($request->password),
        ]);

        return redirect()->back()
            ->with('success', 'Contraseña actualizada exitosamente.');
    }
}
