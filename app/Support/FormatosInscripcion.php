<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/**
 * Formatos oficiales de inscripción de la convocatoria institucional
 * (RedCOLSI, «Inst2025»). Al postular a un evento, el estudiante diligencia
 * el formato que corresponde a la modalidad que eligió:
 *
 *   1. Investigación (propuesta, en curso o terminada)
 *   2. Idea de negocio
 *   3. Plan de negocio
 *   4. Empresa puesta en marcha
 *   5. Proyecto de desarrollo tecnológico e innovación
 *   6. Artes (investigación-creación; es una opción de las tres modalidades
 *      de investigación)
 *
 * Todos comparten la información general (institución, nivel de formación,
 * semestre, identificación y teléfono de cada integrante, ponentes) y el
 * consentimiento de tratamiento de datos (Ley 1581 de 2012). El contenido es
 * propio de cada formato y se tomó textualmente de los documentos oficiales.
 *
 * Es la única fuente: la usan la validación, el formulario del estudiante,
 * las pantallas de revisión y el PDF del formato diligenciado.
 */
class FormatosInscripcion
{
    public const VERSION = 'Inst2025';

    /**
     * Extensión máxima de cada formato oficial, en hojas, y su equivalencia en
     * caracteres para el total de las respuestas del contenido.
     *
     * Los formatos piden Arial 10 en hoja carta con márgenes de 1,27 cm. Medido
     * en Word sobre los documentos oficiales: ~100 caracteres por renglón y
     * ~57 renglones por hoja (≈ 5.750 caracteres). La primera hoja la ocupan el
     * consentimiento y la información general, y cada pregunta gasta cerca de
     * un renglón en su encabezado; el resto queda para las respuestas.
     *
     * @var array<string, array<string, array{hojas: int, caracteres: int}>>
     */
    public const LIMITES = [
        'investigacion' => [
            'Propuesta o idea de investigación' => ['hojas' => 2, 'caracteres' => 4500],
            'Investigación en curso' => ['hojas' => 3, 'caracteres' => 10000],
            'Investigación terminada' => ['hojas' => 4, 'caracteres' => 15500],
        ],
        'artes' => [
            'Propuesta o idea de investigación' => ['hojas' => 2, 'caracteres' => 4500],
            'Investigación en curso' => ['hojas' => 3, 'caracteres' => 10000],
            'Investigación terminada' => ['hojas' => 4, 'caracteres' => 15500],
        ],
        'idea_negocio' => ['*' => ['hojas' => 3, 'caracteres' => 9500]],
        'plan_negocio' => ['*' => ['hojas' => 3, 'caracteres' => 9500]],
        'empresa' => ['*' => ['hojas' => 3, 'caracteres' => 9500]],
        'innovacion' => ['*' => ['hojas' => 4, 'caracteres' => 15500]],
    ];

    /** Límite (hojas y caracteres) del formato para la modalidad elegida. */
    public static function limite(string $formato, ?string $modalidad): array
    {
        $limites = self::LIMITES[$formato] ?? [];

        return $limites[$modalidad] ?? $limites['*'] ?? ['hojas' => 2, 'caracteres' => 4500];
    }

    public const NIVELES_FORMACION = [
        'Educación media (colegio)',
        'Técnico',
        'Tecnológico',
        'Profesional (pregrado)',
        'Especialización',
        'Maestría',
        'Doctorado',
    ];

    public const SUBAREAS_ARTES = [
        'Arte dramático',
        'Artes plásticas',
        'Literatura',
        'Música',
        'Diseño de modas',
        'Diseño gráfico',
    ];

