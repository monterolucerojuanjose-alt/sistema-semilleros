<?php

namespace App\Observers;

use App\Models\Certificate;
use App\Models\Evento;
use App\Models\EventoParticipante;
use App\Models\Proyecto;
use App\Models\User;
use App\Models\VersionProyecto;
use App\Services\Alertas;

/**
 * Genera las alertas automáticas a partir de lo que pasa en el sistema.
 * Cada caso dice QUIÉN se entera, POR QUÉ y A DÓNDE lo lleva la alerta:
 *
 *  Proyecto creado ............ tutor del semillero → ver el proyecto
 *  Nueva entrega (versión) .... tutor del semillero → consultar la entrega
 *  Evento publicado ........... estudiantes de las facultades admitidas → ver el evento
 *  Propuesta enviada .......... coordinadores de la facultad → revisarla
 *  Propuesta aprobada/rechazada equipo de la propuesta → Mis inscripciones
 *  Propuesta calificada ....... equipo (aprobó / no aprobó según el evento) → Mis notas
 *  Certificado emitido/revocado la persona → Mis certificados
 *  Cuenta activada/desactivada  la persona
 *
 * Funciona igual con o sin sesión (por ejemplo, cuando el programador de
 * tareas emite certificados). Nunca avisa a quien hizo la acción.
 */
class AlertasObserver
{
    public function created($modelo): void
    {
        match (true) {
            $modelo instanceof Proyecto => $this->proyectoCreado($modelo),
            $modelo instanceof VersionProyecto => $this->entregaNueva($modelo),
            $modelo instanceof Evento => $this->eventoPublicado($modelo),
            $modelo instanceof EventoParticipante => $this->propuestaEnviada($modelo),
            $modelo instanceof Certificate => $this->certificadoEmitido($modelo),
            default => null,
        };
    }

    public function updated($modelo): void
    {
        match (true) {
            $modelo instanceof EventoParticipante => $this->propuestaActualizada($modelo),
            $modelo instanceof Certificate => $this->certificadoActualizado($modelo),
            $modelo instanceof User => $this->cuentaActualizada($modelo),
            default => null,
        };
    }

    private function proyectoCreado(Proyecto $proyecto): void
    {
        $proyecto->loadMissing('semillero:id,nombre,tutor_id', 'autor:id,name');
        if (! $proyecto->semillero?->tutor_id) {
            return;
        }

        Alertas::enviar(
            $proyecto->semillero->tutor_id,
            'Nuevo proyecto en tu semillero',
            ($proyecto->autor?->name ?? 'Un estudiante') . " registró «{$proyecto->titulo}» en {$proyecto->semillero->nombre}.",
            'info',
            Alertas::ruta('mis-semilleros.show', $proyecto->semillero_id),
            ['proyecto_id' => $proyecto->id],
        );
    }

    private function entregaNueva(VersionProyecto $version): void
    {
        $proyecto = $version->proyecto()->with('semillero:id,tutor_id')->first();
        if (! $proyecto?->semillero?->tutor_id) {
            return;
        }

        Alertas::enviar(
            $proyecto->semillero->tutor_id,
            'Nueva entrega en tu semillero',
            "Llegó una nueva versión de «{$proyecto->titulo}».",
            'alerta',
            Alertas::ruta('mis-semilleros.show', $proyecto->semillero_id),
            ['proyecto_id' => $proyecto->id],
        );
    }

    private function eventoPublicado(Evento $evento): void
    {
        if ($evento->estado !== 'activo') {
            return;
        }

        $estudiantes = User::whereHas('roles', fn ($r) => $r->where('name', 'Estudiante'))->where('estado', 'activo')
            ->when($evento->facultades_permitidas, fn ($q) => $q->whereIn('facultad', $evento->facultades_permitidas))
            ->pluck('id');

        Alertas::enviar(
            $estudiantes,
            'Nuevo evento disponible',
            "Se abrió «{$evento->titulo}» (" . $evento->fecha_inicio?->translatedFormat('j \d\e F') . '). Si tu proyecto tiene una entrega, ya puedes postularlo.',
            'info',
            Alertas::ruta('eventos.show', $evento->id),
            ['evento_id' => $evento->id],
        );
    }

    private function propuestaEnviada(EventoParticipante $propuesta): void
    {
        $propuesta->loadMissing('evento:id,titulo', 'usuario:id,name,facultad,programa');

        Alertas::enviar(
            Alertas::coordinadoresDePropuesta($propuesta),
            'Nueva propuesta por revisar',
            ($propuesta->usuario?->name ?? 'Un estudiante') . " envió «{$propuesta->titulo_proyecto}» a «{$propuesta->evento?->titulo}».",
            'alerta',
            Alertas::ruta('propuestas.ver', $propuesta->id),
            ['evento_participante_id' => $propuesta->id, 'evento_id' => $propuesta->evento_id],
        );
    }

