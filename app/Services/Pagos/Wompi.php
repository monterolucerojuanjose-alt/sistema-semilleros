<?php

namespace App\Services\Pagos;

use App\Models\Pago;

/**
 * Integración con la pasarela Wompi.
 *
 * Dos firmas criptográficas (SHA-256), ambas según la documentación oficial:
 *
 *  1. Firma de integridad del checkout: garantiza que nadie cambie el monto o
 *     la referencia en el navegador antes de pagar.
 *        SHA256(referencia + montoEnCentavos + moneda + secretoDeIntegridad)
 *
 *  2. Checksum de los eventos (webhook): garantiza que el aviso de pago lo
 *     envió Wompi y no alguien que conoce la dirección del webhook.
 *        SHA256(valores de signature.properties + timestamp + secretoDeEventos)
 */
class Wompi
{
    public function configurada(): bool
    {
        return filled(config('services.wompi.public_key'))
            && filled(config('services.wompi.integrity_secret'))
            && filled(config('services.wompi.events_secret'));
    }

    /**
     * Secreto con el que se validan los avisos de pago. En modo demostración
     * (PAGOS_DEMO=true) sin secreto de Wompi se usa la APP_KEY del sistema.
     */
    public function secretoEventos(): string
    {
        $secreto = (string) config('services.wompi.events_secret');
        if ($secreto !== '') {
            return $secreto;
        }

        return config('services.pagos.demo') ? (string) config('app.key') : '';
    }

    /** «test» (llaves pub_test_, sin dinero real) o «prod». */
    public function entorno(): string
    {
        return str_starts_with((string) config('services.wompi.public_key'), 'pub_prod_') ? 'prod' : 'test';
    }

    /** API de Wompi según el entorno de las llaves. */
    public function urlApi(): string
    {
        return $this->entorno() === 'prod' ? 'https://production.wompi.co/v1' : 'https://sandbox.wompi.co/v1';
    }

    /**
     * Consulta el comercio dueño de la llave pública (solo usa la llave
     * PÚBLICA; los secretos nunca salen del servidor).
     *
     * @return array{ok: bool, nombre?: string, mensaje?: string}
     */
    public function consultarComercio(): array
    {
        try {
            $respuesta = \Illuminate\Support\Facades\Http::timeout(10)->acceptJson()
                ->get($this->urlApi() . '/merchants/' . config('services.wompi.public_key'));
        } catch (\Throwable $e) {
            return ['ok' => false, 'mensaje' => 'No se pudo conectar con Wompi: ' . $e->getMessage()];
        }

        if (! $respuesta->successful()) {
            return ['ok' => false, 'mensaje' => "Wompi rechazó la llave pública (HTTP {$respuesta->status()})."];
        }

        return ['ok' => true, 'nombre' => (string) ($respuesta->json('data.name') ?? $respuesta->json('data.legal_name') ?? 'Comercio')];
    }

    /** Dirección del checkout de Wompi para pagar esta orden. */
    public function urlCheckout(Pago $pago, string $urlRetorno): string
    {
        $centavos = $pago->montoEnCentavos();
        $firma = hash('sha256', $pago->referencia . $centavos . $pago->moneda . config('services.wompi.integrity_secret'));

        return config('services.wompi.checkout_url') . '?' . http_build_query([
            'public-key' => config('services.wompi.public_key'),
            'currency' => $pago->moneda,
            'amount-in-cents' => $centavos,
            'reference' => $pago->referencia,
            'signature:integrity' => $firma,
            'redirect-url' => $urlRetorno,
        ]);
    }

    /** ¿El evento del webhook viene firmado por Wompi? */
    public function firmaValida(array $evento): bool
    {
        $secreto = $this->secretoEventos();
        $propiedades = data_get($evento, 'signature.properties');
        $recibido = (string) data_get($evento, 'signature.checksum', '');
        $timestamp = data_get($evento, 'timestamp');

        if (! filled($secreto) || ! is_array($propiedades) || $recibido === '' || $timestamp === null) {
            return false;
        }

        return hash_equals(strtolower($this->checksum($evento, $propiedades, $timestamp, $secreto)), strtolower($recibido));
    }

    /** Calcula el checksum (también lo usa el simulador de pagos). */
    public function checksum(array $evento, array $propiedades, $timestamp, string $secreto): string
    {
        $cadena = '';
        foreach ($propiedades as $ruta) {
            // Las rutas vienen como «transaction.id», relativas a «data».
            $cadena .= (string) data_get($evento, 'data.' . $ruta, '');
        }

        return hash('sha256', $cadena . $timestamp . $secreto);
    }
}
