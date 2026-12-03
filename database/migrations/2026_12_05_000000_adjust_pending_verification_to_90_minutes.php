<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->ajustarVencimientos(-30);
    }

    public function down(): void
    {
        $this->ajustarVencimientos(30);
    }

    private function ajustarVencimientos(int $minutos): void
    {
        DB::transaction(function () use ($minutos) {
            DB::table('users')
                ->select('id', 'email_verification_expires_at')
                ->whereNull('email_verified_at')
                ->whereNotNull('email_verification_expires_at')
                ->chunkById(500, function ($usuarios) use ($minutos) {
                    foreach ($usuarios as $usuario) {
                        DB::table('users')
                            ->where('id', $usuario->id)
                            ->whereNull('email_verified_at')
                            ->where('email_verification_expires_at', $usuario->email_verification_expires_at)
                            ->update([
                                'email_verification_expires_at' => Carbon::parse($usuario->email_verification_expires_at)->addMinutes($minutos),
                            ]);
                    }
                });
        });
    }
};
