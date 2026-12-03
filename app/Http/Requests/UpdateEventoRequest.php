<?php

namespace App\Http\Requests;

use Illuminate\Support\Carbon;

class UpdateEventoRequest extends StoreEventoRequest
{
    public function rules(): array
    {
        $reglas = $this->reglasEvento();
        if (! $this->has('rubrica')) {
            return $reglas;
        }

        $rubrica = ContenidoRubrica::reglas('rubrica.');
        $rubrica['rubrica.criterios'] = 'sometimes|'.$rubrica['rubrica.criterios'];

        return $reglas + [
            'rubrica' => 'required|array:id,nombre,descripcion,criterios',
            'rubrica.id' => 'sometimes|required|integer',
            ...$rubrica,
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['fecha_inicio', 'fecha_fin'] as $campo) {
            $guardada = $this->route('evento')->{$campo};
            // El formulario muestra minutos. Si el campo no cambió,
            // conserva también los segundos de los eventos existentes.
            if ($guardada && $this->input($campo) === $guardada->format('Y-m-d\TH:i')) {
                $this->merge([$campo => $guardada->toDateTimeString()]);
            }
        }
        if (! $this->has('fecha_fin') && ($fin = $this->route('evento')->fecha_fin)) {
            $this->merge(['fecha_fin' => $fin->toDateTimeString()]);
        }
    }

    protected function reglaHoraVigente(string $campo): array
    {
        $guardada = $this->route('evento')->{$campo};
        $nueva = $this->input($campo);

        if ($guardada && is_string($nueva) && filled($nueva)) {
            try {
                if (Carbon::parse($nueva)->equalTo($guardada)) {
                    return [];
                }
            } catch (\Carbon\Exceptions\InvalidFormatException) {
                // La regla «date» informa si la fecha no se reconoce.
            }
        }

        return parent::reglaHoraVigente($campo);
    }
}
