{{-- Correo: confirmación de inscripción de un proyecto al encuentro.
     Usa la plantilla institucional (logo de la Universidad Mariana); ver
     resources/views/vendor/mail/html/. Corrección 2 de los jurados. --}}
<x-mail::message>
# Inscripción confirmada

Estimado/a **{{ $inscripcion->proyecto->autor->name }}**:

Su inscripción al **Encuentro Institucional de Semilleros de Investigación** quedó registrada correctamente.

<x-mail::panel>
**Código de inscripción:** {{ $inscripcion->codigo_inscripcion }}<br>
**Proyecto:** {{ $inscripcion->proyecto->titulo }}<br>
**Semillero:** {{ $inscripcion->proyecto->semillero->nombre }}<br>
**Tipo:** {{ $inscripcion->tipo === 'ponencia' ? 'Ponencia' : 'Póster' }}<br>
**Estado:** {{ $inscripcion->estado }}<br>
**Fecha:** {{ $fecha }}
</x-mail::panel>

**Próximos pasos**

- El comité evaluador revisará su inscripción.
- Recibirá un correo cuando cambie el estado.
- Si es aceptada, recibirá la información de la presentación.

Guarde su código de inscripción; también puede descargar el comprobante desde el sistema.

<x-mail::button :url="url('/mis-inscripciones')">
Ver mis inscripciones
</x-mail::button>

Un saludo,<br>
**Sistema de Semilleros de Investigación**<br>
Universidad Mariana
</x-mail::message>