    public const CONSENTIMIENTO = 'Con el envío y de acuerdo con la Ley Estatutaria 1581 de 2012 de Protección de Datos y con el Decreto 1377 de 2013, '
        . 'los responsables del proyecto autorizamos, como titulares de los datos que registramos, que éstos sean incorporados en una base de datos '
        . 'de responsabilidad de la Red Colombiana de Semilleros de Investigación RedCOLSI, siendo tratados con la finalidad de gestión administrativa, '
        . 'formativa, evaluación y de información institucional, de semilleristas y de proyectos, entre otros, de conformidad con el aviso de privacidad '
        . 'publicado en www.fundacionredcolsi.org. Declaramos haber sido informados de que podemos ejercer los derechos de acceso, corrección, supresión, '
        . 'revocación o reclamo por infracción sobre los datos, mediante escrito dirigido a coordinacion@fundacionredcolsi.org.';

    /** Modalidades de investigación: usan el formato 1 o, si es de artes, el 6. */
    public const MODALIDADES_INVESTIGACION = [
        'Propuesta o idea de investigación' => 'Propuesta de investigación',
        'Investigación en curso' => 'Investigación en curso',
        'Investigación terminada' => 'Investigación terminada',
    ];

    private const FORMATO_POR_MODALIDAD = [
        'Ideas de negocio' => 'idea_negocio',
        'Plan de negocio' => 'plan_negocio',
        'Empresa puesta en marcha' => 'empresa',
        'Proyecto de desarrollo tecnológico e innovación' => 'innovacion',
    ];

    /** Clave del formato que corresponde a una modalidad (null si no tiene). */
    public static function paraModalidad(?string $modalidad, bool $artes = false): ?string
    {
        if (isset(self::MODALIDADES_INVESTIGACION[$modalidad])) {
            return $artes ? 'artes' : 'investigacion';
        }

        return self::FORMATO_POR_MODALIDAD[$modalidad] ?? null;
    }

