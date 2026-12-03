<x-mail::layout>
{{-- Encabezado: logo de la Universidad Mariana + nombre del sistema --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
Sistema de Semilleros de Investigación
</x-mail::header>
</x-slot:header>

{{-- Cuerpo --}}
{!! $slot !!}

{{-- Subcopia («si el botón no funciona…») --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Pie: sello de acreditación y datos de la universidad --}}
<x-slot:footer>
<x-mail::footer>
© {{ date('Y') }} Universidad Mariana. {{ __('All rights reserved.') }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