    private function propuestaActualizada(EventoParticipante $propuesta): void
    {
        $propuesta->loadMissing('evento:id,titulo,nota_aprobatoria');
        $proyecto = $propuesta->titulo_proyecto ?: 'tu propuesta';
        $evento = $propuesta->evento?->titulo;
        $datos = ['evento_participante_id' => $propuesta->id, 'evento_id' => $propuesta->evento_id];

        if ($propuesta->wasChanged('estado_evaluacion') && $propuesta->estado_evaluacion === 'evaluado') {
            // Se consulta aparte: el evento pudo quedar cargado antes sin esta columna.
            $minimo = (float) (Evento::whereKey($propuesta->evento_id)->value('nota_aprobatoria') ?? 60);
            $nota = $propuesta->nota_final !== null ? (float) $propuesta->nota_final : null;
            $aprobo = $nota !== null && $nota >= $minimo;

            Alertas::enviar(
                Alertas::equipo($propuesta),
                'Ya calificaron tu proyecto',
                "El jurado evaluó «{$proyecto}»."
                    . ($nota !== null ? ' Nota: ' . number_format($nota, 2) . ' / 100 (mínimo para aprobar: ' . rtrim(rtrim(number_format($minimo, 2), '0'), '.') . ').' : '')
                    . ($aprobo ? ' ¡Aprobaste! Recibirás tu certificado al terminar el evento.' : ' Revisa las observaciones en Mis notas.'),
                $aprobo ? 'exito' : 'alerta',
                Alertas::ruta('mis-notas'),
                $datos,
            );

            return;
        }

        if (! $propuesta->wasChanged('estado')) {
            return;
        }

        if ($propuesta->estado === 'aprobado') {
            $detalles = array_filter([
                $evento ? "Evento: {$evento}" : null,
                $propuesta->aula ? "Aula: {$propuesta->aula}" : null,
                $propuesta->horario ? "Horario: {$propuesta->horario}" : null,
            ]);
            Alertas::enviar(
                Alertas::equipo($propuesta),
                'Tu propuesta fue aprobada',
                "«{$proyecto}» fue aceptada para presentarse." . ($detalles ? ' ' . implode(' · ', $detalles) . '.' : '')
                    . ($propuesta->estado_pago === 'pendiente' ? ' Recuerda completar el pago de la inscripción.' : ''),
                'exito',
                Alertas::ruta('mis-inscripciones'),
                $datos,
            );
        } elseif ($propuesta->estado === 'rechazado') {
            $porPlazo = $propuesta->rechazo_por_plazo;
            Alertas::enviar(
                Alertas::equipo($propuesta),
                $porPlazo ? 'Propuesta rechazada por límite de tiempo' : 'Tu propuesta no fue aceptada',
                "«{$proyecto}» no fue aceptada" . ($evento ? " en «{$evento}»" : '') . '.'
                    . ($propuesta->motivo_rechazo ? ' Motivo: ' . rtrim($propuesta->motivo_rechazo, '.') . '.' : '')
                    . ($porPlazo ? '' : ' Puedes corregirla y volver a enviarla.'),
                'error',
                Alertas::ruta('mis-inscripciones'),
                $datos,
                automatico: $porPlazo,
            );
        }
    }

    private function certificadoEmitido(Certificate $certificado): void
    {
        $certificado->loadMissing('evento:id,titulo');
        Alertas::enviar(
            $certificado->user_id,
            'Tu certificado está listo',
            'Ya puedes descargar tu certificado' . ($certificado->evento ? " de «{$certificado->evento->titulo}»" : '') . '. También te lo enviamos por correo.',
            'exito',
            Alertas::ruta('mis-certificados'),
            ['certificado_id' => $certificado->id],
        );
    }

    private function certificadoActualizado(Certificate $certificado): void
    {
        if (! $certificado->wasChanged('estado')) {
            return;
        }

        $revocado = $certificado->estado === 'revocado';
        Alertas::enviar(
            $certificado->user_id,
            $revocado ? 'Un certificado fue anulado' : 'Tu certificado volvió a estar vigente',
            $revocado
                ? "El certificado «{$certificado->titulo}» fue anulado y ya no es válido. Consulta a la coordinación si tienes dudas."
                : "El certificado «{$certificado->titulo}» está vigente de nuevo.",
            $revocado ? 'error' : 'info',
            Alertas::ruta('mis-certificados'),
            ['certificado_id' => $certificado->id],
        );
    }

    private function cuentaActualizada(User $usuario): void
    {
        if (! $usuario->wasChanged('estado')) {
            return;
        }

        Alertas::enviar(
            $usuario->id,
            $usuario->estado === 'activo' ? 'Tu cuenta fue activada' : 'Tu cuenta fue desactivada',
            $usuario->estado === 'activo'
                ? 'Ya puedes usar todas las funciones del sistema.'
                : 'No podrás iniciar sesión mientras esté desactivada. Consulta al administrador.',
            $usuario->estado === 'activo' ? 'exito' : 'alerta',
        );
    }
}