    /**
     * Definición completa de los formatos, para el formulario y las vistas.
     * Cada campo: clave, etiqueta, ayuda, tipo (texto | parrafo), y
     * «solo» (modalidades en las que aplica; si falta, aplica a todas).
     */
    public static function definiciones(): array
    {
        $resultados = [
            'Propuesta o idea de investigación' => 'Resultados esperados',
            'Investigación en curso' => 'Resultados parciales',
            'Investigación terminada' => 'Resultados finales',
        ];

        $comunesNegocio = [
            'aplicacion_social' => ['Aplicación del conocimiento en pro del desarrollo social', 'Descripción sobre la aplicación del conocimiento en pro del desarrollo social.'],
            'recursos_eticos' => ['Uso adecuado de recursos humanos y ambientales', 'Descripción sobre el uso adecuado de recursos humanos y ambientales ajustado a la ética y normatividad vigente.'],
            'empleos' => ['Nuevos empleos', 'Descripción relacionada al número y calidad de nuevos empleos que se generarían.'],
            'vinculacion' => ['Vinculación con el semillero y la academia', 'Descripción sobre la vinculación directa con el semillero de investigación y con la academia (practicantes, tesis, estudios, consultorías, etc.).'],
            'inversion_id' => ['Recursos para la inversión en I+D', 'Recursos para la inversión en investigación y desarrollo.'],
            'tecnologia' => ['Desarrollo o apropiación de nueva tecnología', 'Descripción sobre el desarrollo o apropiación de nueva tecnología para la industria.'],
            'diferenciadores' => ['Valores y beneficios diferenciadores', 'Descripción sobre los valores y beneficios diferenciadores sobre la competencia y desarrollo de un nuevo mercado y/o de uno existente.'],
            'competencias_region' => ['Competencias en las potencialidades de la región', 'Fundamentación sobre sus competencias en las potencialidades de la región y del mercado.'],
            'equipo' => ['Equipo interdisciplinario', 'Descripción del equipo interdisciplinario que con sus habilidades, conocimientos y experiencia asesora la idea de negocio.'],
        ];
        $negocio = fn (array $claves) => collect($claves)->mapWithKeys(fn ($c) => [$c => $comunesNegocio[$c]])->all();
        $necesidad = ['Necesidad existente del mercado', 'Identificación de la necesidad existente del mercado: necesidades del contexto local, regional o global; el diagnóstico para justificar el mercado.'];
        $propuestaValor = ['Propuesta u oferta de valor diferenciador', 'Propuesta u oferta de valor diferenciador según la modalidad, en donde se presente la marca de los productos y servicios que se ponen en el mercado.'];
        $factibilidades = ['Factibilidades', 'Factibilidades operacional, financiera, legal, ambiental, social, técnica, entre otras: análisis de acuerdo con el tipo de negocio, su actividad y área.'];
        $alcance = ['Alcance del plan de negocio', 'Donde se establezca la demanda creciente, la sostenibilidad del modelo de negocio y el impacto en empleos y en el contexto.'];
        $desarrolloPlan = ['Desarrollo efectivo del plan de negocio', 'Descripción del desarrollo efectivo del plan de negocio en cuanto al estudio de mercado y el modelo de negocio.'];
        $coherencia = ['Coherencia entre misión, visión y objetivos', 'Descripción de la coherencia entre la misión, visión, objetivos estratégicos y las actividades que desarrolla.'];
        $financiero = ['Manejo financiero', 'Descripción sobre el logro del manejo financiero que le ha permitido evaluar y realizar seguimiento permanente, con lo cual ha obtenido ganancias que permitan su sostenimiento.'];

        $formatos = [
            'investigacion' => [
                'titulo' => 'Formato de inscripción – Proyecto de investigación',
                'documento' => '1. Formato_Inscripción_Investigacion_propuesta_en-curso_o_terminada_Inst2025',
                'seccion' => 'Contenido del proyecto de investigación',
                'nota' => 'Extensión máxima en el formato oficial: propuesta 2 hojas, proyecto en curso 3 hojas, investigación terminada 4 hojas.',
                'campos' => [
                    'introduccion' => ['Introducción', 'Descripción breve del tema de investigación, dirigida a orientar al lector sobre la condición a investigar.'],
                    'problema' => ['Planteamiento del problema', 'Descripción del problema que soporta el estudio.'],
                    'justificacion' => ['Justificación', 'Relevancia, pertinencia e impacto del proyecto de investigación.'],
                    'objetivos' => ['Objetivos', 'Objetivo general y objetivos específicos, precisos y coherentes, que conduzcan a la resolución del problema planteado.'],
                    'referente_teorico' => ['Referente teórico', 'Abordaje breve de los principales aspectos teóricos que respaldan la investigación (conceptos, leyes, principios, fundamentos, etc.).'],
                    'metodologia' => ['Metodología', 'Tipo y diseño de investigación, población-muestra y técnicas de recolección de datos.'],
                    'resultados' => ['Resultados', 'Descripción narrativa de los datos recolectados, sin tablas ni gráficos. Propuesta: resultados esperados; en curso: resultados parciales; terminada: resultados finales.', 'parrafo', null, $resultados],
                    'conclusiones' => ['Conclusiones', 'Descripción precisa de los aspectos más relevantes obtenidos en la investigación terminada.', 'parrafo', ['Investigación terminada']],
                    'referencias' => ['Referencias', 'Fuentes bibliográficas que sirvieron de apoyo para la construcción y desarrollo de la investigación (mínimo 5 referencias).'],
                ],
            ],
            'artes' => [
                'titulo' => 'Formato de inscripción – Investigación-creación en artes',
                'documento' => '6. Formato_Inscripción_Artes_Propuesta_Inst2025',
                'seccion' => 'Contenido de la investigación-creación',
                'nota' => 'Extensión máxima en el formato oficial: propuesta 2 hojas, proyecto en curso 3 hojas, investigación terminada 4 hojas.',
                'campos' => [
                    'introduccion' => ['Introducción', 'Idea precisa sobre el tema a investigar, el cuestionamiento que lo deriva, la manera en que desde la producción artística podría resolverse y el proceso metodológico correspondiente.'],
                    'problema' => ['Problema de investigación', 'Presentación general y contextualización del problema: planteado con claridad y precisión conceptual, sustentado en la revisión de literatura; su relevancia para la línea de formación; y la coherencia entre objetivos, problema y objeto de estudio.'],
                    'justificacion' => ['Justificación', 'Articulación del problema con un contexto social o área de conocimiento: impacto del proyecto y su relación obra–artista–espectador, aporte a nuevas perspectivas teóricas y metodológicas, pertinencia y viabilidad.'],
                    'propositos' => ['Propósitos', 'Delimitar el interés de la investigación-creación.'],
                    'fundamentacion' => ['Fundamentación teórica', 'Contextualización teórica del tema.'],
                    'metodologia' => ['Metodología', 'Pertinencia temática, relevancia, viabilidad y rigor metodológico; enfoque de investigación con artes; coherencia con los objetivos; posición ética frente a la información; y nuevas formas de presentar la obra o su proceso.'],
                    'referencias' => ['Referencias', 'Fuentes teóricas y artísticas que sirvieron de apoyo para la investigación-creación (mínimo 8 referencias).'],
                ],
            ],
            'idea_negocio' => [
                'titulo' => 'Formato de inscripción – Idea de negocio',
                'documento' => '2. Formato_Inscripción_Idea_de_negocio_Inst2025',
                'seccion' => 'Información de la idea de negocio',
                'nota' => 'Extensión máxima en el formato oficial: 3 hojas.',
                'campos' => [
                    'nombre' => ['Nombre de la idea de negocio', null, 'texto'],
                    'necesidad' => $necesidad,
                    'propuesta_valor' => $propuestaValor,
                    ...$negocio(['aplicacion_social', 'recursos_eticos', 'empleos', 'vinculacion', 'inversion_id', 'tecnologia', 'diferenciadores', 'competencias_region']),
                    'alianzas' => ['Proyección sobre alianzas productivas', 'Proyección sobre alianzas productivas.'],
                    'tendencias' => ['Relación con las tendencias del sector', 'Relación de la idea de negocio con las tendencias propias de la dinámica mundial en su sector y su ubicación en un sector económico promisorio.'],
                    'coherencia_modelo' => ['Coherencia entre propuesta de valor y modelo de negocio', 'Descripción sobre la coherencia entre la propuesta de valor, el concepto de negocio y el modelo de negocio.'],
                    'entorno' => ['Relación con el entorno y estrategias de ingreso', 'Relación con el entorno y estrategias para ingresar al mercado.'],
                    ...$negocio(['equipo']),
                    'mercados' => ['Mercados a ingresar', 'Identificación de los mercados a ingresar.'],
                    'inversion_inicial' => ['Inversión inicial y financiación', 'Aspectos que permiten determinar la inversión inicial del proyecto, las fuentes de ingreso, financiación, alianzas y posibles inversionistas.'],
                ],
            ],
            'plan_negocio' => [
                'titulo' => 'Formato de inscripción – Plan de negocio',
                'documento' => '3. Formato_Inscripción_Plan_de_negocio_Inst2025',
                'seccion' => 'Información del plan de negocio',
                'nota' => 'Extensión máxima en el formato oficial: 3 páginas.',
                'campos' => [
                    'nombre' => ['Nombre del plan de negocio', null, 'texto'],
                    'necesidad' => $necesidad,
                    'propuesta_valor' => $propuestaValor,
                    'factibilidades' => $factibilidades,
                    'alcance' => $alcance,
                    ...$negocio(['aplicacion_social', 'recursos_eticos', 'empleos', 'vinculacion', 'inversion_id', 'tecnologia', 'diferenciadores', 'competencias_region']),
                    'desarrollo_plan' => $desarrolloPlan,
                    'coherencia_mision' => $coherencia,
                    'manejo_financiero' => $financiero,
                    ...$negocio(['equipo']),
                    'fuentes_ingreso' => ['Fuentes de ingreso y financiación', 'Descripción de las fuentes de ingreso, financiación, alianzas y posibles inversionistas.'],
                ],
            ],
            'empresa' => [
                'titulo' => 'Formato de inscripción – Empresa puesta en marcha',
                'documento' => '4. Formato_Inscripción_Empresa_puesta_en_marcha_Inst2025',
                'seccion' => 'Información de la empresa puesta en marcha',
                'nota' => 'Extensión máxima en el formato oficial: 3 páginas.',
                'campos' => [
                    'nombre' => ['Nombre de la empresa puesta en marcha', null, 'texto'],
                    'necesidad' => $necesidad,
                    'propuesta_valor' => $propuestaValor,
                    'factibilidades' => $factibilidades,
                    'alcance' => $alcance,
                    'ejecucion' => ['Ejecución del plan de negocio', 'Gestión de recursos para la financiación, herramientas de evaluación, control y seguimiento (presupuestos, software, aplicaciones) y formalización de los procesos contables, legales, tributarios, administrativos, de compras y ventas.'],
                    'innovacion' => ['Innovación de la empresa', 'Descripción sobre la innovación de la empresa.'],
                    ...$negocio(['vinculacion', 'inversion_id', 'tecnologia', 'diferenciadores']),
                    'competencias_region' => ['Competencias en la región y alianzas productivas', 'Fundamentación sobre sus competencias en las potencialidades de la región y del mercado. Proyección de alianzas productivas.'],
                    'desarrollo_plan' => $desarrolloPlan,
                    'coherencia_mision' => $coherencia,
                    'manejo_financiero' => $financiero,
                    ...$negocio(['equipo']),
                    'calidad' => ['Políticas de calidad', 'Descripción de las políticas de calidad de la empresa.'],
                    'internacional' => ['Proyección internacional', 'Descripción sobre la proyección internacional a mediano o largo plazo.'],
                ],
            ],
            'innovacion' => [
                'titulo' => 'Formato de inscripción – Proyecto de desarrollo tecnológico e innovación',
                'documento' => '5. Formato_Proyecto_de_innovacion_Inst2025',
                'seccion' => 'Contenido del proyecto de innovación',
                'nota' => 'Extensión máxima en el formato oficial: 4 hojas.',
                'campos' => [
                    'introduccion' => ['Introducción', 'Describir la creación o mejoramiento de un producto o proceso, y la vinculación directa con el semillero de investigación y con la academia (practicantes, tesis, estudios, consultorías, etc.).'],
                    'justificacion' => ['Justificación del proyecto', 'Problemas y dificultades que se solucionarán, las soluciones que plantea el proyecto (incluido el uso adecuado de recursos humanos y ambientales, ajustado a la ética y normatividad), los valores y beneficios diferenciadores y el impacto esperado.'],
                    'objetivos' => ['Objetivos', 'Objetivo general y objetivos específicos.'],
                    'estado_arte' => ['Estado del arte de la innovación y el desarrollo tecnológico', 'Contexto general (nacional y mundial) del tema, estado actual del conocimiento del problema, estado de desarrollo de la tecnología propuesta y fuentes de información tecnológica consultadas.'],
                    'metodologia' => ['Metodología', 'Fases de ejecución del proyecto y actividades tecnológicas de cada una (investigación, desarrollo tecnológico, asistencia técnica, diseño de prototipos, entre otros).'],
                    'viabilidad' => ['Viabilidad del proyecto', '1. Viabilidad técnica y equipo multidisciplinario; 2. viabilidad financiera; 3. eficiencia y aprovechamiento de los recursos.'],
                    'analisis_tecnico' => ['Análisis técnico del producto', 'Características técnicas del producto o servicio a desarrollar: capacidad, cualidades, diseño, tamaño, tecnología, etc.'],
                    'resultados' => ['Resultados', 'Resultados directos verificables: nuevo conocimiento o desarrollo tecnológico; fortalecimiento de la capacidad científica y tecnológica; apropiación social del conocimiento; mejoramiento de las capacidades productivas.'],
                    'conclusiones' => ['Conclusiones', 'Descripción precisa de los aspectos más relevantes obtenidos en la ejecución del proyecto.'],
                    'referencias' => ['Referencias', 'Fuentes bibliográficas que sirvieron de apoyo (mínimo 5 referencias).'],
                ],
            ],
        ];

        foreach ($formatos as $clave => &$formato) {
            $formato['clave'] = $clave;
            $formato['campos'] = collect($formato['campos'])->map(fn ($c, $campo) => [
                'clave' => $campo,
                'etiqueta' => $c[0],
                'ayuda' => $c[1] ?? null,
                'tipo' => $c[2] ?? 'parrafo',
                'solo' => $c[3] ?? null,
                'etiqueta_por_modalidad' => $c[4] ?? null,
            ])->values()->all();
        }

        return $formatos;
    }

