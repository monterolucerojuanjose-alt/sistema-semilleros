<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/**
 * ============================================================================
 * CATÁLOGO ACADÉMICO: FACULTADES Y PROGRAMAS
 * ============================================================================
 *
 * Lista oficial de facultades de la Universidad Mariana y los programas de
 * pregrado de cada una. Es la ÚNICA fuente de esta información en el sistema:
 *
 *   - El backend la usa para validar que la facultad y el programa que llegan
 *     del formulario existan y correspondan entre sí (no se puede elegir
 *     «Derecho» dentro de «Ingeniería»).
 *   - El frontend la recibe como dato (prop «facultades») para llenar las
 *     listas desplegables. Así, si mañana se agrega un programa, basta con
 *     añadirlo aquí y aparece solo en todas las pantallas.
 *
 * Fuente: oferta académica publicada en umariana.edu.co.
 * Corrección pedida por los jurados en la sustentación (ver
 * demo_exposicion/Correccion_01_Registro_y_Correo.docx).
 */
class CatalogoAcademico
{
    /**
     * Facultad => lista de programas.
     *
     * @var array<string, array<int, string>>
     */
    public const FACULTADES = [
        'Ingeniería' => [
            'Ingeniería Ambiental',
            'Ingeniería Civil',
            'Ingeniería de Procesos',
            'Ingeniería de Sistemas',
            'Ingeniería Mecatrónica',
        ],
        'Ciencias de la Salud' => [
            'Enfermería',
            'Terapia Ocupacional',
            'Fisioterapia',
            'Nutrición y Dietética',
            'Tecnología en Regencia de Farmacia',
            'Tecnología en Radiodiagnóstico y Radioterapia',
        ],
        'Ciencias Contables, Económicas y Administrativas' => [
            'Mercadeo',
            'Contaduría Pública',
            'Administración de Negocios Internacionales',
        ],
        'Humanidades y Ciencias Sociales' => [
            'Derecho',
            'Trabajo Social',
            'Comunicación Social',
            'Psicología',
        ],
        'Educación' => [
            'Licenciatura en Educación Infantil',
            'Licenciatura en Educación Básica Primaria',
        ],
    ];

    /**
     * Duración de cada programa en semestres, según la oferta académica
     * publicada en umariana.edu.co/oferta-academica (consultada en diciembre
     * de 2026). Ingeniería de Sistemas: 9 semestres, confirmado por la
     * universidad (la página pública dice 10). Limita el semestre que se puede
     * elegir en el formato de inscripción a eventos.
     *
     * @var array<string, int>
     */
    public const SEMESTRES = [
        'Ingeniería Ambiental' => 10,
        'Ingeniería Civil' => 10,
        'Ingeniería de Procesos' => 10,
        'Ingeniería de Sistemas' => 9,
        'Ingeniería Mecatrónica' => 10,
        'Enfermería' => 9,
        'Terapia Ocupacional' => 9,
        'Fisioterapia' => 9,
        'Nutrición y Dietética' => 9,
        'Tecnología en Regencia de Farmacia' => 6,
        'Tecnología en Radiodiagnóstico y Radioterapia' => 6,
        'Mercadeo' => 8,
        'Contaduría Pública' => 8,
        'Administración de Negocios Internacionales' => 10,
        'Derecho' => 10,
        'Trabajo Social' => 10,
        'Comunicación Social' => 9,
        'Psicología' => 10,
        'Licenciatura en Educación Infantil' => 8,
        'Licenciatura en Educación Básica Primaria' => 9,
    ];

    /** Semestres cuando el programa no se conoce (el máximo del catálogo). */
    public const SEMESTRES_POR_DEFECTO = 10;

    /** Número de semestres de un programa. */
    public static function semestresDe(?string $programa): int
    {
        return self::SEMESTRES[$programa] ?? self::SEMESTRES_POR_DEFECTO;
    }

    /**
     * Dominio de correo institucional. Solo los correos que terminan así
     * pueden crear una cuenta desde la pantalla pública de registro.
     */
    public const DOMINIO_INSTITUCIONAL = '@umariana.edu.co';

    /**
     * Nombres de las facultades, en el orden del catálogo.
     *
     * @return array<int, string>
     */
    public static function facultades(): array
    {
        return array_keys(self::FACULTADES);
    }

    /**
     * Programas de una facultad (lista vacía si la facultad no existe).
     *
     * @return array<int, string>
     */
    public static function programasDe(?string $facultad): array
    {
        return self::FACULTADES[$facultad] ?? [];
    }

    /**
     * Indica si el correo pertenece a la institución.
     */
    public static function esCorreoInstitucional(?string $correo): bool
    {
        return $correo !== null
            && str_ends_with(mb_strtolower(trim($correo)), self::DOMINIO_INSTITUCIONAL);
    }

    /**
     * Reglas de validación de facultad y programa, listas para usar en
     * cualquier formulario.
     *
     * El programa se valida contra los programas de la facultad ELEGIDA, no
     * contra todos: así no se puede combinar una facultad con un programa de
     * otra aunque alguien manipule el formulario desde el navegador.
     *
     * @param  string|null  $facultadElegida  Valor de «facultad» que llegó en la petición.
     * @param  bool  $obligatorio  true en el registro; false donde el dato es opcional
     *                             (por ejemplo, un jurado externo creado por el administrador).
     * @param  bool|null  $programaObligatorio  Por defecto igual que $obligatorio. Los
     *                             semilleros usan false: facultad obligatoria y
     *                             programa opcional (corrección 2).
     * @return array<string, array<int, string>>
     */
    public static function reglas(?string $facultadElegida, bool $obligatorio = true, ?bool $programaObligatorio = null): array
    {
        $requerido = $obligatorio ? 'required' : 'nullable';
        $programaObligatorio ??= $obligatorio;

        return [
            // Rule::in y no 'in:...' en texto: «Ciencias Contables, Económicas
            // y Administrativas» lleva una coma, y en texto se partiría en dos.
            'facultad' => [$requerido, 'string', Rule::in(self::facultades())],
            'programa' => [
                $programaObligatorio ? 'required' : ($obligatorio ? 'nullable' : 'required_with:facultad'),
                'nullable',
                'string',
                function (string $atributo, mixed $valor, \Closure $falla) use ($facultadElegida) {
                    if ($valor !== null && $valor !== '' && ! in_array($valor, self::programasDe($facultadElegida), true)) {
                        $falla('El programa elegido no pertenece a la facultad seleccionada.');
                    }
                },
            ],
        ];
    }
}
