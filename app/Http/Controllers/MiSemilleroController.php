<?php

namespace App\Http\Controllers;

use App\Models\Proyecto;
use App\Models\Semillero;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Mi Semillero» (estudiantes): un solo lugar para el semillero y SU proyecto.
 *
 * Cada estudiante maneja un proyecto por semillero (como autor o coautor).
 * Aquí ve su coordinador, el equipo de su proyecto y, según el caso:
 *   - si su equipo aún no tiene proyecto, lo crea ahí mismo;
 *   - si ya lo tiene, gestiona las entregas que puede adjuntar en eventos.
 */
class MiSemilleroController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $semilleros = $user->semillerosAprobados()
            ->with(['coordinador:id,name,avatar_path', 'tutor:id,name,avatar_path'])
            ->orderBy('semilleros.nombre')
            ->get(['semilleros.id', 'semilleros.nombre', 'semilleros.descripcion', 'semilleros.linea_tematica', 'semilleros.facultad', 'semilleros.programa', 'semilleros.coordinador_id', 'semilleros.tutor_id', 'semilleros.estado']);

        $semillero = $semilleros->firstWhere('id', $request->integer('semillero')) ?? $semilleros->first();

        return Inertia::render('MiSemillero/Index', [
            'semilleros' => $semilleros->map->only(['id', 'nombre']),
            'semillero' => $semillero ? $this->datosSemillero($semillero, $user) : null,
            'auth' => ['user' => $user->load('roles')],
        ]);
    }

    private function datosSemillero(Semillero $semillero, User $user): array
    {
        $proyecto = Proyecto::proyectoDelEstudianteEn($user, $semillero->id);

        if ($proyecto) {
            $proyecto->load(['autor:id,name,programa,avatar_path', 'coautores:id,name,programa,avatar_path', 'versiones' => fn ($q) => $q
                ->latest()->latest('id')]);
            $proyecto->versiones->each(function ($version) {
                $version->nombre_archivo = $version->nombre_archivo;
            });
        }

        return [
            'id' => $semillero->id,
            'nombre' => $semillero->nombre,
            'descripcion' => $semillero->descripcion,
            'linea_tematica' => $semillero->linea_tematica,
            'facultad' => $semillero->facultad,
            'programa' => $semillero->programa,
            // El coordinador del semillero; si no tiene uno aparte, su responsable (tutor_id).
            'coordinador' => $semillero->coordinador ?? $semillero->tutor,
            'proyecto' => $proyecto,
            'esAutor' => $proyecto?->autor_id === $user->id,
        ];
    }
}
