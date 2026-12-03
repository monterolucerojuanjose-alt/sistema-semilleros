<?php

namespace App\Support\Reportes;

use App\Models\Certificate;
use App\Support\Etiquetas;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Columnas y filas de cada reporte, definidas UNA sola vez.
 *
 * La vista previa, el PDF y el Excel se arman con esta misma tabla, así que
 * los tres muestran exactamente los mismos datos y con los mismos textos.
 * (Antes cada formato tenía su propia lista de columnas y se desfasaban.)
 *
 * Cada columna: ['clave', 'titulo', 'tipo', 'pdf'].
 *   tipo: principal | texto | numero | fecha | estado | nota
 *   pdf:  false si la columna sólo va en la vista previa y el Excel (por
 *         ejemplo los correos), para que el PDF horizontal siga legible.
 */
class TablaReporte
{
    /**
     * @return array{columnas: array<int, array{clave: string, titulo: string, tipo: string, pdf: bool}>, filas: array<int, array<string, mixed>>}
     */
    public static function armar(string $tipo, iterable $registros): array
    {
        $definicion = self::definiciones()[$tipo] ?? [];
        $columnas = collect($definicion)->map(fn ($c) => [
            'clave' => $c[0], 'titulo' => $c[1], 'tipo' => $c[2] ?? 'texto', 'pdf' => $c[4] ?? true,
        ])->values()->all();

        $filas = collect($registros)->values()->map(function ($registro) use ($definicion) {
            $fila = [];
            foreach ($definicion as $c) {
                $valor = ($c[3])($registro);
                $fila[$c[0]] = $valor === null || $valor === '' ? '—' : $valor;
            }

            return $fila;
        })->all();

        return ['columnas' => $columnas, 'filas' => $filas];
    }

    /** Nombre legible de cada reporte (títulos del PDF, de la hoja de Excel…). */
    public const TITULOS = [
        'postulaciones' => 'Postulaciones a eventos',
        'certificados' => 'Certificados emitidos',
        'semilleros' => 'Semilleros de investigación',
        'proyectos' => 'Proyectos',
        'eventos' => 'Eventos académicos',
        'inscripciones' => 'Inscripciones a ponencias y pósteres',
        'evaluaciones' => 'Evaluaciones',
        'participantes' => 'Estudiantes',
    ];

    private static function fecha($valor): ?string
    {
        if ($valor instanceof CarbonInterface) {
            return $valor->format('d/m/Y');
        }

        return $valor ? \Carbon\Carbon::parse($valor)->format('d/m/Y') : null;
    }

    private static function nota($valor): ?string
    {
        return $valor === null ? null : Etiquetas::nota($valor);
    }

    private static function lista(iterable $valores, string $separador = ', '): ?string
    {
        $texto = collect($valores)->filter(fn ($v) => filled($v))->unique()->implode($separador);

        return $texto !== '' ? $texto : null;
    }

    /** Estado de una cuenta: activa, pendiente de confirmar el correo o inactiva. */
    public static function estadoCuenta($usuario): string
    {
        if (($usuario->estado ?? 'activo') === 'inactivo') {
            return 'Inactivo';
        }

        return $usuario->email_verified_at ? 'Activo' : 'Pendiente';
    }

