<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * Excel de cualquier reporte, armado con la misma tabla que el PDF y la
 * vista previa (App\Support\Reportes\TablaReporte). Reemplaza a las siete
 * exportaciones que había, una por reporte, que repetían columnas y textos.
 *
 * Las cifras y las notas se escriben como números (se pueden sumar,
 * promediar y ordenar en Excel); el resto, como texto.
 */
class TablaExport extends ReporteExport implements WithColumnFormatting
{
    /**
     * @param  array{columnas: array, filas: array}  $tabla
     */
    public function __construct(
        private array $tabla,
        private string $titulo,
        array $filtros = [],
    ) {
        parent::__construct(collect($tabla['filas']), $filtros);
    }

    public function headings(): array
    {
        return ['N.º', ...array_column($this->tabla['columnas'], 'titulo')];
    }

    public function map($fila): array
    {
        $celdas = [$this->siguienteNumero()];
        foreach ($this->tabla['columnas'] as $columna) {
            $valor = $fila[$columna['clave']] ?? '—';
            $numero = str_replace(',', '.', (string) $valor);
            $celdas[] = match (true) {
                $columna['tipo'] === 'numero' && is_numeric($valor) => (int) $valor,
                $columna['tipo'] === 'nota' && is_numeric($numero) => (float) $numero,
                default => (string) $valor,
            };
        }

        return $celdas;
    }

    /** Las notas con dos decimales; la coma o el punto los pone Excel según el equipo. */
    public function columnFormats(): array
    {
        $formatos = [];
        foreach ($this->tabla['columnas'] as $i => $columna) {
            if ($columna['tipo'] === 'nota') {
                $formatos[Coordinate::stringFromColumnIndex($i + 2)] = '0.00';
            }
        }

        return $formatos;
    }

    public function title(): string
    {
        // Excel no admite más de 31 caracteres ni algunos signos en el nombre
        // de la hoja: se corta en la última palabra completa.
        $nombre = trim(str_replace(['/', '\\', '?', '*', '[', ']', ':'], ' ', $this->titulo));
        if (mb_strlen($nombre) > 31) {
            $nombre = mb_substr($nombre, 0, 31);
            $nombre = mb_substr($nombre, 0, mb_strrpos($nombre, ' ') ?: 31);
            // Sin una palabra suelta al final («… a ponencias y»).
            $nombre = preg_replace('/\s+(y|e|o|u|a|de|del|en|con|por|para|la|el|los|las)$/iu', '', $nombre);
        }

        return $nombre;
    }

    protected function tituloDelReporte(): string
    {
        return 'Reporte de ' . mb_strtolower($this->titulo);
    }
}