    /** Campos de contenido que aplican a una modalidad, con su etiqueta final. */
    public static function camposPara(string $formato, string $modalidad): array
    {
        $definicion = self::definiciones()[$formato] ?? null;
        if (! $definicion) {
            return [];
        }

        return collect($definicion['campos'])
            ->filter(fn ($c) => $c['solo'] === null || in_array($modalidad, $c['solo'], true))
            ->map(fn ($c) => [...$c, 'etiqueta' => $c['etiqueta_por_modalidad'][$modalidad] ?? $c['etiqueta']])
            ->values()->all();
    }

    /**
     * Reglas de validación del formato que corresponde a la modalidad.
     * Todo llega dentro de «formato»: artes, generales, integrantes,
     * contenido y consentimiento.
     */
    public static function reglas(?string $modalidad, bool $artes): array
    {
        $formato = self::paraModalidad($modalidad, $artes);
        if (! $formato) {
            return ['formato' => 'nullable|array'];
        }

        $reglas = [
            'formato' => 'required|array',
            'formato.artes' => 'nullable|boolean',
            'formato.generales.pais' => 'required|string|max:80',
            'formato.generales.nodo' => 'required|string|max:120',
            'formato.generales.institucion' => 'required|string|max:200',
            'formato.integrantes' => 'required|array|min:1|max:10',
            'formato.integrantes.*.email' => 'required|email',
            // Cada integrante: nivel de formación y semestre propios. El tope
            // del semestre depende de su programa (ver erroresDeSemestre).
            'formato.integrantes.*.nivel_formacion' => ['required', Rule::in(self::NIVELES_FORMACION)],
            'formato.integrantes.*.semestre' => 'required|integer|min:1|max:' . max(CatalogoAcademico::SEMESTRES),
            // Cédula colombiana: 10 dígitos. Celular colombiano: 10 dígitos que empiezan por 3.
            'formato.integrantes.*.identificacion' => ['required', 'regex:/^[0-9]{6,10}$/'],
            'formato.integrantes.*.telefono' => ['required', 'regex:/^3[0-9]{9}$/'],
            'formato.integrantes.*.ponente' => 'nullable|boolean',
            'formato.consentimiento' => 'accepted',
        ];
        if ($formato === 'artes') {
            $reglas['formato.generales.subarea'] = ['required', Rule::in(self::SUBAREAS_ARTES)];
        }
        $limite = self::limite($formato, $modalidad);
        $parrafos = [];
        foreach (self::camposPara($formato, $modalidad) as $campo) {
            $reglas['formato.contenido.' . $campo['clave']] = $campo['tipo'] === 'texto'
                ? 'required|string|max:255'
                : 'required|string|min:20|max:' . $limite['caracteres'];
            if ($campo['tipo'] !== 'texto') {
                $parrafos[] = $campo['clave'];
            }
        }
        // Entre todas las respuestas no se puede pasar de la extensión del formato.
        $reglas['formato.contenido'] = ['required', 'array', function (string $atributo, mixed $valor, \Closure $falla) use ($parrafos, $limite) {
            $usados = collect($parrafos)->sum(fn ($clave) => is_string($valor[$clave] ?? null) ? mb_strlen(trim($valor[$clave])) : 0);
            if ($usados > $limite['caracteres']) {
                $falla(sprintf(
                    'Las respuestas suman %s caracteres y el formato permite %s (%d hojas). Resume %s caracteres.',
                    number_format($usados, 0, ',', '.'), number_format($limite['caracteres'], 0, ',', '.'),
                    $limite['hojas'], number_format($usados - $limite['caracteres'], 0, ',', '.'),
                ));
            }
        }];

        return $reglas;
    }

