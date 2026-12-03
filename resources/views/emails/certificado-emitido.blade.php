{{-- Correo: certificado emitido (PDF adjunto). Usa la plantilla institucional
     con el logo de la Universidad Mariana (resources/views/vendor/mail/html/). --}}
<x-mail::message>
# ¡Tu certificado está listo!

Hola, **{{ $certificado->usuario->name ?? 'estudiante' }}**:

La Universidad Mariana te ha emitido un certificado de **{{ \App\Models\Certificate::TIPOS[$certificado->tipo] ?? 'participación' }}**@if($certificado->evento) por el evento **«{{ $certificado->evento->titulo }}»**@endif.

<x-mail::panel>
**Concepto:** {{ $certificado->titulo }}<br>
**Código de verificación:** {{ $certificado->codigo }}<br>
**Fecha de emisión:** {{ $certificado->fecha_emision?->locale('es')->translatedFormat('j \d\e F \d\e Y') }}
</x-mail::panel>

Encontrarás el certificado en PDF adjunto a este correo. También puedes descargarlo cuando quieras desde **Mis certificados**.

<x-mail::button :url="url('/mis-certificados')">
Ver mis certificados
</x-mail::button>

Cualquier persona puede comprobar que es auténtico escaneando el código QR del certificado o en: {{ $urlVerificacion }}

Un saludo,<br>
**Sistema de Semilleros de Investigación**<br>
Universidad Mariana
</x-mail::message>
