<?php

namespace Tests\Support;

use App\Models\Proyecto;
use App\Models\Semillero;
use App\Models\User;
use App\Models\VersionProyecto;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ProyectoParaPostulacion
{
    public static function crear(User $estudiante, User $tutor): Proyecto
    {
        $semillero = Semillero::create([
            'nombre' => 'Semillero de postulaciones',
            'descripcion' => 'Grupo de investigación para la prueba.',
            'linea_tematica' => 'Investigación',
            'tutor_id' => $tutor->id,
            'facultad' => $tutor->facultad,
            'estado' => 'activo',
        ]);
        $semillero->usuarios()->attach($estudiante->id, [
            'rol_en_semillero' => 'estudiante',
            'estado_solicitud' => 'aprobado',
            'fecha' => now(),
        ]);

        return Proyecto::crearConCodigo([
            'semillero_id' => $semillero->id,
            'autor_id' => $estudiante->id,
            'titulo' => 'Proyecto de investigación',
            'resumen' => 'Propuesta de investigación del estudiante para postular a un evento.',
            'estado' => 'Inscrito',
        ]);
    }

    public static function versionAprobada(Proyecto $proyecto, User $tutor, string $nombre = 'propuesta.pdf'): VersionProyecto
    {
        $archivo = "proyectos/{$proyecto->id}/" . Str::uuid() . '/' . $nombre;
        Storage::put($archivo, "%PDF-1.4\nDocumento de prueba: {$nombre}");

        $version = $proyecto->versiones()->create(['archivo' => $archivo, 'creado_por' => $proyecto->autor_id]);
        $version->forceFill([
            'estado_revision' => VersionProyecto::APROBADA_PARA_EVENTOS,
            'revisado_por' => $tutor->id,
            'revisado_en' => now(),
        ])->save();

        return $version;
    }
}
