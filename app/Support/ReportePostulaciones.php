<?php

namespace App\Support;

use App\Models\EventoParticipante;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ReportePostulaciones
{
    public const ESTADOS = ['pendiente', 'admitidos', 'aprobado', 'rechazado', 'inscrito', 'asistio', 'no_asistio', 'cancelado'];

    public const ESTADOS_EVALUACION = ['sin_evaluar', 'en_revision', 'evaluado'];

    public const ESTADOS_ADMITIDOS = EventoParticipante::ESTADOS_ACEPTADOS;

    public static function registros(array $filtros, User $usuario): Collection
    {
        $query = EventoParticipante::paraGestion($usuario)->with([
            'evento:id,titulo', 'usuario:id,name,email,facultad,programa',
            'versionProyecto:id,proyecto_id,archivo',
            'versionProyecto.proyecto:id,semillero_id',
            'versionProyecto.proyecto.semillero:id,nombre,facultad,programa',
            'evaluador:id,name', 'segundoEvaluador:id,name',
            'evaluaciones.rubrica:id,nombre',
        ]);

        foreach (['evento_id', 'estado', 'modalidad', 'estado_evaluacion'] as $campo) {
            if (isset($filtros[$campo])) {
                if ($campo === 'estado' && $filtros[$campo] === 'admitidos') {
                    $query->whereIn('estado', self::ESTADOS_ADMITIDOS);
                } else {
                    $query->where($campo, $filtros[$campo]);
                }
            }
        }

        if (isset($filtros['programa'])) {
            $query->delPrograma($filtros['programa']);
        }

        $query->when($filtros['semillero_id'] ?? null, fn (Builder $q, $id) => $q
            ->whereHas('versionProyecto.proyecto', fn (Builder $proyecto) => $proyecto->where('semillero_id', $id)));
        $query->when($filtros['fecha_inicio'] ?? null, fn (Builder $q, $fecha) => $q->whereDate('created_at', '>=', $fecha));
        $query->when($filtros['fecha_fin'] ?? null, fn (Builder $q, $fecha) => $q->whereDate('created_at', '<=', $fecha));

        return $query->latest('created_at')->orderByDesc('id')->get()->map(function (EventoParticipante $propuesta): array {
            $version = $propuesta->versionProyecto;
            $sector = $propuesta->sectorAcademico();

            return [
                'id' => $propuesta->id,
                'evento' => $propuesta->evento?->titulo,
                'proyecto' => $propuesta->titulo_proyecto,
                'integrantes' => self::integrantes($propuesta),
                'facultad' => $sector['facultad'],
                'programa' => $sector['programa'],
                'semillero' => $version?->proyecto?->semillero?->nombre,
                'modalidad' => $propuesta->modalidad,
                'area' => $propuesta->area_participacion,
                'estado' => $propuesta->estado,
                'documento' => $version?->nombre_archivo ?? ($propuesta->archivo_proyecto ? 'Documento adjunto' : null),
                'motivo_rechazo' => $propuesta->motivo_rechazo,
                'evaluadores' => $propuesta->nombresEvaluadores(),
                'rubricas' => $propuesta->evaluaciones->pluck('rubrica.nombre')->filter()->unique()->implode(', ') ?: null,
                'estado_evaluacion' => $propuesta->estado_evaluacion,
                'nota_final' => $propuesta->nota_final !== null ? (float) $propuesta->nota_final : null,
                'fecha' => $propuesta->created_at?->format('d/m/Y'),
                'fecha_resolucion' => $propuesta->fecha_revision?->format('d/m/Y'),
                'envios' => $propuesta->intentos_envio,
                'pago' => match ($propuesta->estado_pago) {
                    null, '' => 'Sin costo',
                    'pendiente' => 'Pendiente',
                    'pagado' => 'Pagado',
                    'pagado_sin_cupo' => 'Pagado (sin cupo)',
                    default => ucfirst((string) $propuesta->estado_pago),
                },
            ];
        })->when(isset($filtros['facultad']), fn (Collection $filas) => $filas->where('facultad', $filtros['facultad']))->values();
    }

    public static function indicadores(Collection $registros): array
    {
        $estudiantes = fn (Collection $filas) => $filas->pluck('integrantes')->flatten(1)
            ->pluck('email')->filter()->map(fn (string $correo) => mb_strtolower($correo))->unique()->count();

        return [
            ['etiqueta' => 'Propuestas', 'valor' => $registros->count()],
            ['etiqueta' => 'Estudiantes únicos', 'valor' => $estudiantes($registros)],
            ['etiqueta' => 'Estudiantes admitidos', 'valor' => $estudiantes($registros->whereIn('estado', self::ESTADOS_ADMITIDOS))],
            ['etiqueta' => 'Estudiantes con rechazo', 'valor' => $estudiantes($registros->where('estado', 'rechazado'))],
            ['etiqueta' => 'Propuestas pendientes', 'valor' => $registros->where('estado', 'pendiente')->count()],
            ['etiqueta' => 'Propuestas evaluadas', 'valor' => $registros->where('estado_evaluacion', 'evaluado')->count()],
        ];
    }

    private static function integrantes(EventoParticipante $propuesta): array
    {
        $equipo = collect($propuesta->participantes ?? [])
            ->filter(fn ($persona) => is_array($persona) && ! empty($persona['nombre']))
            ->map(fn (array $persona) => [
                'nombre' => $persona['nombre'],
                'email' => trim($persona['email'] ?? ''),
            ]);

        if ($propuesta->usuario) {
            $equipo->push(['nombre' => $propuesta->usuario->name, 'email' => $propuesta->usuario->email]);
        }

        // Semestre de cada integrante, tal como lo declaró en el formato de inscripción.
        $semestres = collect($propuesta->formato_inscripcion['integrantes'] ?? [])
            ->mapWithKeys(fn ($i) => [mb_strtolower(trim((string) ($i['email'] ?? ''))) => $i['semestre'] ?? null]);
        // Formatos anteriores: un solo semestre para todo el equipo («6.º semestre»).
        $comun = (int) ($propuesta->formato_inscripcion['generales']['semestre'] ?? 0) ?: null;

        return $equipo->unique(fn (array $persona) => mb_strtolower($persona['email'] ?: $persona['nombre']))
            ->map(fn (array $persona) => $persona + ['semestre' => $semestres[mb_strtolower($persona['email'])] ?? $comun])
            ->values()->all();
    }
}
