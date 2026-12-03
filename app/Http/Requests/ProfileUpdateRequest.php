<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\CatalogoAcademico;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Reglas de validación que se aplican a la petición.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),

                // Corrección de los jurados: si la persona CAMBIA su correo, el
                // nuevo debe ser institucional. Así nadie puede registrarse con
                // @umariana.edu.co y luego pasarse a un correo externo. Las
                // cuentas antiguas con otro dominio pueden seguir guardando su
                // perfil mientras no cambien el correo.
                function (string $atributo, mixed $valor, \Closure $falla) {
                    $cambio = mb_strtolower((string) $valor) !== mb_strtolower((string) $this->user()->email);
                    if ($cambio && ! CatalogoAcademico::esCorreoInstitucional($valor)) {
                        $falla('El nuevo correo debe ser institucional (' . CatalogoAcademico::DOMINIO_INSTITUCIONAL . ').');
                    }
                },
            ],
        ];
    }
}
