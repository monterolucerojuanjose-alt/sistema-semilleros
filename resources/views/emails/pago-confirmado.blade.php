{{-- Correo: pago de inscripción confirmado por la pasarela (o por la coordinación). --}}
<x-mail::message>
# Pago confirmado

Hola, **{{ $participante->usuario->name ?? 'estudiante' }}**:

Recibimos tu pago y tu inscripción al evento **«{{ $evento->titulo }}»** quedó confirmada.

<x-mail::panel>
**Proyecto:** {{ $participante->titulo_proyecto }}<br>
**Modalidad:** {{ $participante->modalidad }}<br>
**Valor pagado:** ${{ number_format((float) $pago->monto, 0, ',', '.') }} {{ $pago->moneda }}<br>
**Referencia:** {{ $pago->referencia }}<br>
**Fecha:** {{ $pago->pagado_en?->locale('es')->translatedFormat('j \d\e F \d\e Y, g:i a') }}
</x-mail::panel>

Recuerda que tu propuesta sigue su revisión académica: te avisaremos cuando la coordinación la apruebe.

<x-mail::button :url="url('/mis-inscripciones')">
Ver mis inscripciones
</x-mail::button>

Un saludo,<br>
**Sistema de Semilleros de Investigación**<br>
Universidad Mariana
</x-mail::message>
