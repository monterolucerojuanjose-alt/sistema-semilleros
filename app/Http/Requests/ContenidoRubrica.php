<?php

namespace App\Http\Requests;

use Illuminate\Validation\Validator;

final class ContenidoRubrica
{
    public static function reglas(string $prefijo = ''): array
    {
        return [
            $prefijo.'nombre' => 'required|string|max:255',
            $prefijo.'descripcion' => 'required|string|max:2000',
            $prefijo.'criterios' => 'required|array|list|min:1',
            $prefijo.'criterios.*' => 'required|array:criterio,peso,puntaje_maximo',
            $prefijo.'criterios.*.criterio' => 'required|string|max:255',
            $prefijo.'criterios.*.peso' => 'required|numeric|decimal:0,2|min:0.01|max:100',
            $prefijo.'criterios.*.puntaje_maximo' => 'required|integer|min:1|max:10',
        ];
    }

    public static function validarPesos(Validator $validator, string $campo): void
    {
        if ($validator->errors()->get($campo) || $validator->errors()->get($campo.'.*')) {
            return;
        }

        $criterios = data_get($validator->getData(), $campo);
        if (! is_array($criterios)) {
            return;
        }

        $total = array_sum(array_map(fn ($criterio) => (int) round((float) $criterio['peso'] * 100), $criterios));
        if ($total !== 10000) {
            $validator->errors()->add($campo, 'Los criterios deben sumar 100%. Total actual: '.($total / 100).'%.');
        }
    }
}
