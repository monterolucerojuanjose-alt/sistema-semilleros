<?php

namespace App\Models;

use App\Support\CatalogoAcademico;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * ============================================================================
 * MODELO: PARTICIPANTE DE UN EVENTO
 * ============================================================================
 *
 * Registro de una persona inscrita a un evento, con su propuesta de proyecto
 * y, más adelante, con la evaluación que recibe.
 *
 * No debe confundirse con InscripcionEvento: aquel inscribe proyectos que ya
 * existen en el sistema, mientras que este recoge propuestas presentadas
 * directamente al evento, con su propio archivo y sus propios datos.
 *
 * El registro atraviesa dos procesos consecutivos, y por eso tiene dos campos
 * de estado independientes:
 *
 *   1. Admisión  (campo «estado»)
 *      pendiente → aprobado / rechazado → inscrito → asistio / no_asistio
 *
 *   2. Evaluación  (campo «estado_evaluacion»)
 *      sin_evaluar → en_revision → evaluado
 *
 * Mantenerlos separados permite que un proyecto admitido esté aún sin
 * calificar sin que ninguno de los dos estados contradiga al otro.
 *
 * Tabla asociada: evento_participantes
 *
 * @property int    $id
 * @property int    $evento_id
 * @property int    $user_id
 * @property string $carrera             Heredado de antes de la convocatoria actual; se conserva solo para inscripciones viejas.
 * @property string $modalidad           Modalidad de participación de la propuesta.
 * @property string $area_participacion  Área de participación (científica) de la propuesta.
 * @property string $estado             Situación en el proceso de admisión.
 * @property string $titulo_proyecto
 * @property string $archivo_proyecto   Ruta del documento presentado.
 * @property array  $participantes      Integrantes del equipo.
 * @property int    $intentos_envio     Cuántas veces se ha enviado esta propuesta (sube al corregir un rechazo).
 * @property string $aula               Aula asignada para la presentación.
 * @property string $horario            Horario asignado.
 * @property int    $revisado_por       Quién resolvió la admisión.
 * @property string $motivo_rechazo
 * @property int    $evaluador_id       Jurado que califica.
 * @property float  $nota_final         Nota obtenida, de 0.0 a 100.0.
 * @property string $estado_evaluacion  Situación en el proceso de evaluación.
 *
 * @property-read string $estado_texto        Estado con formato de presentación.
 * @property-read string $estado_badge_class  Clases de estilo para la etiqueta.
 * @property-read string $programa_reporte    Área de participación, o la carrera si es una inscripción anterior a ese campo.
 */
class EventoParticipante extends Model
{
    use HasFactory;

    public const ESTADOS_ACEPTADOS = ['aprobado', 'inscrito', 'asistio', 'no_asistio'];

    public const MOTIVO_VENCIMIENTO = 'Se agotó el plazo de revisión. El evento comenzó antes de que coordinación resolviera la propuesta.';

    private const PROGRAMAS_LEGADOS = [
        'Nutricion' => 'Nutrición y Dietética',
        'Enfermeria' => 'Enfermería',
        'Ingenieria de Sistemas' => 'Ingeniería de Sistemas',
        'Radiologia' => 'Tecnología en Radiodiagnóstico y Radioterapia',
        'Ingenieria Ambiental' => 'Ingeniería Ambiental',
        'Mecatronica' => 'Ingeniería Mecatrónica',
        'Derecho' => 'Derecho',
        'Terapia Ocupacional' => 'Terapia Ocupacional',
    ];

