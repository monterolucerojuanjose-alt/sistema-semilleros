<?php

use App\Services\EmisionCertificadosEventos;
use App\Services\VencimientoPropuestas;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Certificados automáticos de los eventos: al terminar un evento, cada
 * propuesta aprobada y evaluada recibe su certificado con el logo de la
 * universidad. Ver App\Services\EmisionCertificadosEventos.
 */
Artisan::command('certificados:emitir-eventos', function (EmisionCertificadosEventos $emision) {
    $emitidos = $emision->emitirPendientes();
    $this->info($emitidos === 0
        ? 'No hay certificados pendientes por emitir.'
        : "Se emitieron {$emitidos} certificado(s).");
})->purpose('Emite los certificados de los eventos que ya terminaron');

/*
 * Comprueba la configuración de Wompi: que estén las tres llaves, que Wompi
 * reconozca la llave pública y qué dirección de webhook registrar en su panel.
 * Lo ejecuta configurar_wompi_windows.bat al terminar.
 */
Artisan::command('wompi:verificar', function (\App\Services\Pagos\Wompi $wompi) {
    $faltan = collect(['public_key' => 'WOMPI_PUBLIC_KEY', 'integrity_secret' => 'WOMPI_INTEGRITY_SECRET', 'events_secret' => 'WOMPI_EVENTS_SECRET'])
        ->filter(fn ($env, $clave) => ! filled(config("services.wompi.{$clave}")))
        ->values();
    if ($faltan->isNotEmpty()) {
        $this->error('Faltan en el .env: ' . $faltan->implode(', ') . '. Ejecuta configurar_wompi_windows.bat.');

        return 1;
    }

    $this->line('Entorno: ' . ($wompi->entorno() === 'test' ? 'PRUEBAS (sin dinero real)' : 'PRODUCCIÓN (dinero real)'));

    $comercio = $wompi->consultarComercio();
    if (! $comercio['ok']) {
        $this->error($comercio['mensaje']);

        return 1;
    }
    $this->info("✓ Wompi reconoce la llave pública. Comercio: {$comercio['nombre']}");

    $webhook = route('webhooks.pagos.wompi');
    $this->newLine();
    $this->line('En el panel de Wompi (Desarrolladores → URL de eventos) registra:');
    $this->line("  {$webhook}");
    if (preg_match('#^https?://(127\.0\.0\.1|localhost)#', $webhook)) {
        $this->warn('Esa dirección es local: Wompi no puede llegar a ella desde internet. Para recibir');
        $this->warn('los avisos de pago usa una dirección pública (servidor real o un túnel) y pon esa');
        $this->warn('dirección en APP_URL. Mientras tanto, «php artisan pagos:simular» confirma pagos de prueba.');
    }

    return 0;
})->purpose('Comprueba las llaves de Wompi y muestra la URL del webhook');

/*
 * Simulador de la pasarela (para pruebas y la exposición): envía al webhook un
 * aviso de pago FIRMADO igual que Wompi, con la referencia de una orden real.
 * Así se ve el flujo completo (firma → transacción → inscripción confirmada →
 * notificación y correo) sin necesitar llaves de Wompi ni pagar de verdad.
 *   php artisan pagos:simular SEM-12-ABCDEFGHIJ
 *   php artisan pagos:simular SEM-12-ABCDEFGHIJ --estado=DECLINED
 */
Artisan::command('pagos:simular {referencia} {--estado=APPROVED}', function (string $referencia) {
    $wompi = app(\App\Services\Pagos\Wompi::class);
    if ($wompi->secretoEventos() === '') {
        $this->error('Configura WOMPI_EVENTS_SECRET o activa PAGOS_DEMO=true en el .env.');

        return 1;
    }

    $pago = \App\Models\Pago::where('referencia', $referencia)->first();
    if (! $pago) {
        $this->error("No existe una orden de pago con la referencia {$referencia}.");

        return 1;
    }

    $respuesta = app(\App\Services\Pagos\PasarelaDePruebas::class)->notificar($pago, strtoupper($this->option('estado')));

    $this->info("Aviso de pago procesado → HTTP {$respuesta['codigo']}: {$respuesta['resultado']}");
    $this->line('Estado de la inscripción: ' . ($pago->participante->fresh()->estado_pago ?? 'sin pago'));
})->purpose('Simula el aviso de pago de la pasarela para una orden');

// Revisión cada 5 minutos. Requiere «php artisan schedule:work» corriendo
// (iniciar_sistema_windows.bat lo arranca junto con el servidor).
Schedule::call(fn () => Artisan::call('certificados:emitir-eventos'))
    ->name('certificados:emitir-eventos')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('propuestas:rechazar-vencidas', function (VencimientoPropuestas $vencimiento) {
    $this->info('Propuestas rechazadas por vencimiento: ' . $vencimiento->rechazarPendientes());
})->purpose('Rechaza las propuestas pendientes de eventos que ya empezaron');

Schedule::call(fn () => Artisan::call('propuestas:rechazar-vencidas'))
    ->name('propuestas:rechazar-vencidas')->everyMinute()->withoutOverlapping();

// Cola de trabajos (QUEUE_CONNECTION=database): los correos de cambio de
// estado de las inscripciones se encolan y antes nunca salían, porque no había
// ningún «queue:work» corriendo. Cada minuto se procesa lo pendiente y se para.
Schedule::call(fn () => Artisan::call('queue:work', ['--stop-when-empty' => true, '--tries' => 3, '--max-time' => 50]))
    ->name('queue:work')->everyMinute()->withoutOverlapping();

// Las tareas se ejecutan con Schedule::call (dentro del mismo proceso) y no con
// Schedule::command, porque Hostinger desactiva proc_open y exec: con
// Schedule::command el cron corría pero ninguna tarea llegaba a ejecutarse.

/*
 * Envía un correo de prueba con la configuración actual (por defecto a la
 * dirección remitente) y muestra el error exacto si el servidor de correo
 * lo rechaza. Uso: php artisan correo:probar [destino]
 */
Artisan::command('correo:probar {destino?}', function () {
    $destino = $this->argument('destino') ?: config('mail.from.address');
    $this->line('Transporte: ' . config('mail.default') . ' · servidor: ' . config('mail.mailers.smtp.host') . ':' . config('mail.mailers.smtp.port'));
    try {
        \Illuminate\Support\Facades\Mail::raw(
            'Correo de prueba del Sistema de Semilleros. Si lees esto, el envío de correos funciona.',
            fn ($m) => $m->to($destino)->subject('Prueba de correo - Sistema de Semilleros')
        );
    } catch (\Throwable $e) {
        $this->error('No se pudo enviar: ' . $e->getMessage());

        return 1;
    }
    $this->info(config('mail.default') === 'log'
        ? 'MAIL_MAILER=log: el correo solo se guardó en el registro, no salió.'
        : "Correo de prueba enviado a {$destino}.");

    return 0;
})->purpose('Envía un correo de prueba con la configuración actual');
