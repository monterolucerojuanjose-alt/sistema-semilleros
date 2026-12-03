<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_verification_screen_can_be_rendered(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get('/verify-email');

        $response->assertStatus(200);
    }

    public function test_email_can_be_verified(): void
    {
        $user = User::factory()->unverified()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $response = $this->actingAs($user)->get($verificationUrl);

        Event::assertDispatched(Verified::class);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
    }

    public function test_email_is_not_verified_with_invalid_hash(): void
    {
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('wrong-email')]
        );

        $this->actingAs($user)->get($verificationUrl);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_resending_keeps_the_original_90_minute_deadline(): void
    {
        Notification::fake();
        $inicio = now()->startOfSecond();
        $this->travelTo($inicio);
        $usuario = User::factory()->unverified()->create();
        $vencimiento = $inicio->copy()->addMinutes(90);
        $enlaceOriginal = (new VerifyEmail)->toMail($usuario)->actionUrl;

        $this->assertTrue($usuario->vencimientoVerificacionCorreo()->equalTo($vencimiento));
        $this->travelTo($inicio->copy()->addMinutes(75));
        $this->actingAs($usuario)->post(route('verification.send'))
            ->assertSessionHas('status', 'verification-link-sent');

        $reenvio = Notification::sent($usuario, VerifyEmail::class)->sole();
        $this->assertSame($enlaceOriginal, $reenvio->toMail($usuario)->actionUrl);
        $this->get($enlaceOriginal)->assertRedirect(route('dashboard', absolute: false).'?verified=1');
        $this->assertTrue($usuario->fresh()->hasVerifiedEmail());
    }

    public function test_expired_verification_cannot_be_completed_or_resent(): void
    {
        Notification::fake();
        $inicio = now()->startOfSecond();
        $this->travelTo($inicio);
        $usuario = User::factory()->unverified()->create();
        $enlaceConFirmaVigente = URL::temporarySignedRoute(
            'verification.verify',
            $inicio->copy()->addHours(3),
            ['id' => $usuario->id, 'hash' => sha1($usuario->email)]
        );

        $this->travelTo($inicio->copy()->addMinutes(90));
        $this->actingAs($usuario)->get($enlaceConFirmaVigente)->assertRedirect(route('verification.notice'));
        $this->post(route('verification.send'))->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertInertia(fn ($page) => $page
            ->where('plazoVencido', true)
            ->where('minutosParaVerificar', 90)
        );
        Notification::assertNothingSent();
        $this->assertFalse($usuario->fresh()->hasVerifiedEmail());
    }
}