    public function scopeParaGestion(Builder $query, User $usuario): Builder
    {
        if ($usuario->hasRole('Administrador')) {
            return $query;
        }

        if (! $usuario->hasRole('Coordinador') || blank($usuario->programa)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->delPrograma($usuario->programa);
    }

    public function scopeDelPrograma(Builder $query, string $programa): Builder
    {
        $conexion = $query->getConnection();
        $semillero = $conexion->table('versiones_proyecto')
            ->join('proyectos', 'proyectos.id', '=', 'versiones_proyecto.proyecto_id')
            ->join('semilleros', 'semilleros.id', '=', 'proyectos.semillero_id')
            ->whereColumn('versiones_proyecto.id', 'evento_participantes.version_proyecto_id')
            ->select('semilleros.programa');
        $autor = $conexion->table('users')->whereColumn('users.id', 'evento_participantes.user_id')->select('users.programa');
        $casos = str_repeat(' WHEN ? THEN ?', count(self::PROGRAMAS_LEGADOS));
        $valoresLegados = [];
        foreach (self::PROGRAMAS_LEGADOS as $carrera => $programaVigente) {
            array_push($valoresLegados, $carrera, $programaVigente);
        }

        return $query->whereRaw(
            "COALESCE(NULLIF(evento_participantes.programa_proyecto, ''), ({$semillero->toSql()}),"
            . " CASE evento_participantes.carrera{$casos} END, ({$autor->toSql()})) = ?",
            [...$semillero->getBindings(), ...$valoresLegados, ...$autor->getBindings(), $programa]
        );
    }

    public function sectorAcademico(): array
    {
        if (filled($this->programa_proyecto)) {
            return ['programa' => $this->programa_proyecto, 'facultad' => $this->facultad_proyecto];
        }

        return self::sectorDelProyecto($this->versionProyecto?->proyecto, $this->usuario, $this->carrera);
    }

    public static function sectorDelProyecto(?Proyecto $proyecto, ?User $autor, ?string $carrera = null): array
    {
        $semillero = $proyecto?->semillero;
        $facultad = $semillero?->facultad ?? $autor?->facultad;
        $programa = $semillero?->programa ?? self::PROGRAMAS_LEGADOS[$carrera] ?? $autor?->programa;

        foreach (CatalogoAcademico::FACULTADES as $nombre => $programas) {
            if (in_array($programa, $programas, true)) {
                $facultad = $nombre;
                break;
            }
        }

        return ['programa' => $programa, 'facultad' => $facultad];
    }

    /**
     * Campos que se pueden rellenar de forma masiva.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        // --- Datos de la inscripción ---
        'evento_id',
        'user_id',
        'carrera',
        'programa_proyecto',
        'facultad_proyecto',
        'modalidad',
        'area_participacion',
        'estado',
        'estado_pago', // null (gratis), pendiente, pagado, pagado_sin_cupo
        'observaciones',

        // --- Propuesta presentada ---
        'titulo_proyecto',
        'descripcion_proyecto',
        'archivo_proyecto',
        'version_proyecto_id',
        'participantes',
        'formato_inscripcion',
        'intentos_envio',

        // --- Asignación logística, una vez admitido ---
        'programacion',
        'aula',
        'horario',

        // --- Resolución de la admisión ---
        'fecha_revision',
        'revisado_por',
        'motivo_rechazo',

        // --- Evaluación del proyecto ---
        'evaluador_id',
        'segundo_evaluador_id',
        'nota_final',
        'analisis_proyecto',
        'fortalezas',
        'debilidades',
        'recomendaciones',
        'estado_evaluacion',
        'fecha_evaluacion',
    ];

    /**
     * Conversión automática de tipos de cada campo.
     *
     * «participantes» se guarda como JSON porque un proyecto puede presentarse
     * en equipo, y el número de integrantes varía. Guardarlo así evita crear
     * una tabla adicional para un dato que solo se consulta junto al registro.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'participantes' => 'array',
        'formato_inscripcion' => 'array',
        'version_proyecto_id' => 'integer',
        'fecha_revision' => 'datetime',
        'fecha_evaluacion' => 'datetime',
        'nota_final' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /** Órdenes de pago de esta inscripción (modalidad paga). */
    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'evento_participante_id');
    }

    /** La orden más reciente (si se rechazó, al reintentar se crea otra). */
    public function pagoVigente(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Pago::class, 'evento_participante_id')->latestOfMany();
    }

    /**
     * Evento al que corresponde esta participación.
     *
     * @return BelongsTo Relación de pertenencia con Evento.
     */
    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class);
    }

    /**
     * Estudiante que se inscribe.
     *
     * @return BelongsTo Relación de pertenencia con User.
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Persona que aprobó o rechazó la inscripción.
     *
     * @return BelongsTo Relación de pertenencia con User.
     */
    public function revisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revisado_por');
    }

    /**
     * Jurado o docente que califica el proyecto.
     *
     * Es una relación distinta de la del revisor: quien admite la propuesta
     * no tiene por qué ser quien después la evalúa.
     *
     * @return BelongsTo Relación de pertenencia con User.
     */
    public function evaluador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluador_id');
    }

    public function segundoEvaluador(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function versionProyecto(): BelongsTo
    {
        return $this->belongsTo(VersionProyecto::class);
    }

    public function evaluadorIds(): array
    {
        return array_map('intval', array_values(array_filter([$this->evaluador_id, $this->segundo_evaluador_id])));
    }

    public function nombresEvaluadores(): ?string
    {
        return implode(', ', array_filter([$this->evaluador?->name, $this->segundoEvaluador?->name])) ?: null;
    }

    public function calificacionDelEvaluador(?Evaluacion $evaluacion): ?array
    {
        if (! $evaluacion && ($this->segundo_evaluador_id || $this->estado_evaluacion !== 'evaluado')) {
            return null;
        }

        return [
            'nota_final' => $evaluacion?->nota_final ?? $this->nota_final,
            'fecha_evaluacion' => $evaluacion?->updated_at ?? $this->fecha_evaluacion,
            'analisis_proyecto' => $evaluacion?->observaciones ?? $this->analisis_proyecto,
            'fortalezas' => $evaluacion?->retroalimentacion_evento['fortalezas'] ?? $this->fortalezas,
            'debilidades' => $evaluacion?->retroalimentacion_evento['debilidades'] ?? $this->debilidades,
            'recomendaciones' => $evaluacion?->retroalimentacion_evento['recomendaciones'] ?? $this->recomendaciones,
        ];
    }

    public function desgloseDeEvaluadores(): Collection
    {
        return $this->evaluaciones()
            ->whereIn('jurado_id', $this->evaluadorIds())
            ->where('estado', 'Evaluado')
            ->with(['jurado:id,name', 'rubrica:id,nombre,descripcion', 'detalleEvaluaciones.criterio'])
            ->orderBy('id')->get()
            ->map(function (Evaluacion $evaluacion) {
                $rubrica = $evaluacion->desglosePorCriterio();

                return $rubrica ? $rubrica + [
                    'id' => $evaluacion->id,
                    'evaluador' => $evaluacion->jurado?->name,
                    'nota' => $evaluacion->nota_final,
                    'observaciones' => $evaluacion->observaciones,
                ] : null;
            })->filter()->values();
    }

    /**
     * Evaluaciones con rúbrica registradas sobre esta propuesta.
     *
     * Normalmente es una por jurado asignado. El detalle criterio por
     * criterio vive en DetalleEvaluacion, colgado de cada una de estas filas.
     *
     * @return HasMany Relación de uno a muchos con Evaluacion.
     */
    public function evaluaciones(): HasMany
    {
        return $this->hasMany(Evaluacion::class);
    }

    /**
     * Filtro reutilizable: inscripciones sin resolver.
     *
     * Alimenta la bandeja de revisión del coordinador.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query  Consulta en curso.
     * @return \Illuminate\Database\Eloquent\Builder Consulta con el filtro aplicado.
     */
    public function scopePendientes($query)
    {
        return $query->where('estado', 'pendiente');
    }

    /**
     * Filtro reutilizable: inscripciones aprobadas.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query  Consulta en curso.
     * @return \Illuminate\Database\Eloquent\Builder Consulta con el filtro aplicado.
     */
    public function scopeAprobadas($query)
    {
        return $query->where('estado', 'aprobado');
    }

    /**
     * Filtro reutilizable: inscripciones rechazadas.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query  Consulta en curso.
     * @return \Illuminate\Database\Eloquent\Builder Consulta con el filtro aplicado.
     */
    public function scopeRechazadas($query)
    {
        return $query->where('estado', 'rechazado');
    }

    /**
     * Filtro reutilizable: participantes con la inscripción confirmada.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query  Consulta en curso.
     * @return \Illuminate\Database\Eloquent\Builder Consulta con el filtro aplicado.
     */
    public function scopeInscritos($query)
    {
        return $query->where('estado', 'inscrito');
    }

    /**
     * Filtro reutilizable: quienes efectivamente asistieron.
     *
     * Es el filtro relevante para emitir certificados de asistencia: se
     * certifica a quien asistió, no a quien solo se inscribió.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query  Consulta en curso.
     * @return \Illuminate\Database\Eloquent\Builder Consulta con el filtro aplicado.
     */
    public function scopeAsistieron($query)
    {
        return $query->where('estado', 'asistio');
    }

    /**
     * Filtro reutilizable: participantes de un evento concreto.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query  Consulta en curso.
     * @param  int  $eventoId  Identificador del evento.
     * @return \Illuminate\Database\Eloquent\Builder Consulta con el filtro aplicado.
     */
    public function scopePorEvento($query, $eventoId)
    {
        return $query->where('evento_id', $eventoId);
    }

    /**
     * Filtro reutilizable: participaciones de una persona.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query  Consulta en curso.
     * @param  int  $userId  Identificador del usuario.
     * @return \Illuminate\Database\Eloquent\Builder Consulta con el filtro aplicado.
     */
    public function scopePorUsuario($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Filtro reutilizable: proyectos que nadie ha empezado a calificar.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query  Consulta en curso.
     * @return \Illuminate\Database\Eloquent\Builder Consulta con el filtro aplicado.
     */
    public function scopeSinEvaluar($query)
    {
        return $query->where('estado_evaluacion', 'sin_evaluar');
    }

    /**
     * Filtro reutilizable: proyectos con la evaluación a medias.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query  Consulta en curso.
     * @return \Illuminate\Database\Eloquent\Builder Consulta con el filtro aplicado.
     */
    public function scopeEnRevision($query)
    {
        return $query->where('estado_evaluacion', 'en_revision');
    }

    /**
     * Filtro reutilizable: proyectos ya calificados.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query  Consulta en curso.
     * @return \Illuminate\Database\Eloquent\Builder Consulta con el filtro aplicado.
     */
    public function scopeEvaluados($query)
    {
        return $query->where('estado_evaluacion', 'evaluado');
    }

    /**
     * Filtro reutilizable: proyectos asignados a un jurado.
     *
     * Es el filtro que usa la pantalla del jurado para mostrarle únicamente
     * los proyectos que le tocan.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query  Consulta en curso.
     * @param  int  $evaluadorId  Identificador del jurado.
     * @return \Illuminate\Database\Eloquent\Builder Consulta con el filtro aplicado.
     */
    public function scopePorEvaluador($query, $evaluadorId)
    {
        return $query->where(fn ($q) => $q->where('evaluador_id', $evaluadorId)->orWhere('segundo_evaluador_id', $evaluadorId));
    }

    public function scopeEvaluadasPor($query, int $evaluadorId)
    {
        return $query->where(fn ($q) => $q
            ->whereHas('evaluaciones', fn ($nota) => $nota->where('jurado_id', $evaluadorId)->where('estado', 'Evaluado'))
            ->orWhere(fn ($legado) => $legado->where('evaluador_id', $evaluadorId)
                ->whereNull('segundo_evaluador_id')
                ->where('estado_evaluacion', 'evaluado')));
    }

    /**
     * Si esta propuesta es una corrección de un rechazo anterior.
     *
     * Se accede como propiedad: $participante->es_correccion
     *
     * @return bool
     */
    public function getEsCorreccionAttribute(): bool
    {
        return $this->intentos_envio > 1;
    }

    public function getRechazoPorPlazoAttribute(): bool
    {
        return $this->estado === 'rechazado' && $this->revisado_por === null && $this->motivo_rechazo === self::MOTIVO_VENCIMIENTO;
    }

    public function puedeCancelar(Evento $evento): bool
    {
        return $this->estado === 'pendiente' && $evento->estado_dinamico === 'activo';
    }

    /**
     * El área de participación que se muestra en los reportes.
     *
     * Se accede como propiedad: $participante->programa_reporte
     *
     * Las inscripciones hechas antes de que existiera «área de
     * participación» solo tienen «carrera»; esta propiedad centraliza el
     * criterio de respaldo para no repetirlo en cada reporte y exportación.
     *
     * @return string|null
     */
    public function getProgramaReporteAttribute(): ?string
    {
        return $this->area_participacion ?? $this->carrera;
    }

    /**
     * Estado con el formato con el que se muestra en pantalla.
     *
     * Se accede como propiedad: $participante->estado_texto
     *
     * Convierte el valor técnico guardado en la base («no_asistio») en el
     * texto que lee la persona («No Asistió»).
     *
     * @return string Estado formateado.
     */
    public function getEstadoTextoAttribute(): string
    {
        return match($this->estado) {
            'pendiente' => 'Pendiente de Revisión',
            'aprobado' => 'Aprobado',
            'rechazado' => 'Rechazado',
            'inscrito' => 'Inscrito',
            'asistio' => 'Asistió',
            'no_asistio' => 'No Asistió',
            'cancelado' => 'Cancelado',
            default => $this->estado,
        };
    }

    /**
     * Clases de estilo para la etiqueta de color del estado.
     *
     * Se accede como propiedad: $participante->estado_badge_class
     *
     * @return string Clases de Tailwind para la etiqueta.
     */
    public function getEstadoBadgeClassAttribute(): string
    {
        return match($this->estado) {
            'pendiente' => 'bg-yellow-100 text-yellow-800',
            'aprobado' => 'bg-green-100 text-green-800',
            'rechazado' => 'bg-red-100 text-red-800',
            'inscrito' => 'bg-blue-100 text-blue-800',
            'asistio' => 'bg-green-100 text-green-800',
            'no_asistio' => 'bg-red-100 text-red-800',
            'cancelado' => 'bg-gray-100 text-gray-800',
            default => 'bg-gray-100 text-gray-800',
        };
    }
}
