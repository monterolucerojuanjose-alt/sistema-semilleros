{{-- Correo: cambio de estado de una inscripción. Plantilla institucional
     (corrección 2 de los jurados). --}}
<x-mail::message>
@if($inscripcion->estado === 'Aceptado')
# Inscripción aceptada
@elseif($inscripcion->estado === 'Rechazado')
# Inscripción no aceptada
@else
# Su inscripción cambió de estado
@endif

Estimado/a **{{ $inscripcion->proyecto->autor->name }}**:

Le informamos que el estado de su inscripción al **Encuentro Institucional de Semilleros de Investigación** fue actualizado.

<x-mail::panel>
**Código:** {{ $inscripcion->codigo_inscripcion }}<br>
**Proyecto:** {{ $inscripcion->proyecto->titulo }}<br>
**Tipo:** {{ $inscripcion->tipo === 'ponencia' ? 'Ponencia' : 'Póster' }}<br>
**Estado anterior:** {{ $estadoAnterior }}<br>
**Estado actual:** {{ $inscripcion->estado }}<br>
**Fecha de actualización:** {{ $fecha }}
</x-mail::panel>

@if($inscripcion->estado === 'Aceptado')
**¡Felicitaciones!** Su proyecto participará en el encuentro. Pronto recibirá la fecha, la hora y los detalles de la presentación, y después podrá descargar su certificado de participación.
@elseif($inscripcion->estado === 'Rechazado')
El comité evaluador no aceptó la inscripción en esta ocasión. No se desanime: puede mejorar su propuesta y participar en futuros eventos.
@endif

@if($inscripcion->observaciones)
**Observaciones del comité evaluador**

{{ $inscripcion->observaciones }}
@endif

<x-mail::button :url="url('/mis-inscripciones')">
Ver mis inscripciones
</x-mail::button>

Un saludo,<br>
**Sistema de Semilleros de Investigación**<br>
Universidad Mariana
</x-mail::message>