    /** Mensajes de validación con los nombres del formulario. */
    public static function mensajes(?string $modalidad, bool $artes): array
    {
        $mensajes = [
            'formato.required' => 'Diligencia el formato de inscripción de la modalidad.',
            'formato.generales.*.required' => 'Completa este dato del formato.',
            'formato.generales.subarea.required' => 'Elige la subárea de artes.',
            'formato.integrantes.*.nivel_formacion.required' => 'Elige el nivel de formación.',
            'formato.integrantes.*.nivel_formacion.in' => 'Elige un nivel de formación de la lista.',
            'formato.integrantes.*.semestre.required' => 'Elige el semestre.',
            'formato.integrantes.*.semestre.integer' => 'Elige un semestre de la lista.',
            'formato.integrantes.*.semestre.min' => 'Elige un semestre de la lista.',
            'formato.integrantes.*.semestre.max' => 'Elige un semestre de la lista.',
            'formato.integrantes.*.identificacion.required' => 'Escribe el número de identificación.',
            'formato.integrantes.*.identificacion.regex' => 'La identificación debe tener de 6 a 10 dígitos, sin puntos ni espacios.',
            'formato.integrantes.*.telefono.required' => 'Escribe un número de celular.',
            'formato.integrantes.*.telefono.regex' => 'El celular debe tener 10 dígitos y empezar por 3 (ej.: 3001234567).',
            'formato.consentimiento.accepted' => 'Debes aceptar el tratamiento de datos para inscribirte.',
        ];
        $formato = self::paraModalidad($modalidad, $artes);
        $limite = $formato ? self::limite($formato, $modalidad) : null;
        foreach ($formato ? self::camposPara($formato, (string) $modalidad) : [] as $campo) {
            $clave = 'formato.contenido.' . $campo['clave'];
            $mensajes[$clave . '.required'] = "Completa «{$campo['etiqueta']}».";
            $mensajes[$clave . '.min'] = "Desarrolla un poco más «{$campo['etiqueta']}» (al menos 20 caracteres).";
            $mensajes[$clave . '.max'] = "«{$campo['etiqueta']}» supera la extensión del formato (" . number_format($limite['caracteres'], 0, ',', '.') . ' caracteres en total).';
        }

        return $mensajes;
    }

