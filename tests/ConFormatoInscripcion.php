<?php

namespace Tests;

use App\Models\VersionProyecto;
use App\Support\FormatosInscripcion;

/**
 * Agrega a los datos de una postulación el formato oficial de inscripción
 * de su modalidad, diligenciado con datos válidos y el equipo real del
 * proyecto. Si la modalidad no tiene formato (una personalizada del evento),
 * devuelve los datos tal cual.
 */
trait ConFormatoInscripcion
{
    protected function conFormato(array $datos, bool $artes = false): array
    {
        $modalidad = $datos['modalidad'] ?? null;
        $formato = FormatosInscripcion::paraModalidad($modalidad, $artes);
        $version = isset($datos['version_proyecto_id']) ? VersionProyecto::with('proyecto')->find($datos['version_proyecto_id']) : null;
        if (! $formato || ! $version?->proyecto || isset($datos['formato'])) {
            return $datos;
        }

        $equipo = $version->proyecto->participantesParaEvento();

        return $datos + ['formato' => [
            'artes' => $artes,
            'generales' => [
                'pais' => 'Colombia', 'nodo' => 'Nariño', 'institucion' => 'Universidad Mariana',
                'subarea' => $artes ? FormatosInscripcion::SUBAREAS_ARTES[0] : '',
            ],
            'integrantes' => collect($equipo)->values()->map(fn ($i, $n) => [
                'email' => $i['email'],
                'nivel_formacion' => 'Profesional (pregrado)',
                'semestre' => 6,
                'identificacion' => (string) (1085000000 + $n),
                'telefono' => '300555' . str_pad((string) $n, 4, '0', STR_PAD_LEFT),
                'ponente' => $n < 2,
            ])->all(),
            'contenido' => collect(FormatosInscripcion::camposPara($formato, $modalidad))
                ->mapWithKeys(fn ($c) => [$c['clave'] => $c['tipo'] === 'texto' ? 'Nombre de prueba' : "Respuesta de prueba para «{$c['etiqueta']}» con el detalle suficiente."])
                ->all(),
            'consentimiento' => true,
        ]];
    }
}
