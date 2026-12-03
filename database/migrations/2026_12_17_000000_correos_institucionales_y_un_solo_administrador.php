<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Todas las cuentas usan el correo institucional (@umariana.edu.co) y el
 * sistema tiene UN solo administrador.
 *
 *  - Los correos de otros dominios pasan a la misma parte local con el
 *    dominio institucional (p. ej. carlos.ruiz@docente.edu →
 *    carlos.ruiz@umariana.edu.co). Si ya existe, se agrega un número.
 *  - El administrador principal queda como admin@umariana.edu.co; los demás
 *    administradores se unifican en él (sus certificados emitidos y avisos
 *    enviados pasan al principal) y su cuenta se elimina.
 */
return new class extends Migration
{
    private const DOMINIO = '@umariana.edu.co';

    public function up(): void
    {
        DB::transaction(function () {
            $rolAdmin = DB::table('roles')->where('name', 'Administrador')->value('id');
            $admins = $rolAdmin ? DB::table('model_has_roles')->where('role_id', $rolAdmin)->orderBy('model_id')->pluck('model_id') : collect();

            if ($admins->count() > 1) {
                $principal = $admins->first();
                foreach ($admins->slice(1) as $otro) {
                    DB::table('certificates')->where('emitido_por', $otro)->update(['emitido_por' => $principal]);
                    DB::table('eventos')->where('creado_por', $otro)->update(['creado_por' => $principal]);
                    DB::table('notificaciones')->where('remitente_id', $otro)->update(['remitente_id' => $principal]);
                    DB::table('notificaciones')->where('usuario_id', $otro)->delete();
                    DB::table('sessions')->where('user_id', $otro)->delete();
                    DB::table('model_has_roles')->where('model_id', $otro)->delete();
                    DB::table('users')->where('id', $otro)->delete();
                }
            }

            $usuarios = DB::table('users')->where('email', 'not like', '%' . self::DOMINIO)->get(['id', 'email']);
            foreach ($usuarios as $u) {
                $local = strtolower(strstr($u->email, '@', true) ?: $u->email);
                if ($admins->isNotEmpty() && $u->id === $admins->first()) {
                    $local = 'admin';
                }
                $nuevo = $local . self::DOMINIO;
                for ($n = 2; DB::table('users')->where('email', $nuevo)->where('id', '!=', $u->id)->exists(); $n++) {
                    $nuevo = "{$local}{$n}" . self::DOMINIO;
                }
                DB::table('users')->where('id', $u->id)->update(['email' => $nuevo]);
            }
        });
    }

    public function down(): void
    {
        // Corrección de datos: no se deshace (hay copia en backups/).
    }
};