    /**
     * Arma el formato que se guarda con la propuesta. Se guardan también las
     * etiquetas de cada campo, para que lo diligenciado se lea igual aunque el
     * formato oficial cambie en una convocatoria futura.
     *
     * @param  array  $equipo  [['nombre', 'email'], ...] del proyecto
     */
    public static function armar(string $modalidad, array $datos, array $equipo): ?array
    {
        $artes = (bool) ($datos['artes'] ?? false);
        $clave = self::paraModalidad($modalidad, $artes);
        if (! $clave) {
            return null;
        }
        $definicion = self::definiciones()[$clave];
        $porCorreo = collect($datos['integrantes'] ?? [])->keyBy(fn ($i) => mb_strtolower(trim($i['email'] ?? '')));

        return [
            'formato' => $clave,
            'version' => self::VERSION,
            'titulo' => $definicion['titulo'],
            'documento' => $definicion['documento'],
            'categoria' => isset(self::MODALIDADES_INVESTIGACION[$modalidad]) ? self::MODALIDADES_INVESTIGACION[$modalidad] : null,
            'generales' => [
                'pais' => trim($datos['generales']['pais']),
                'nodo' => trim($datos['generales']['nodo']),
                'institucion' => trim($datos['generales']['institucion']),
                'subarea' => $clave === 'artes' ? $datos['generales']['subarea'] : null,
            ],
            'integrantes' => collect($equipo)->map(function ($integrante) use ($porCorreo) {
                $datos = $porCorreo[mb_strtolower($integrante['email'])] ?? [];

                return [
                    'nombre' => $integrante['nombre'],
                    'email' => $integrante['email'],
                    // El programa sale del registro del usuario, no del formulario.
                    'programa' => $integrante['programa'] ?? null,
                    'nivel_formacion' => $datos['nivel_formacion'] ?? null,
                    'semestre' => isset($datos['semestre']) ? (int) $datos['semestre'] : null,
                    'identificacion' => trim((string) ($datos['identificacion'] ?? '')),
                    'telefono' => trim((string) ($datos['telefono'] ?? '')),
                    'ponente' => (bool) ($datos['ponente'] ?? false),
                ];
            })->values()->all(),
            'seccion' => $definicion['seccion'],
            'contenido' => collect(self::camposPara($clave, $modalidad))->map(fn ($c) => [
                'clave' => $c['clave'],
                'etiqueta' => $c['etiqueta'],
                'texto' => trim((string) ($datos['contenido'][$c['clave']] ?? '')),
            ])->values()->all(),
            'consentimiento' => ['aceptado' => true, 'fecha' => now()->toIso8601String()],
        ];
    }

