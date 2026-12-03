<?php

namespace Tests\Usabilidad;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Recorre TODAS las pantallas (rutas GET de la aplicación) con cada rol y
 * con cada usuario de demostración por carrera, sobre los datos reales.
 * Ninguna debe responder con un error 500.
 */
class RecorridoPantallasTest extends UsabilidadTestCase
{
    /** Rutas GET de la aplicación, con un registro real en cada parámetro. */
    private function urls(): array
    {
        $id = fn (string $tabla) => DB::table($tabla)->min('id') ?? 1;
        $valores = [
            'semillero' => $id('semilleros'), 'proyecto' => $id('proyectos'), 'evento' => $id('eventos'),
            'user' => $id('users'), 'usuario' => $id('users'), 'rubrica' => $id('rubricas'), 'certificado' => $id('certificates'),
            'inscripcion' => $id('inscripciones_evento'), 'participante' => $id('evento_participantes'),
            'propuesta' => $id('evento_participantes'), 'evaluacion' => $id('evaluaciones'), 'version' => $id('versiones_proyecto'),
            'pago' => $id('pagos'), 'notificacion' => $id('notificaciones'), 'id' => $id('evento_participantes'),
            'role' => 'Estudiante', 'codigo' => DB::table('certificates')->value('codigo') ?? 'X',
        ];

        $omitir = ['logout', 'verification.', 'password.', 'login', 'register', 'ignition.', 'sanctum.', 'storage.', 'pagos.pagar', 'pagos.pasarela'];

        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array('GET', $r->methods(), true) && in_array('web', $r->gatherMiddleware(), true))
            ->reject(fn ($r) => collect($omitir)->contains(fn ($o) => str_starts_with((string) $r->getName(), $o) || str_starts_with($r->uri(), '_')))
            ->map(function ($r) use ($valores) {
                return '/' . ltrim(preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $valores[$m[1]] ?? 1, $r->uri()), '/');
            })
            ->unique()->values()->all();
    }

    private function recorrer(iterable $usuarios, array $urls): array
    {
        $errores = [];
        foreach ($usuarios as $etiqueta => $usuario) {
            foreach ($urls as $url) {
                $respuesta = $this->actingAs($usuario)->get($url);
                if ($respuesta->getStatusCode() >= 500) {
                    $msg = $respuesta->exception ? class_basename($respuesta->exception) . ': ' . $respuesta->exception->getMessage() : '';
                    $errores[] = "[{$etiqueta}] {$url} → {$respuesta->getStatusCode()} " . mb_substr($msg, 0, 200);
                }
            }
        }

        return $errores;
    }

    public function test_ninguna_pantalla_da_error_con_ningun_rol(): void
    {
        $urls = $this->urls();
        $this->assertGreaterThan(60, count($urls), 'No se encontraron las rutas de la aplicación.');

        $usuarios = collect(['Administrador', 'Coordinador', 'Docente/Tutor', 'Jurado', 'Estudiante'])
            ->mapWithKeys(fn ($rol) => [$rol => $this->usuarioConRol($rol)]);

        $errores = $this->recorrer($usuarios, $urls);
        $this->assertSame([], $errores, "Pantallas con error 500:\n" . implode("\n", $errores));
    }

    public function test_ninguna_pantalla_da_error_con_los_usuarios_de_cada_carrera(): void
    {
        $demo = User::where('email', 'like', 'demo.%@umariana.edu.co')->orderBy('email')->get();
        if ($demo->isEmpty()) {
            $this->markTestSkipped('No están cargados los usuarios de demostración por carrera.');
        }

        // Pantallas principales de cada rol (las de detalle ya se recorren arriba).
        $urls = ['/dashboard', '/semilleros', '/mis-semilleros', '/mi-semillero', '/proyectos', '/eventos', '/propuestas/pendientes',
            '/historial-inscripciones', '/resultados-evaluacion', '/certificados', '/mis-certificados', '/reportes', '/evaluaciones',
            '/mis-proyectos-evaluar', '/mis-inscripciones', '/mis-notas', '/notificaciones', '/profile'];

        $errores = $this->recorrer($demo->mapWithKeys(fn ($u) => [$u->email => $u]), $urls);
        $this->assertSame([], $errores, "Pantallas con error 500:\n" . implode("\n", $errores));
    }
}
