<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Verificación PÚBLICA de certificados (no requiere iniciar sesión).
 *
 * Cualquier persona —una empresa, otra universidad, un jurado— escanea el QR
 * del certificado o escribe su código y ve si es auténtico y está vigente.
 *
 * Solo se muestra lo que ya está impreso en el certificado (nombre, tipo,
 * evento, fecha y estado); nunca el correo ni otros datos personales. Las
 * rutas tienen límite de 30 consultas por minuto para evitar que alguien
 * pruebe códigos al azar de forma masiva.
 */
class VerificacionCertificadoController extends Controller
{
    /** Formulario para escribir el código; con ?codigo=… va directo al resultado. */
    public function index(Request $request): Response|RedirectResponse
    {
        if ($codigo = trim((string) $request->query('codigo'))) {
            return redirect()->route('certificados.verificar', strtoupper($codigo));
        }

        return Inertia::render('Certificados/Verificar', ['resultado' => null, 'codigo' => '']);
    }

    public function show(string $codigo): Response
    {
        $certificado = Certificate::with(['usuario:id,name', 'evento:id,titulo'])
            ->where('codigo', strtoupper(trim($codigo)))
            ->first();

        return Inertia::render('Certificados/Verificar', [
            'codigo' => strtoupper($codigo),
            'resultado' => $certificado ? [
                'valido' => $certificado->estado === 'activo',
                'estado' => Certificate::ESTADOS[$certificado->estado] ?? $certificado->estado,
                'codigo' => $certificado->codigo,
                'titular' => $certificado->usuario?->name,
                'tipo' => Certificate::TIPOS[$certificado->tipo] ?? $certificado->tipo,
                'titulo' => $certificado->titulo,
                'evento' => $certificado->evento?->titulo,
                'fecha_emision' => $certificado->fecha_emision?->locale('es')->translatedFormat('j \d\e F \d\e Y'),
            ] : ['encontrado' => false],
        ]);
    }
}