    /**
     * Comprueba que los integrantes diligenciados sean exactamente el equipo
     * del proyecto y que haya entre 1 y 2 ponentes. Devuelve el error o null.
     */
    public static function errorDeIntegrantes(array $datos, array $equipo): ?string
    {
        $enviados = collect($datos['integrantes'] ?? [])->pluck('email')->map(fn ($c) => mb_strtolower(trim((string) $c)))->sort()->values()->all();
        $esperados = collect($equipo)->pluck('email')->map(fn ($c) => mb_strtolower(trim((string) $c)))->sort()->values()->all();
        if ($enviados !== $esperados) {
            return 'Los integrantes del formato no coinciden con el equipo del proyecto. Vuelve a abrir el formulario.';
        }
        $ponentes = collect($datos['integrantes'])->filter(fn ($i) => (bool) ($i['ponente'] ?? false))->count();
        if ($ponentes < 1 || $ponentes > 2) {
            return 'Marca entre 1 y 2 ponentes (máximo 2, según el formato oficial).';
        }

        return null;
    }

    /**
     * El semestre de cada integrante no puede pasar de la duración de su
     * programa (Ingeniería de Sistemas: 10, Enfermería: 9, tecnologías: 6…).
     * Devuelve los errores por campo, listos para withErrors().
     *
     * @param  array  $equipo  [['nombre', 'email', 'programa'], ...] del proyecto
     * @return array<string, string>
     */
    public static function erroresDeSemestre(array $datos, array $equipo): array
    {
        $programas = collect($equipo)->mapWithKeys(fn ($i) => [mb_strtolower(trim((string) $i['email'])) => $i['programa'] ?? null]);
        $errores = [];
        foreach ($datos['integrantes'] ?? [] as $indice => $integrante) {
            $programa = $programas[mb_strtolower(trim((string) ($integrante['email'] ?? '')))] ?? null;
            $tope = CatalogoAcademico::semestresDe($programa);
            if ((int) ($integrante['semestre'] ?? 0) > $tope) {
                $errores["formato.integrantes.{$indice}.semestre"] = $programa
                    ? "{$programa} tiene {$tope} semestres: elige uno del 1 al {$tope}."
                    : "Elige un semestre del 1 al {$tope}.";
            }
        }

        return $errores;
    }
}
