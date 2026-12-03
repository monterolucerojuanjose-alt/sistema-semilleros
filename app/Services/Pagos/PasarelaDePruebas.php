<?php

namespace App\Services\Pagos;

use App\Models\Pago;
use Illuminate\Support\Str;

/**
 * Pasarela de PRUEBAS (modo demostración, sin dinero real).
 *
 * Sirve para probar y exponer el flujo completo de pagos sin depender de que
 * Wompi apruebe la cuenta del comercio. Reproduce lo que hace la pasarela
 * real: arma el aviso de pago (webhook) con el MISMO formato y la MISMA firma
 * SHA-256 de Wompi y lo procesa con el mismo código del webhook. A partir de
 * ahí el sistema hace exactamente lo de producción: valida la firma, el monto
 * y la moneda, bloquea la orden, verifica el cupo, confirma la inscripción y
 * envía la notificación y el correo.
 *
 * Se activa con PAGOS_DEMO=true en el .env. Si Wompi está configurado, gana
 * Wompi (dinero real o sandbox oficial).
 *
 * Tarjetas y celulares de prueba (los mismos que usa el sandbox de Wompi):
 *   4242 4242 4242 4242  → aprobada        3991111111 (Nequi) → aprobado
 *   4111 1111 1111 1111  → rechazada       3992222222 (Nequi) → rechazado
 */
class PasarelaDePruebas
{
    public const TARJETAS = [
        '4242424242424242' => 'APPROVED',
        '4111111111111111' => 'DECLINED',
    ];

    public const NEQUI = [
        '3991111111' => 'APPROVED',
        '3992222222' => 'DECLINED',
    ];

    public function __construct(private Wompi $wompi, private ConfirmacionPagos $confirmacion)
    {
    }

    public function activa(): bool
    {
        return (bool) config('services.pagos.demo') && ! $this->wompi->configurada();
    }

    /**
     * Resultado según el medio de pago de prueba, o null si el dato no es de prueba
     * (así nunca se procesa una tarjeta real).
     */
    public function resultadoPara(string $metodo, ?string $dato): ?string
    {
        $dato = preg_replace('/\D/', '', (string) $dato);

        return match ($metodo) {
            'CARD' => self::TARJETAS[$dato] ?? null,
            'NEQUI' => self::NEQUI[$dato] ?? null,
            'PSE' => 'APPROVED',
            default => null,
        };
    }

    /**
     * Procesa un aviso firmado como Wompi y devuelve el resultado.
     *
     * @return array{codigo: int, resultado: string}
     */
    public function notificar(Pago $pago, string $estado, string $metodo = 'CARD'): array
    {
        $evento = [
            'event' => 'transaction.updated',
            'data' => ['transaction' => [
                'id' => 'DEMO-' . Str::upper(Str::random(12)),
                'status' => strtoupper($estado),
                'amount_in_cents' => $pago->montoEnCentavos(),
                'currency' => $pago->moneda,
                'reference' => $pago->referencia,
                'payment_method_type' => $metodo,
                'created_at' => now()->toIso8601String(),
                'finalized_at' => now()->toIso8601String(),
            ]],
            'environment' => 'demo',
            'timestamp' => time(),
            'signature' => ['properties' => ['transaction.id', 'transaction.status', 'transaction.amount_in_cents']],
        ];
        $evento['signature']['checksum'] = $this->wompi->checksum($evento, $evento['signature']['properties'], $evento['timestamp'], $this->wompi->secretoEventos());

        // Se procesa con el MISMO código que atiende el webhook de la pasarela
        // real (PagoController::webhookWompi): firma, monto, cupo, transacción.
        [$codigo, $resultado] = $this->confirmacion->procesarEventoWompi($evento);

        return ['codigo' => $codigo, 'resultado' => $resultado];
    }
}
