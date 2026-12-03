# Crea (o actualiza) en Hostinger los usuarios de una lista JSON, activos
# (correo confirmado) y con la contraseña inicial que escribas aquí.
#   powershell -ExecutionPolicy Bypass -File crear_usuarios.ps1 coordinadores.json
# La lista: { "rol": "Coordinador", "usuarios": [ { "nombre", "email", "facultad", "programa" }, ... ] }
# La contraseña no se muestra ni se guarda: viaja cifrada por SSH al servidor.
param([Parameter(Mandatory = $true)][string]$Archivo)

$ruta = if ([IO.Path]::IsPathRooted($Archivo)) { $Archivo } else { Join-Path $PSScriptRoot $Archivo }
if (-not (Test-Path $ruta)) { Write-Host "No existe el archivo $ruta" -ForegroundColor Red; exit 1 }
$lista = [IO.File]::ReadAllBytes($ruta)

function Leer-Clave([string]$texto) {
    $segura = Read-Host $texto -AsSecureString
    $ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($segura)
    try { return [Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr) }
    finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr) }
}

Write-Host "Lista: $ruta"
$clave = Leer-Clave "Contraseña inicial para estos usuarios (mínimo 8 caracteres)"
$repetida = Leer-Clave "Repite la contraseña"
if ($clave -ne $repetida) { Write-Host "Las contraseñas no coinciden. No se creó nada." -ForegroundColor Red; exit 1 }
if ($clave.Length -lt 8) { Write-Host "La contraseña debe tener al menos 8 caracteres. No se creó nada." -ForegroundColor Red; exit 1 }

# Una sola línea de entrada: contraseña y lista, cada una en base64, separadas por «.».
$entrada = [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($clave)) + '.' + [Convert]::ToBase64String($lista)
$clave = $null; $repetida = $null

$php = @'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
[$clave64, $lista64] = explode('.', trim(stream_get_contents(STDIN)), 2);
$clave = base64_decode($clave64);
$datos = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', base64_decode($lista64)), true);
$rol = $datos['rol'] ?? null;
if (! in_array($rol, ['Coordinador', 'Docente/Tutor', 'Jurado', 'Estudiante'], true)) { exit("Rol no válido en la lista.\n"); }
// Opcional (solo estudiantes): inscribir a cada uno en el semillero de su carrera.
$inscribir = $rol === 'Estudiante' && ! empty($datos['inscribir_en_semillero']);
// Antes de crear nada, se comprueba toda la lista.
foreach ($datos['usuarios'] as $u) {
    if (! str_ends_with(mb_strtolower($u['email']), '@umariana.edu.co')) { exit("Correo no institucional: {$u['email']}. No se creó nada.\n"); }
    if (! in_array($u['programa'], App\Support\CatalogoAcademico::programasDe($u['facultad']), true)) { exit("Programa no válido: {$u['programa']} ({$u['facultad']}). No se creó nada.\n"); }
    // Un correo que ya existe con otro rol no se toca (no se convierte un coordinador en estudiante).
    $existente = App\Models\User::where('email', mb_strtolower(trim($u['email'])))->first();
    if ($existente && $existente->roles->pluck('name')->diff([$rol])->isNotEmpty()) { exit("El correo {$u['email']} ya existe con otro rol. No se creó nada.\n"); }
    if ($inscribir) {
        $n = App\Models\Semillero::where('programa', $u['programa'])->count();
        if ($n !== 1) { exit("{$u['programa']} tiene {$n} semilleros (se esperaba 1). No se creó nada.\n"); }
    }
}
Spatie\Permission\Models\Role::findOrCreate($rol);
foreach ($datos['usuarios'] as $u) {
    $usuario = App\Models\User::firstOrNew(['email' => mb_strtolower(trim($u['email']))]);
    $nuevo = ! $usuario->exists;
    $usuario->name = trim($u['nombre']);
    $usuario->facultad = $u['facultad'];
    $usuario->programa = $u['programa'];
    $usuario->estado = 'activo';
    $usuario->password = Illuminate\Support\Facades\Hash::make($clave);
    $usuario->forceFill(['email_verified_at' => now()])->save();
    $usuario->syncRoles([$rol]);
    echo ($nuevo ? 'Creado:      ' : 'Actualizado: '), $usuario->name, ' <', $usuario->email, '> · ', $usuario->programa, PHP_EOL;
    if ($inscribir) {
        $semillero = App\Models\Semillero::where('programa', $u['programa'])->first();
        $otro = $usuario->semillerosAprobados()->where('semilleros.id', '!=', $semillero->id)->value('nombre');
        if ($otro) {
            echo "             No se inscribió: ya está en «{$otro}» (un estudiante solo puede estar en un semillero).", PHP_EOL;
        } else {
            $semillero->usuarios()->syncWithoutDetaching([$usuario->id => ['rol_en_semillero' => 'estudiante', 'estado_solicitud' => 'aprobado', 'fecha' => now()]]);
            echo "             Inscrito en «{$semillero->nombre}»", PHP_EOL;
        }
    }
}
echo "Usuarios con rol {$rol}: ", App\Models\User::role($rol)->count(), PHP_EOL;
'@
$b64 = [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($php))

$remoto = "cd ~/domains/planetary-chocolate-okapi-89.hostingersite.com/sistema-semilleros && echo $b64 | base64 -d > ~/crear_usuarios.php && php ~/crear_usuarios.php; rm -f ~/crear_usuarios.php"
$entrada | ssh hostinger-semilleros $remoto
$entrada = $null
