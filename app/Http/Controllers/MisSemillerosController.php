<?php

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Models\Semillero;
use App\Models\VersionProyecto;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Mis Semilleros» (docente tutor): los semilleros a su cargo y, dentro de
 * cada uno, los proyectos y las entregas de sus estudiantes.
 */
class MisSemillerosController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $semilleros = Semillero::where('tutor_id', $user->id)
            ->withCount(['miembrosAprobados', 'proyectos'])
            ->orderBy('nombre')
            ->get()
            ->map(fn (Semillero $s) => [
                'id' => $s->id,
                'nombre' => $s->nombre,
                'linea_tematica' => $s->linea_tematica,
                'facultad' => $s->facultad,
                'programa' => $s->programa,
                'estado' => $s->estado,
                'integrantes' => $s->miembros_aprobados_count,
                'proyectos' => $s->proyectos_count,
            ]);

        return Inertia::render('MisSemilleros/Index', [
            'semilleros' => $semilleros,
            'auth' => ['user' => $user->load('roles')],
        ]);
    }

    public function show(Request $request, Semillero $semillero): Response
    {
        $user = $request->user();
        abort_unless($semillero->tutor_id === $user->id, 403, 'Este semillero no está a tu cargo.');

        $semillero->load('tutor:id,name,email,avatar_path');
        $integrantes = $semillero->miembrosAprobados()->orderBy('users.name')
            ->get(['users.id', 'users.name', 'users.email', 'users.programa', 'users.avatar_path']);

        $proyectos = Proyecto::where('semillero_id', $semillero->id)
            ->with(['autor:id,name,avatar_path', 'coautores:id,name,avatar_path', 'versiones' => fn ($q) => $q
                ->latest()->latest('id')])
            ->orderBy('titulo')
            ->get()
            ->map(function (Proyecto $p) {
                $versiones = $p->versiones->map(fn (VersionProyecto $v) => [
                    'id' => $v->id,
                    'nombre_archivo' => $v->nombre_archivo,
                    'comentario' => $v->comentario,
                    'created_at' => $v->created_at,
                    'observaciones_tutor' => $v->observaciones_tutor,
                    'nombre_retroalimentacion' => $v->nombre_retroalimentacion,
                ])->values();

                return [
                    'id' => $p->id,
                    'codigo' => $p->codigo,
                    'titulo' => $p->titulo,
                    'resumen' => $p->resumen,
                    'equipo' => collect([$p->autor])->merge($p->coautores)->filter()->map->only(['id', 'name', 'avatar_url'])->values(),
                    'versiones' => $versiones,
                    'estado' => $versiones->isEmpty() ? 'sin_entrega' : 'con_entrega',
                ];
            });

        return Inertia::render('MisSemilleros/Show', [
            'semillero' => $semillero->only(['id', 'nombre', 'descripcion', 'linea_tematica', 'facultad', 'programa', 'estado']),
            'integrantes' => $integrantes->map(fn ($u) => $u->only(['id', 'name', 'email', 'programa', 'avatar_url'])),
            'proyectos' => $proyectos,
            'puedeEditar' => $user->can('update', $semillero),
            'auth' => ['user' => $user->load('roles')],
        ]);
    }

}
