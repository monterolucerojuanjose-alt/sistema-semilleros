# Crea en Hostinger las cuentas de los jurados, activas (correo confirmado) y
# con la contraseña que escribas aquí. La contraseña no se muestra en pantalla
# ni queda en ningún archivo: viaja cifrada por SSH al servidor.
$jurados = @(
    @{ nombre = 'Favio Nicolas Rosero Rodríguez';   email = 'favio.rosero@umariana.edu.co' },
    @{ nombre = 'Giovanni Albeiro Hernández Pantoja'; email = 'giovanni.hernandez@umariana.edu.co' },
    @{ nombre = 'Hector Alfonso Oliva Rojas';       email = 'hector.oliva@umariana.edu.co' },
    @{ nombre = 'John Erick Ortíz Guzmán';          email = 'john.ortiz@umariana.edu.co' },
    @{ nombre = 'Juan Carlos Portilla Salas';       email = 'juan.portilla@umariana.edu.co' }
)

function Leer-Clave([string]$texto) {
    $segura = Read-Host $texto -AsSecureString
    $ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($segura)
    try { return [Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr) }
    finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr) }
}

Write-Host "Se crearán 5 jurados (Facultad de Ingeniería, Ingeniería de Sistemas) con la misma contraseña inicial."
$clave = Leer-Clave "Contraseña para los jurados (mínimo 8 caracteres)"
$repetida = Leer-Clave "Repite la contraseña"
if ($clave -ne $repetida) { Write-Host "Las contraseñas no coinciden. No se creó nada." -ForegroundColor Red; exit 1 }
if ($clave.Length -lt 8) { Write-Host "La contraseña debe tener al menos 8 caracteres. No se creó nada." -ForegroundColor Red; exit 1 }

$datos = @{ clave = $clave; jurados = $jurados } | ConvertTo-Json -Compress -Depth 4
$datos64 = [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($datos))
$clave = $null; $repetida = $null; $datos = $null

$php = @'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$entrada = json_decode(base64_decode(trim(stream_get_contents(STDIN))), true);
Spatie\Permission\Models\Role::findOrCreate('Jurado');
foreach ($entrada['jurados'] as $j) {
    $u = App\Models\User::firstOrNew(['email' => $j['email']]);
    $nuevo = ! $u->exists;
    $u->name = $j['nombre'];
    $u->facultad = 'Ingeniería';
    $u->programa = 'Ingeniería de Sistemas';
    $u->estado = 'activo';
    $u->password = Illuminate\Support\Facades\Hash::make($entrada['clave']);
    $u->forceFill(['email_verified_at' => now()])->save();
    $u->syncRoles(['Jurado']);
    echo ($nuevo ? 'Creado:     ' : 'Actualizado: '), $u->name, ' <', $u->email, '>', PHP_EOL;
}
echo 'Jurados en el sistema: ', App\Models\User::role('Jurado')->count(), PHP_EOL;
'@
$b64 = [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($php))

$remoto = "cd ~/domains/planetary-chocolate-okapi-89.hostingersite.com/sistema-semilleros && echo $b64 | base64 -d > ~/crear_jurados.php && php ~/crear_jurados.php; rm -f ~/crear_jurados.php"
$datos64 | ssh hostinger-semilleros $remoto
$datos64 = $null
