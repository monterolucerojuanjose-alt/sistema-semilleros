<?php

namespace App\Http\Requests;

use App\Support\CatalogoAcademico;
use App\Support\CatalogosEvento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEventoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(['Administrador', 'Coordinador']) ?? false;
    }

    public function rules(): array
    {
        return [
            ...$this->reglasEvento(exigeModalidades: true),
            'rubrica' => 'required|array:nombre,descripcion,criterios',
            ...ContenidoRubrica::reglas('rubrica.'),
        ];
    }

    protected function reglasEvento(bool $exigeModalidades = false): array
    {
        return [
            'titulo' => 'required|string|max:255',
            'descripcion' => 'required|string|max:5000',
            'imagen' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:5120',
            'precio' => ['exclude_with:modalidades_participacion', 'sometimes', 'required', 'numeric', 'decimal:0,2', 'between:0,99999999.99'],
            'modalidades_participacion' => [
                ...($exigeModalidades ? [] : ['sometimes']),
                'required', 'array', 'list', 'min:1', 'max:' . self::MAX_MODALIDADES,
            ],
            'modalidades_participacion.*' => ['required', 'array:modalidad,precio,enlace_pago'],
            // Además del catálogo institucional, el coordinador puede agregar
            // modalidades propias del evento: por eso es texto libre (máx. 150).
            'modalidades_participacion.*.modalidad' => ['required', 'string', 'min:3', 'max:150', 'distinct:ignore_case'],
            'modalidades_participacion.*.precio' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,99999999.99'],
            'modalidades_participacion.*.enlace_pago' => ['nullable', 'string', 'max:2048', 'url:https'],
            'fecha_inicio' => ['bail', 'required', 'date', ...$this->reglaHoraVigente('fecha_inicio')],
            'fecha_fin' => ['bail', 'nullable', 'date', 'after_or_equal:fecha_inicio', ...$this->reglaHoraVigente('fecha_fin')],
            'ubicacion' => 'nullable|string|max:255',
            'cupo_maximo' => 'nullable|integer|min:1',
            // Nota con la que se aprueba el proyecto en ESTE evento (sobre 100).
            'nota_aprobatoria' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'between:1,100'],
            'estado' => 'sometimes|nullable|in:activo,inactivo,finalizado',
            'alcance_facultades' => ['sometimes', 'required', Rule::in(['todas', 'seleccionadas'])],
            'facultades_permitidas' => ['exclude_unless:alcance_facultades,seleccionadas', 'required', 'array', 'list', 'min:1'],
            'facultades_permitidas.*' => ['required', 'string', 'distinct', Rule::in(CatalogoAcademico::facultades())],
        ];
    }

    /** Máximo de modalidades por evento (catálogo + propias). */
    public const MAX_MODALIDADES = 20;

    /**
     * El selector trabaja con precisión de minutos. Se permite programar
     * desde el minuto actual en la zona horaria del sistema.
     */
    protected function reglaHoraVigente(string $campo): array
    {
        return ['after_or_equal:'.now()->startOfMinute()->toDateTimeString()];
    }

    public function after(): array
    {
        return [fn ($validator) => ContenidoRubrica::validarPesos($validator, 'rubrica.criterios')];
    }

    public function messages(): array
    {
        return [
            'titulo.required' => 'El título del evento es obligatorio.',
            'descripcion.required' => 'La descripción del evento es obligatoria.',
            'modalidades_participacion.required' => 'Selecciona al menos una modalidad de participación.',
            'modalidades_participacion.max' => 'Un evento puede tener hasta ' . self::MAX_MODALIDADES . ' modalidades.',
            'modalidades_participacion.*.modalidad.required' => 'Escribe el nombre de la modalidad.',
            'modalidades_participacion.*.modalidad.min' => 'El nombre de la modalidad debe tener al menos 3 caracteres.',
            'modalidades_participacion.*.modalidad.max' => 'El nombre de la modalidad puede tener hasta 150 caracteres.',
            'modalidades_participacion.*.modalidad.distinct' => 'Cada modalidad se puede seleccionar una sola vez.',
            'modalidades_participacion.*.precio.numeric' => 'Ingresa un precio válido.',
            'modalidades_participacion.*.precio.between' => 'El precio debe estar entre 0 y 99.999.999,99 COP.',
            'modalidades_participacion.*.precio.decimal' => 'El precio puede tener hasta dos decimales.',
            'modalidades_participacion.*.enlace_pago.url' => 'Ingresa un enlace de pago válido que comience por https://.',
            'modalidades_participacion.*.enlace_pago.max' => 'El enlace puede tener hasta 2048 caracteres.',
            'fecha_inicio.required' => 'La fecha de inicio es obligatoria.',
            'fecha_inicio.date' => 'La fecha de inicio no es una fecha válida.',
            'fecha_inicio.after_or_equal' => 'La fecha y hora de inicio deben ser iguales o posteriores a la hora actual.',
            'nota_aprobatoria.required' => 'Indica la nota mínima para aprobar.',
            'nota_aprobatoria.numeric' => 'La nota mínima debe ser un número.',
            'nota_aprobatoria.between' => 'La nota mínima debe estar entre 1 y 100.',
            'nota_aprobatoria.decimal' => 'La nota mínima puede tener hasta dos decimales.',
            'fecha_fin.date' => 'La fecha de fin no es una fecha válida.',
            'fecha_fin.after_or_equal' => 'La fecha y hora de fin deben ser iguales o posteriores al inicio y, si cambias el fin, a la hora actual.',
            'cupo_maximo.integer' => 'El cupo máximo debe ser un número entero.',
            'cupo_maximo.min' => 'El cupo máximo debe ser mayor que 0.',
            'estado.in' => 'El estado debe ser: activo, inactivo o finalizado.',
            'imagen.image' => 'El archivo debe ser una imagen válida.',
            'imagen.mimes' => 'La imagen debe ser JPG, PNG o WEBP.',
            'imagen.max' => 'La imagen no puede pesar más de 5 MB.',
            'facultades_permitidas.required' => 'Selecciona al menos una facultad.',
            'facultades_permitidas.*.in' => 'Una de las facultades seleccionadas no es válida.',
            'rubrica.required' => 'Crea la rúbrica de evaluación del evento.',
            'rubrica.nombre.required' => 'Escribe el nombre de la rúbrica.',
            'rubrica.descripcion.required' => 'Escribe las instrucciones de evaluación.',
            'rubrica.criterios.required' => 'Agrega al menos un criterio.',
        ];
    }
}
