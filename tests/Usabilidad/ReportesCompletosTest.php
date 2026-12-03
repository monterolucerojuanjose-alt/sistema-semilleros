<?php

namespace Tests\Usabilidad;

use App\Http\Controllers\ReporteController;
use App\Models\User;

/**
 * Todos los reportes, con los datos reales: cada tipo abre en vista previa
 * y se descarga en PDF y en Excel, para el administrador y para un
 * coordinador (que solo recibe datos de su programa).
 */
class ReportesCompletosTest extends UsabilidadTestCase
{
    public function test_todos_los_reportes_se_generan_en_vista_previa_pdf_y_excel(): void
    {
        $coordinador = User::where('email', 'demo.coordinador.sistemas@umariana.edu.co')->first()
            ?? $this->usuarioConRol('Coordinador');
        $usuarios = ['Administrador' => $this->usuarioConRol('Administrador'), 'Coordinador' => $coordinador];

        foreach ($usuarios as $rol => $usuario) {
            foreach (array_keys(ReporteController::FILTROS_POR_TIPO) as $tipo) {
                $vista = $this->actingAs($usuario)->getJson(route('reportes.preview', ['tipo_reporte' => $tipo]));
                $vista->assertOk();
                $this->assertIsArray($vista->json('datos'), "Reporte «{$tipo}» ({$rol}): la vista previa no trae datos.");
                $this->assertSame(count($vista->json('datos')), $vista->json('total'), "Reporte «{$tipo}» ({$rol}): el total no coincide con los registros.");

                $pdf = $this->post(route('reportes.exportar'), ['tipo_reporte' => $tipo, 'formato' => 'pdf']);
                $pdf->assertOk();
                $this->assertStringContainsString('application/pdf', $pdf->headers->get('content-type'), "Reporte «{$tipo}» ({$rol}): el PDF no se generó.");

                $excel = $this->post(route('reportes.exportar'), ['tipo_reporte' => $tipo, 'formato' => 'excel']);
                $excel->assertOk();
                $this->assertStringContainsString('spreadsheet', (string) $excel->headers->get('content-type'), "Reporte «{$tipo}» ({$rol}): el Excel no se generó.");
            }
        }

        // Los totales del administrador coinciden con lo que hay en la base.
        $admin = $usuarios['Administrador'];
        $esperado = [
            'semilleros' => \App\Models\Semillero::count(),
            'proyectos' => \App\Models\Proyecto::count(),
            'eventos' => \App\Models\Evento::count(),
            'postulaciones' => \App\Models\EventoParticipante::count(),
        ];
        foreach ($esperado as $tipo => $total) {
            $this->assertSame($total, $this->actingAs($admin)->getJson(route('reportes.preview', ['tipo_reporte' => $tipo]))->json('total'),
                "Reporte «{$tipo}»: el total no coincide con la base de datos.");
        }

        // El coordinador nunca recibe filas de otro programa.
        $postulaciones = $this->actingAs($coordinador)->getJson(route('reportes.preview', ['tipo_reporte' => 'postulaciones', 'programa' => 'Enfermería']))->json('datos');
        foreach ($postulaciones as $fila) {
            $this->assertSame($coordinador->programa, $fila['programa'], 'El reporte del coordinador trajo una postulación de otro programa.');
        }
    }
}
