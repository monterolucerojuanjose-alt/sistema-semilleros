<?php

namespace App\Support;

/**
 * Límite de tamaño de los documentos del proyecto (entregas y
 * retroalimentación del tutor). Son tesis y trabajos de grado, así que se
 * permite hasta 50 MB.
 *
 * Ojo: PHP también debe aceptarlo (upload_max_filesize y post_max_size).
 * En XAMPP está en C:\xampp\php\php.ini y en el servidor en public/.user.ini.
 */
final class Archivos
{
    public const MAX_MB = 50;

    public const MAX_KB = self::MAX_MB * 1024;

    /** Reglas de validación de un documento del proyecto. */
    public static function reglasDocumento(bool $obligatorio = true): array
    {
        return [$obligatorio ? 'required' : 'nullable', 'file', 'mimes:pdf,doc,docx', 'max:' . self::MAX_KB];
    }

    public static function mensajeTamano(): string
    {
        return 'El archivo pesa más de ' . self::MAX_MB . ' MB. Comprímelo o divídelo e inténtalo de nuevo.';
    }
}
