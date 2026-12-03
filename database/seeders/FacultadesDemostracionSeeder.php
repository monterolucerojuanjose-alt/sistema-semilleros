<?php

namespace Database\Seeders;

use App\Models\Semillero;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

/**
 * Datos de demostración de facultades distintas a Ingeniería (corrección 2).
 *
 * Sirven para mostrar en vivo:
 *   - el filtro por facultad del administrador en «Semilleros»;
 *   - que el coordinador de Ciencias de la Salud solo ve y gestiona los
 *     semilleros de su facultad (y el de Ingeniería, solo los de Ingeniería);
 *   - que tutor y estudiantes de un semillero son de su misma facultad.
 *
 * Todas las cuentas usan la contraseña «password» y nacen verificadas.
 * Se puede ejecutar varias veces: usa updateOrCreate / firstOrCreate.
 */
class FacultadesDemostracionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Coordinador', 'Docente/Tutor', 'Estudiante'] as $rol) {
            Role::findOrCreate($rol);
        }

        $usuario = function (string $correo, string $nombre, string $rol, string $facultad, ?string $programa): User {
            $u = User::updateOrCreate(['email' => $correo], [
                'name' => $nombre,
                'password' => Hash::make('password'),
                'facultad' => $facultad,
                'programa' => $programa,
                'estado' => 'activo',
            ]);
            $u->forceFill(['email_verified_at' => $u->email_verified_at ?? now()])->save();
            $u->syncRoles([$rol]);

            return $u;
        };

        // Ciencias de la Salud: coordinador, docente y un estudiante.
        $usuario('coordinador.salud@umariana.edu.co', 'Coordinadora Salud', 'Coordinador', 'Ciencias de la Salud', null);
        $tutorSalud = $usuario('tutor.salud@umariana.edu.co', 'Docente Salud', 'Docente/Tutor', 'Ciencias de la Salud', 'Enfermería');
        $usuario('estudiante.salud@umariana.edu.co', 'Estudiante Salud', 'Estudiante', 'Ciencias de la Salud', 'Fisioterapia');

        // Un docente por cada una de las otras dos facultades.
        $tutorContables = $usuario('tutor.contables@umariana.edu.co', 'Docente Contables', 'Docente/Tutor',
            'Ciencias Contables, Económicas y Administrativas', 'Contaduría Pública');
        $tutorHumanidades = $usuario('tutor.humanidades@umariana.edu.co', 'Docente Humanidades', 'Docente/Tutor',
            'Humanidades y Ciencias Sociales', 'Psicología');

        // Estudiantes de cada facultad, para mostrar la inscripción desde el
        // formulario del semillero (solo aparecen los de la facultad elegida).
        $usuario('estudiante.enfermeria@umariana.edu.co', 'Estudiante Enfermería', 'Estudiante', 'Ciencias de la Salud', 'Enfermería');
        $usuario('estudiante.contables@umariana.edu.co', 'Estudiante Contaduría', 'Estudiante',
            'Ciencias Contables, Económicas y Administrativas', 'Contaduría Pública');
        $usuario('estudiante.derecho@umariana.edu.co', 'Estudiante Derecho', 'Estudiante', 'Humanidades y Ciencias Sociales', 'Derecho');
        $usuario('estudiante.psicologia@umariana.edu.co', 'Estudiante Psicología', 'Estudiante', 'Humanidades y Ciencias Sociales', 'Psicología');

        $semilleros = [
            ['Semillero de Salud Pública y Comunidad', 'Salud pública, promoción y prevención',
                'Investigación aplicada en salud comunitaria, hábitos saludables y prevención de enfermedades.',
                'Ciencias de la Salud', 'Enfermería', $tutorSalud],
            ['Semillero de Emprendimiento e Innovación', 'Emprendimiento y gestión empresarial',
                'Ideas de negocio, planes de empresa y estudios de mercado con impacto regional.',
                'Ciencias Contables, Económicas y Administrativas', 'Administración de Negocios Internacionales', $tutorContables],
            ['Semillero de Psicología Social', 'Comportamiento social y comunidad',
                'Estudios sobre convivencia, salud mental y bienestar en contextos educativos.',
                'Humanidades y Ciencias Sociales', 'Psicología', $tutorHumanidades],
        ];

        foreach ($semilleros as [$nombre, $linea, $descripcion, $facultad, $programa, $tutor]) {
            Semillero::updateOrCreate(['nombre' => $nombre], [
                'descripcion' => $descripcion,
                'linea_tematica' => $linea,
                'facultad' => $facultad,
                'programa' => $programa,
                'tutor_id' => $tutor->id,
                'estado' => 'activo',
            ]);
        }
    }
}
