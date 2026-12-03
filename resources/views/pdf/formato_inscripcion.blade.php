@php
    $g = $formato['generales'] ?? [];
    $integrantes = collect($formato['integrantes'] ?? []);
    $ponentes = $integrantes->where('ponente', true);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $formato['titulo'] ?? 'Formato de inscripción' }}</title>
    <style>
        /* DejaVu Sans: tiene tildes, «ñ» y «–». Sin floats ni grid (DomPDF). */
        @page { margin: 18mm 16mm 16mm 16mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; line-height: 1.45; color: #111827; margin: 0; }
        .encabezado { width: 100%; border-collapse: collapse; border-bottom: 1.5pt solid #1d4ed8; margin-bottom: 8px; }
        .encabezado td { border: none; padding: 0 0 6px 0; vertical-align: middle; }
        .encabezado img { width: 14mm; height: 14mm; }
        .titulo { font-size: 13px; font-weight: bold; color: #1e3a8a; }
        .sub { font-size: 8px; color: #64748b; }
        .consentimiento { font-size: 7.5px; color: #374151; text-align: justify; border: 0.5pt solid #cbd5e1; padding: 6px 8px; margin: 8px 0 10px 0; background: #f8fafc; }
        table.formato { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.formato th { background: #1e3a8a; color: #fff; font-size: 9px; text-align: left; padding: 5px 7px; border: 0.5pt solid #1e3a8a; }
        table.formato td { border: 0.5pt solid #94a3b8; padding: 5px 7px; vertical-align: top; }
        table.formato td.etiqueta { width: 34%; font-weight: bold; background: #f1f5f9; }
        .item-titulo { font-weight: bold; color: #1e3a8a; }
        .texto { text-align: left; }
        .pie { margin-top: 8px; font-size: 7.5px; color: #64748b; }
    </style>
</head>
<body>
    <table class="encabezado">
        <tr>
            @if($logo)<td style="width: 17mm"><img src="{{ $logo }}" alt=""></td>@endif
            <td>
                <div class="titulo">{{ $formato['titulo'] ?? 'Formato de inscripción' }}</div>
                <div class="sub">Universidad Mariana · Sistema de Gestión de Semilleros de Investigación · Formato oficial {{ $formato['version'] ?? '' }}</div>
            </td>
        </tr>
    </table>

    <div class="consentimiento">
        <strong>CONSENTIMIENTO EXPRESO.</strong> {{ \App\Support\FormatosInscripcion::CONSENTIMIENTO }}
        @if(!empty($formato['consentimiento']['fecha']))
            <br><strong>Aceptado el {{ \Carbon\Carbon::parse($formato['consentimiento']['fecha'])->timezone(config('app.timezone'))->format('d/m/Y \a \l\a\s H:i') }}.</strong>
        @endif
    </div>

    <table class="formato">
        <tr><th colspan="2">INFORMACIÓN GENERAL</th></tr>
        <tr><td class="etiqueta">Evento al que se inscribe</td><td>{{ $propuesta->evento?->titulo }}</td></tr>
        <tr><td class="etiqueta">País</td><td>{{ $g['pais'] ?? '' }}</td></tr>
        <tr><td class="etiqueta">Nodo</td><td>{{ $g['nodo'] ?? '' }}</td></tr>
        <tr><td class="etiqueta">Institución</td><td>{{ $g['institucion'] ?? '' }}</td></tr>
        <tr><td class="etiqueta">Nombre del semillero</td><td>{{ $semillero ?? '—' }}</td></tr>
        @if(!empty($g['semestre']))
            {{-- Formatos anteriores: nivel y semestre comunes a todo el equipo. --}}
            <tr><td class="etiqueta">Nivel de formación</td><td>{{ $g['nivel_formacion'] ?? '' }}</td></tr>
            <tr><td class="etiqueta">Programa académico y semestre</td><td>{{ $programa ?? '—' }} · {{ $g['semestre'] }}</td></tr>
        @else
            <tr><td class="etiqueta">Nivel de formación</td><td>
                @foreach($integrantes as $i){{ $i['nombre'] }}: {{ $i['nivel_formacion'] ?? '—' }}@if(!$loop->last)<br>@endif @endforeach
            </td></tr>
            <tr><td class="etiqueta">Programa académico y semestre</td><td>
                @foreach($integrantes as $i){{ $i['nombre'] }}: {{ $i['programa'] ?? '—' }} · {{ !empty($i['semestre']) ? $i['semestre'] . '.º semestre' : '—' }}@if(!$loop->last)<br>@endif @endforeach
            </td></tr>
        @endif
        <tr><td class="etiqueta">Título del proyecto</td><td>{{ $propuesta->titulo_proyecto }}</td></tr>
        <tr><td class="etiqueta">Autor(es) e identificación</td><td>
            @foreach($integrantes as $i){{ $i['nombre'] }} — {{ $i['identificacion'] }}@if(!$loop->last)<br>@endif @endforeach
        </td></tr>
        <tr><td class="etiqueta">Ponentes (máximo 2)</td><td>{{ $ponentes->pluck('nombre')->implode(', ') }}</td></tr>
        <tr><td class="etiqueta">Identificación (sin puntos)</td><td>{{ $ponentes->pluck('identificacion')->implode(', ') }}</td></tr>
        <tr><td class="etiqueta">E-mail de contacto</td><td>{{ $integrantes->pluck('email')->implode(', ') }}</td></tr>
        <tr><td class="etiqueta">Teléfonos de contacto</td><td>{{ $integrantes->pluck('telefono')->implode(', ') }}</td></tr>
        @if(!empty($formato['categoria']))
            <tr><td class="etiqueta">Categoría</td><td>{{ $formato['categoria'] }}</td></tr>
        @endif
        @if(!empty($g['subarea']))
            <tr><td class="etiqueta">Subárea de artes</td><td>{{ $g['subarea'] }}</td></tr>
        @else
            <tr><td class="etiqueta">Área de la investigación</td><td>{{ $propuesta->area_participacion }}</td></tr>
        @endif
        <tr><td class="etiqueta">Modalidad de participación</td><td>{{ $propuesta->modalidad }}</td></tr>
    </table>

    <table class="formato">
        <tr><th>{{ mb_strtoupper($formato['seccion'] ?? 'Contenido') }}</th></tr>
        @php($conTitulo = in_array($formato['formato'] ?? '', ['investigacion', 'innovacion', 'artes'], true))
        @if($conTitulo)
            <tr><td><span class="item-titulo">1. TÍTULO.</span> {{ $propuesta->titulo_proyecto }}</td></tr>
        @endif
        @foreach(($formato['contenido'] ?? []) as $campo)
            <tr><td>
                <div class="item-titulo">{{ $loop->iteration + ($conTitulo ? 1 : 0) }}. {{ mb_strtoupper($campo['etiqueta']) }}.</div>
                <div class="texto">{!! nl2br(e($campo['texto'])) !!}</div>
            </td></tr>
        @endforeach
    </table>

    <div class="pie">
        Documento generado por el Sistema de Gestión de Semilleros de Investigación de la Universidad Mariana a partir de la inscripción
        enviada el {{ $propuesta->updated_at?->format('d/m/Y') }}. Corresponde al formato «{{ $formato['documento'] ?? '' }}».
    </div>
</body>
</html>
