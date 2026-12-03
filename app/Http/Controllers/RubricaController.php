<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContenidoRubrica;
use App\Models\Evento;
use App\Models\Rubrica;
use App\Support\CatalogosEvento;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class RubricaController extends Controller
{
    use AuthorizesRequests;

    public function __construct()
    {
        $this->middleware(['auth', 'verified']);
    }

    /**
     * Mostrar lista de rúbricas
     */
    public function index(): Response
    {
        $this->authorize('viewAny', Rubrica::class);

        $rubricas = Rubrica::with(['criterios', 'evento'])
            ->withCount('evaluaciones')
            ->orderBy('created_at', 'desc')
            ->get();

        return Inertia::render('Rubricas/Index', [
            'rubricas' => $rubricas,
        ]);
    }

    /**
     * Mostrar rúbrica específica
     */
    public function show(Rubrica $rubrica): Response
    {
        $this->authorize('view', $rubrica);

        $user = auth()->user();
        $rubrica->load(['criterios', 'evento']);

        $evaluaciones = $rubrica->evaluaciones()->with(['jurado', 'proyecto', 'eventoParticipante']);

        if (! $user->hasRole(['Administrador', 'Coordinador'])) {
            $evaluaciones->where('jurado_id', $user->id);
        }

        $rubrica->setRelation('evaluaciones', $evaluaciones->get());

        return Inertia::render('Rubricas/Show', [
            'rubrica' => $rubrica,
        ]);
    }

    /**
     * Mostrar formulario para editar rúbrica
     */
    public function edit(Rubrica $rubrica): Response
    {
        $this->authorize('update', $rubrica);

        $rubrica->load('criterios')->loadCount('evaluaciones');

        return Inertia::render('Rubricas/Edit', [
            'rubrica' => $rubrica,
            'eventos' => Evento::select('id', 'titulo')->orderBy('titulo')->get(),
            'modalidades' => CatalogosEvento::MODALIDADES,
        ]);
    }

    /**
     * Actualizar rúbrica
     */
    public function update(Request $request, Rubrica $rubrica): RedirectResponse
    {
        $this->authorize('update', $rubrica);

        return DB::transaction(function () use ($request, $rubrica) {
            $actual = Rubrica::query()->lockForUpdate()->findOrFail($rubrica->id);
            $tieneEvaluaciones = $actual->evaluaciones()->exists();
            $datos = $this->validarContenido($request, ! $tieneEvaluaciones);

            if ($actual->es_principal && $actual->evento_id) {
                if ((int) ($datos['evento_id'] ?? $actual->evento_id) !== $actual->evento_id || ! empty($datos['modalidad'])) {
                    throw ValidationException::withMessages(['evento_id' => 'La rúbrica principal debe seguir vinculada a su evento y a todas sus modalidades.']);
                }
                $datos['evento_id'] = $actual->evento_id;
                $datos['modalidad'] = null;
            }

            $actual->update(Arr::except($datos, 'criterios') + ['evento_id' => null, 'modalidad' => null]);

            if (! $tieneEvaluaciones) {
                $actual->reemplazarCriterios($datos['criterios']);
            }

            return redirect()->route('rubricas.index')->with('success', $tieneEvaluaciones
                ? 'Se actualizaron los datos de la rúbrica. Se conservaron los criterios y las calificaciones registradas.'
                : 'Rúbrica actualizada exitosamente.');
        });
    }

    /**
     * Eliminar rúbrica
     */
    public function destroy(Rubrica $rubrica): RedirectResponse
    {
        $this->authorize('delete', $rubrica);

        return DB::transaction(function () use ($rubrica) {
            $actual = Rubrica::query()->with('evento:id,titulo')->lockForUpdate()->findOrFail($rubrica->id);

            // Una rúbrica programada para un evento no se borra suelta: el
            // evento quedaría sin con qué calificar. Al eliminar el evento, la
            // rúbrica queda libre (evento_id pasa a null) y ya se puede borrar.
            if ($actual->evento) {
                return redirect()->route('rubricas.index')->with('error',
                    "No se puede eliminar la rúbrica «{$actual->nombre}»: está programada para el evento «{$actual->evento->titulo}». "
                    . 'Para eliminarla, primero elimina el evento.');
            }
            if ($actual->evaluaciones()->exists()) {
                return redirect()->route('rubricas.index')->with('error',
                    "No se puede eliminar la rúbrica «{$actual->nombre}»: ya se usó para calificar proyectos y borrarla eliminaría esas notas.");
            }

            $actual->delete();

            return redirect()->route('rubricas.index')
                ->with('success', 'Rúbrica eliminada exitosamente.');
        });
    }

    private function validarContenido(Request $request, bool $conCriterios = true): array
    {
        $reglas = ContenidoRubrica::reglas();
        $validator = Validator::make($request->all(), [
            ...($conCriterios ? $reglas : Arr::only($reglas, ['nombre', 'descripcion'])),
            'evento_id' => 'nullable|exists:eventos,id',
            // Texto libre: un evento puede tener modalidades propias además del catálogo.
            'modalidad' => 'nullable|string|max:150',
        ], [
            'descripcion.required' => 'Describe para qué sirve esta rúbrica y cómo se realizará la evaluación.',
        ]);
        if ($conCriterios) {
            $validator->after(fn ($resultado) => ContenidoRubrica::validarPesos($resultado, 'criterios'));
        }

        return $validator->validate();
    }
}
