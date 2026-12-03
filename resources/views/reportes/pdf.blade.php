@php
    use App\Support\Etiquetas;
    use Illuminate\Support\Str;

    $titulos = [
        'semilleros' => 'Semilleros de Investigación',
        'proyectos' => 'Proyectos',
        'eventos' => 'Eventos Académicos',
        'inscripciones' => 'Inscripciones a Eventos',
        'evaluaciones' => 'Evaluaciones',
        'participantes' => 'Participantes',
        'postulaciones' => 'Postulaciones a eventos',
    ];
    $tituloReporte = $titulo_reporte ?? ($titulos[$tipo_reporte] ?? Str::ucfirst($tipo_reporte));
    $totalRegistros = count($tabla['filas'] ?? []);
    $filtros_aplicados = $filtros_aplicados ?? Etiquetas::filtrosAplicados($filtros ?? []);
    $indicadores = $indicadores ?? [];

    // Clase CSS del distintivo de estado; Str::slug evita espacios y tildes
    // («En revisión» → «en-revision»), que dejaban la clase inválida.
    $claseEstado = fn ($estado) => 'estado estado-' . Str::slug((string) $estado);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de {{ $tituloReporte }}</title>
    <style>
        /*
         * Reglas de DomPDF que esta plantilla respeta a propósito (cada una
         * se comprobó renderizando el PDF; ninguna da error, sólo sale mal):
         *  - Nada de float: reduce el ancho útil de TODAS las páginas y las
         *    filas se estiran hasta ocupar una página cada una.
         *  - Nada de display:inline-block, ni anchos en <th>, ni
         *    table-layout:fixed, ni page-break-inside en <tr>: mismo efecto.
         *  - Nada de display:grid: no existe en DomPDF; se maqueta con tablas.
         *  - DejaVu Sans y no Arial: Arial cae en Helvetica, que no tiene
         *    símbolos como «→» ni «—» y los imprime como «?».
         */
        @page { margin: 30mm 12mm 18mm 12mm; }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            margin: 0;
            font-size: 9px;
            line-height: 1.35;
            color: #1f2937;
        }

        /* ---------- Encabezado y pie, repetidos en cada página ---------- */
        header {
            position: fixed;
            top: -22mm; left: 0; right: 0;
            height: 16mm;
            border-bottom: 1.5pt solid #1d4ed8;
        }
        header table { width: 100%; border-collapse: collapse; margin: 0; }
        header td { border: none; padding: 0; vertical-align: middle; background: none; }
        header .logo { width: 15mm; }
        header .logo img { width: 13mm; height: 13mm; }
        header .titulo { font-size: 15px; font-weight: bold; color: #1e3a8a; }
        header .institucion { font-size: 8px; color: #64748b; margin-top: 2px; }
        header .generado { text-align: right; font-size: 7.5px; color: #64748b; line-height: 1.5; }

        footer {
            position: fixed;
            bottom: -12mm; left: 0; right: 0;
            height: 8mm;
            border-top: 0.5pt solid #e2e8f0;
            padding-top: 3px;
            font-size: 7.5px;
            color: #94a3b8;
        }
        /* «Página N de M» la dibuja NumeracionPdf sobre el lienzo: DomPDF no
           resuelve counter(pages) desde CSS. */

        /* ---------- Bloques de resumen ---------- */
        .seccion {
            font-size: 9.5px;
            font-weight: bold;
            color: #1e3a8a;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin: 12px 0 5px 0;
        }

        table.indicadores { width: 100%; border-collapse: separate; border-spacing: 5px 0; margin: 0 -5px 4px -5px; }
        table.indicadores td {
            border: 0.5pt solid #dbeafe;
            border-top: 2pt solid #1d4ed8;
            background-color: #f8fafc;
            padding: 6px 9px;
            vertical-align: top;
        }
        table.indicadores .valor { font-size: 15px; font-weight: bold; color: #0f172a; }
        table.indicadores .etiqueta { font-size: 7.5px; color: #64748b; text-transform: uppercase; letter-spacing: 0.3px; }

        .filtros {
            background-color: #eff6ff;
            border: 0.5pt solid #bfdbfe;
            padding: 5px 9px;
            font-size: 8px;
            color: #1e3a8a;
            margin-top: 8px;
        }
        .filtros strong { color: #1e40af; }

        /* ---------- Tablas de datos ---------- */
        table.datos { width: 100%; border-collapse: collapse; }
        /* Repite la fila de encabezado cuando la tabla ocupa varias páginas. */
        table.datos thead { display: table-header-group; }
        table.datos th {
            background-color: #1e3a8a;
            color: #ffffff;
            font-weight: bold;
            font-size: 7.5px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            text-align: left;
            padding: 6px 6px;
            border: 0.5pt solid #1e3a8a;
        }
        table.datos td {
            padding: 5px 6px;
            font-size: 8px;
            border-bottom: 0.5pt solid #e2e8f0;
            vertical-align: top;
        }
        table.datos tbody tr:nth-child(even) td { background-color: #f8fafc; }
        .num { text-align: center; }
        .cons { text-align: center; color: #94a3b8; }
        .tenue { color: #94a3b8; }
        .fuerte { font-weight: bold; color: #0f172a; }
        .secundario { color: #64748b; font-size: 7px; }

        /* Distintivos de estado (sin inline-block, ver arriba). */
        .estado {
            padding: 1px 5px;
            border-radius: 6px;
            font-size: 7px;
            font-weight: bold;
            background-color: #f1f5f9;
            color: #475569;
        }
        .estado-aprobado, .estado-aceptado, .estado-activo, .estado-evaluado { background-color: #dcfce7; color: #166534; }
        .estado-rechazado { background-color: #fee2e2; color: #991b1b; }
        .estado-en-revision, .estado-pendiente { background-color: #fef3c7; color: #92400e; }
        .estado-inscrito { background-color: #dbeafe; color: #1e40af; }
        .estado-finalizado { background-color: #e0e7ff; color: #3730a3; }
        .estado-vigente, .estado-aprobo, .estado-pagado { background-color: #dcfce7; color: #166534; }
        .estado-revocado, .estado-no-aprobo { background-color: #fee2e2; color: #991b1b; }
        .estado-inactivo { background-color: #f1f5f9; color: #64748b; }

        .nota-alta { color: #166534; font-weight: bold; }
        .nota-media { color: #92400e; font-weight: bold; }
        .nota-baja { color: #991b1b; font-weight: bold; }

        .sin-datos {
            text-align: center;
            padding: 28px;
            color: #94a3b8;
            font-size: 10px;
            border: 0.5pt dashed #cbd5e1;
            margin-top: 10px;
        }

        .cierre {
            margin-top: 14px;
            padding-top: 6px;
            border-top: 0.5pt solid #e2e8f0;
            font-size: 7.5px;
            color: #64748b;
        }
    </style>
</head>
<body>
    <header>
        <table>
            <tr>
                @if(!empty($logo))
                    <td class="logo"><img src="{{ $logo }}" alt=""></td>
                @endif
                <td>
                    <div class="titulo">Reporte de {{ $tituloReporte }}</div>
                    <div class="institucion">Universidad Mariana · Sistema de Gestión de Semilleros de Investigación</div>
                </td>
                <td class="generado">
                    Generado el {{ $fecha_generacion }}<br>
                    {{ $totalRegistros }} {{ $totalRegistros === 1 ? 'registro' : 'registros' }}
                </td>
            </tr>
        </table>
    </header>

    <footer>Universidad Mariana · Sistema de Gestión de Semilleros de Investigación · Documento generado automáticamente</footer>

    {{-- Indicadores --}}
    @if(count($indicadores) > 0)
        <table class="indicadores">
            <tr>
                @foreach($indicadores as $indicador)
                    {{-- Ancho en <td> de una tabla de una sola fila: aquí sí es
                         seguro (el problema de DomPDF es con <th> en tablas largas). --}}
                    <td style="width: {{ floor(100 / count($indicadores)) }}%">
                        <div class="valor">{{ $indicador['valor'] }}</div>
                        <div class="etiqueta">{{ $indicador['etiqueta'] }}</div>
                    </td>
                @endforeach
            </tr>
        </table>
    @endif

    <div class="filtros">
        @if(count($filtros_aplicados) > 0)
            <strong>Filtros aplicados:</strong>
            @foreach($filtros_aplicados as $etiqueta => $valor)
                {{ $etiqueta }}: <strong>{{ $valor }}</strong>@if(!$loop->last) &nbsp;·&nbsp; @endif
            @endforeach
        @else
            <strong>Sin filtros:</strong> el reporte incluye todos los registros.
        @endif
    </div>

    {{-- Resumen por línea temática (sólo cuando se filtra por evento) --}}
    @if(!empty($agrupado_por_programa) && count($agrupado_por_programa) > 0)
        <div class="seccion">Resumen por programa, línea temática o área</div>
        <table class="datos">
            <thead>
                <tr>
                    <th>Línea temática / área</th>
                    <th class="num">Cantidad</th>
                    @if($tipo_reporte === 'evaluaciones')<th class="num">Nota promedio</th>@endif
                </tr>
            </thead>
            <tbody>
                @foreach($agrupado_por_programa as $grupo)
                    <tr>
                        <td>{{ $grupo['programa'] ?: 'Sin línea temática' }}</td>
                        <td class="num">{{ $grupo['cantidad'] }}</td>
                        @if($tipo_reporte === 'evaluaciones')
                            <td class="num">{{ isset($grupo['promedio_nota']) ? Etiquetas::nota($grupo['promedio_nota']) : '—' }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="seccion">Detalle</div>

    {{-- Una sola tabla para todos los reportes, con las columnas definidas en
         App\Support\Reportes\TablaReporte (las mismas de la vista previa y del
         Excel). Las columnas marcadas «pdf: false» sólo van en el Excel. --}}
    @php
        $columnasPdf = array_values(array_filter($tabla['columnas'], fn ($c) => $c['pdf']));
        $claseNota = function ($texto) {
            $nota = (float) str_replace(',', '.', (string) $texto);
            if (! is_numeric(str_replace(',', '.', (string) $texto))) return 'tenue';
            return $nota >= 80 ? 'nota-alta' : ($nota >= 60 ? 'nota-media' : 'nota-baja');
        };
    @endphp

    @if($totalRegistros === 0)
        <div class="sin-datos">No se encontraron registros con los filtros aplicados.</div>
    @else
        <table class="datos">
            <thead>
                <tr>
                    <th class="num">N.º</th>
                    @foreach($columnasPdf as $columna)
                        <th @class(['num' => in_array($columna['tipo'], ['numero', 'nota'], true)])>{{ $columna['titulo'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($tabla['filas'] as $fila)
                    <tr>
                        <td class="cons">{{ $loop->iteration }}</td>
                        @foreach($columnasPdf as $columna)
                            @php($valor = $fila[$columna['clave']] ?? '—')
                            @switch($columna['tipo'])
                                @case('principal')
                                    <td class="fuerte">{!! nl2br(e($valor)) !!}</td>
                                    @break
                                @case('estado')
                                    <td>@if($valor === '—')<span class="tenue">—</span>@else<span class="{{ $claseEstado($valor) }}">{{ $valor }}</span>@endif</td>
                                    @break
                                @case('nota')
                                    <td class="num"><span class="{{ $claseNota($valor) }}">{{ $valor }}</span></td>
                                    @break
                                @case('numero')
                                    <td class="num">{{ $valor }}</td>
                                    @break
                                @default
                                    <td>@if(in_array($valor, ['—', 'Sin asignar', 'Sin semillero', 'Sin proyecto', 'Sin entregas'], true))<span class="tenue">{{ $valor }}</span>@else{!! nl2br(e($valor)) !!}@endif</td>
                            @endswitch
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if(count($columnasPdf) < count($tabla['columnas']))
            <p class="secundario" style="margin-top: 6px;">
                El Excel de este reporte incluye además: {{ collect($tabla['columnas'])->where('pdf', false)->pluck('titulo')->implode(', ') }}.
            </p>
        @endif
    @endif

    @if($totalRegistros > 0)
        <div class="cierre">
            Total de registros: <strong>{{ $totalRegistros }}</strong>.
            La información corresponde al estado del sistema en la fecha de generación.
        </div>
    @endif
</body>
</html>