    private static function definiciones(): array
    {
        return [
            'postulaciones' => [
                ['proyecto', 'Proyecto', 'principal', fn ($p) => $p['proyecto'] ?: 'Proyecto sin título'],
                ['evento', 'Evento', 'texto', fn ($p) => $p['evento']],
                ['semillero', 'Semillero', 'texto', fn ($p) => $p['semillero']],
                ['estudiantes', 'Estudiantes', 'texto', fn ($p) => self::lista(collect($p['integrantes'])->pluck('nombre'), "\n")],
                ['correos', 'Correos', 'texto', fn ($p) => self::lista(collect($p['integrantes'])->pluck('email'), "\n"), false],
                // Semestre que cada integrante declaró en el formato de inscripción.
                ['semestres', 'Semestre', 'texto', fn ($p) => self::lista(collect($p['integrantes'])->map(fn ($i) => ! empty($i['semestre']) ? $i['semestre'] . '.º semestre' : '—'), "\n"), false],
                ['facultad', 'Facultad', 'texto', fn ($p) => $p['facultad'], false],
                ['programa', 'Programa', 'texto', fn ($p) => $p['programa']],
                ['modalidad', 'Modalidad', 'texto', fn ($p) => $p['modalidad']],
                ['area', 'Área', 'texto', fn ($p) => $p['area'], false],
                ['estado', 'Admisión', 'estado', fn ($p) => Etiquetas::estado($p['estado'])],
                ['resolucion', 'Fecha de admisión', 'fecha', fn ($p) => $p['fecha_resolucion'], false],
                ['motivo', 'Motivo de rechazo', 'texto', fn ($p) => $p['motivo_rechazo'], false],
                ['documento', 'Documento presentado', 'texto', fn ($p) => $p['documento'], false],
                ['pago', 'Pago', 'texto', fn ($p) => $p['pago'] ?? null, false],
                ['evaluacion', 'Evaluación', 'estado', fn ($p) => Etiquetas::estado($p['estado_evaluacion'])],
                ['jurados', 'Jurados', 'texto', fn ($p) => $p['evaluadores']],
                ['nota', 'Nota (0-100)', 'nota', fn ($p) => self::nota($p['nota_final'])],
                ['envios', 'Envíos', 'numero', fn ($p) => (int) ($p['envios'] ?? 1), false],
                ['fecha', 'Primer envío', 'fecha', fn ($p) => $p['fecha']],
            ],

            'certificados' => [
                ['estudiante', 'Estudiante', 'principal', fn ($c) => $c->usuario?->name ?? 'Usuario eliminado'],
                ['correo', 'Correo', 'texto', fn ($c) => $c->usuario?->email, false],
                ['facultad', 'Facultad', 'texto', fn ($c) => $c->usuario?->facultad, false],
                ['programa', 'Programa', 'texto', fn ($c) => $c->usuario?->programa],
                ['evento', 'Evento', 'texto', fn ($c) => $c->evento?->titulo ?? 'Sin evento'],
                ['fecha_evento', 'Fecha del evento', 'fecha', fn ($c) => self::fecha($c->evento?->fecha_inicio), false],
                ['titulo', 'Certificado', 'texto', fn ($c) => $c->titulo],
                ['tipo', 'Tipo', 'texto', fn ($c) => Certificate::TIPOS[$c->tipo] ?? $c->tipo],
                ['modalidad', 'Modalidad', 'texto', fn ($c) => $c->propuesta_reporte?->modalidad ?? ($c->metadata['modalidad'] ?? null)],
                ['semillero', 'Semillero', 'texto', fn ($c) => $c->propuesta_reporte?->versionProyecto?->proyecto?->semillero?->nombre, false],
                ['nota', 'Nota (0-100)', 'nota', fn ($c) => self::nota($c->propuesta_reporte?->nota_final)],
                ['codigo', 'Código de verificación', 'texto', fn ($c) => $c->codigo],
                ['emision', 'Emisión', 'fecha', fn ($c) => self::fecha($c->fecha_emision ?? $c->created_at)],
                ['origen', 'Emitido', 'texto', fn ($c) => ($c->metadata['origen'] ?? null) === 'automatico' ? 'Automático al cerrar el evento' : ('Manual' . ($c->emisor ? ' · ' . $c->emisor->name : '')), false],
                ['estado', 'Estado', 'estado', fn ($c) => Certificate::ESTADOS[$c->estado] ?? Etiquetas::estado($c->estado)],
            ],

            'semilleros' => [
                ['semillero', 'Semillero', 'principal', fn ($s) => $s->nombre],
                ['facultad', 'Facultad', 'texto', fn ($s) => $s->facultad, false],
                ['programa', 'Programa', 'texto', fn ($s) => $s->programa],
                ['linea', 'Línea temática', 'texto', fn ($s) => $s->linea_tematica],
                // El responsable del semillero es su coordinador (tutor_id); el
                // estado ya no se gestiona: todos los semilleros están activos.
                ['tutor', 'Coordinador responsable', 'texto', fn ($s) => $s->tutor?->name ?? 'Sin asignar'],
                ['correo_tutor', 'Correo del coordinador', 'texto', fn ($s) => $s->tutor?->email, false],
                ['integrantes', 'Estudiantes', 'numero', fn ($s) => (int) $s->miembros_aprobados_count],
                ['solicitudes', 'Solicitudes pendientes', 'numero', fn ($s) => (int) $s->solicitudes_pendientes_count, false],
                ['proyectos', 'Proyectos', 'numero', fn ($s) => (int) $s->proyectos_count],
                ['postulaciones', 'Propuestas a eventos', 'numero', fn ($s) => (int) ($s->postulaciones_reporte ?? 0)],
                ['certificados', 'Certificados', 'numero', fn ($s) => (int) ($s->certificados_reporte ?? 0)],
                ['creacion', 'Creación', 'fecha', fn ($s) => self::fecha($s->created_at)],
            ],

            'proyectos' => [
                ['codigo', 'Código', 'texto', fn ($p) => $p->codigo],
                ['titulo', 'Título', 'principal', fn ($p) => $p->titulo],
                ['autor', 'Autor', 'texto', fn ($p) => $p->autor?->name ?? 'Sin autor'],
                ['coautores', 'Coautores', 'texto', fn ($p) => self::lista($p->coautores->pluck('name'))],
                ['semillero', 'Semillero', 'texto', fn ($p) => $p->semillero?->nombre ?? 'Sin semillero'],
                ['programa', 'Programa', 'texto', fn ($p) => $p->semillero?->programa, false],
                ['tutor', 'Coordinador responsable', 'texto', fn ($p) => $p->semillero?->tutor?->name, false],
                ['estado', 'Estado', 'estado', fn ($p) => Etiquetas::estado($p->estado)],
                ['entregas', 'Entregas', 'numero', fn ($p) => (int) $p->versiones_count],
                ['ultima_entrega', 'Última entrega', 'texto', fn ($p) => $p->ultimaVersion
                    ? self::fecha($p->ultimaVersion->created_at)
                    : 'Sin entregas'],
                ['postulaciones', 'Propuestas a eventos', 'numero', fn ($p) => (int) ($p->postulaciones_reporte ?? 0)],
                ['creacion', 'Creación', 'fecha', fn ($p) => self::fecha($p->created_at)],
            ],

            'eventos' => [
                ['evento', 'Evento', 'principal', fn ($e) => $e->titulo],
                ['inicio', 'Inicio', 'fecha', fn ($e) => self::fecha($e->fecha_inicio)],
                ['fin', 'Fin', 'fecha', fn ($e) => self::fecha($e->fecha_fin)],
                ['ubicacion', 'Ubicación', 'texto', fn ($e) => $e->ubicacion ?: 'No especificada'],
                ['estado', 'Estado', 'estado', fn ($e) => Etiquetas::estado($e->estado_dinamico)],
                ['recibidas', 'Propuestas', 'numero', fn ($e) => (int) $e->participantes_count],
                ['admitidas', 'Admitidas', 'numero', fn ($e) => (int) $e->propuestas_admitidas_count],
                ['rechazadas', 'Rechazadas', 'numero', fn ($e) => (int) $e->propuestas_rechazadas_count],
                ['pendientes', 'Pendientes', 'numero', fn ($e) => (int) $e->propuestas_pendientes_count],
                ['evaluadas', 'Evaluadas', 'numero', fn ($e) => (int) $e->propuestas_evaluadas_count],
                ['promedio', 'Nota promedio', 'nota', fn ($e) => self::nota($e->promedio_reporte)],
                ['aprobatoria', 'Nota mínima', 'nota', fn ($e) => self::nota($e->nota_aprobatoria), false],
                ['certificados', 'Certificados', 'numero', fn ($e) => (int) ($e->certificados_reporte ?? 0)],
                ['facultades', 'Facultades', 'texto', fn ($e) => $e->facultades_reporte, false],
                ['tarifas', 'Modalidades y precios', 'texto', fn ($e) => implode("\n", $e->tarifas_reporte ?? []), false],
                ['rubricas', 'Rúbricas', 'texto', fn ($e) => $e->rubricas_reporte ?: 'Sin rúbrica propia', false],
            ],

            'inscripciones' => [
                ['codigo', 'Código', 'texto', fn ($i) => $i->codigo_inscripcion],
                ['proyecto', 'Proyecto', 'principal', fn ($i) => $i->proyecto?->titulo ?? 'Proyecto eliminado'],
                ['autor', 'Autor', 'texto', fn ($i) => $i->proyecto?->autor?->name ?? 'Sin autor'],
                ['semillero', 'Semillero', 'texto', fn ($i) => $i->proyecto?->semillero?->nombre ?? 'Sin semillero'],
                ['evento', 'Evento', 'texto', fn ($i) => $i->evento?->titulo ?? 'Sin evento'],
                ['tipo', 'Tipo', 'texto', fn ($i) => Etiquetas::tipoInscripcion($i->tipo)],
                ['estado', 'Estado', 'estado', fn ($i) => Etiquetas::estado($i->estado)],
                ['observaciones', 'Observaciones', 'texto', fn ($i) => $i->observaciones, false],
                ['fecha', 'Inscripción', 'fecha', fn ($i) => self::fecha($i->created_at)],
            ],

            'evaluaciones' => [
                ['proyecto', 'Proyecto', 'principal', fn ($e) => $e['proyecto']],
                ['autor', 'Autor', 'texto', fn ($e) => $e['autor']],
                ['semillero', 'Semillero', 'texto', fn ($e) => $e['semillero']],
                ['programa', 'Programa', 'texto', fn ($e) => $e['programa'], false],
                ['evento', 'Evento / rúbrica', 'texto', fn ($e) => $e['origen']],
                ['modalidad', 'Modalidad', 'texto', fn ($e) => $e['modalidad']],
                ['jurado', 'Jurados', 'texto', fn ($e) => $e['jurado']],
                ['nota', 'Nota (0-100)', 'nota', fn ($e) => self::nota($e['nota_final'])],
                ['resultado', 'Resultado', 'estado', fn ($e) => $e['resultado'] ?? null],
                ['observaciones', 'Análisis del jurado', 'texto', fn ($e) => $e['observaciones'], false],
                ['fecha', 'Fecha', 'fecha', fn ($e) => self::fecha($e['fecha'])],
            ],

            'participantes' => [
                ['nombre', 'Estudiante', 'principal', fn ($u) => $u->name],
                ['correo', 'Correo', 'texto', fn ($u) => $u->email],
                ['facultad', 'Facultad', 'texto', fn ($u) => $u->facultad, false],
                ['programa', 'Programa', 'texto', fn ($u) => $u->programa],
                ['cuenta', 'Cuenta', 'estado', fn ($u) => self::estadoCuenta($u)],
                ['semillero', 'Semillero', 'texto', fn ($u) => self::lista($u->semillerosAprobados->pluck('nombre')) ?? 'Sin semillero'],
                ['tutor', 'Coordinador responsable', 'texto', fn ($u) => self::lista($u->semillerosAprobados->map(fn ($s) => $s->tutor?->name)), false],
                ['proyecto', 'Proyecto', 'texto', fn ($u) => self::lista($u->proyectos_reporte ?? []) ?? 'Sin proyecto'],
                ['propuestas', 'Propuestas a eventos', 'numero', fn ($u) => (int) ($u->propuestas_reporte ?? 0)],
                ['promedio', 'Nota promedio', 'nota', fn ($u) => self::nota($u->promedio_reporte ?? null)],
                ['certificados', 'Certificados', 'numero', fn ($u) => (int) ($u->certificados_reporte ?? 0)],
                ['registro', 'Registro', 'fecha', fn ($u) => self::fecha($u->created_at)],
            ],
        ];
    }
}
