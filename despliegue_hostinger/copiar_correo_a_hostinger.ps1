# Copia la configuración de correo (Gmail) del .env de este PC al .env del
# servidor de Hostinger, por SSH. Las claves no se muestran en pantalla ni se
# guardan en ningún otro archivo. Al final envía un correo de prueba a tu
# propio buzón (la dirección MAIL_FROM_ADDRESS) para comprobar que funciona.
#
# El comando remoto no lleva comillas a propósito: Windows PowerShell 5.1 las
# pierde al pasarlas a ssh. Todo viaja en base64 y los datos por la entrada.
$proyecto = Split-Path -Parent $PSScriptRoot
$lineas = Get-Content (Join-Path $proyecto '.env') -Encoding UTF8 | Where-Object { $_ -match '^MAIL_(MAILER|HOST|PORT|USERNAME|PASSWORD|ENCRYPTION|FROM_ADDRESS|FROM_NAME)=' }
if (-not ($lineas -match '^MAIL_PASSWORD=.+')) {
    Write-Host "El .env de este PC no tiene MAIL_PASSWORD. Ejecuta primero configurar_correo_windows.bat." -ForegroundColor Red
    exit 1
}
$datos = [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes(($lineas -join "`n")))

$php = @'
<?php
$nuevas = [];
foreach (preg_split('/\R/', base64_decode(trim(stream_get_contents(STDIN)))) as $l) {
    if (preg_match('/^(MAIL_[A-Z_]+)=/', $l, $m)) { $nuevas[$m[1]] = $l; }
}
$env = file_get_contents('.env');
foreach ($nuevas as $clave => $linea) {
    $patron = '/^' . $clave . '=.*$/m';
    $env = preg_match($patron, $env) ? preg_replace_callback($patron, fn () => $linea, $env) : rtrim($env) . "\n" . $linea . "\n";
}
file_put_contents('.env', $env);
echo "Configuracion de correo copiada (" . count($nuevas) . " valores).\n";
'@
$b64 = [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($php))

$remoto = "cd ~/domains/planetary-chocolate-okapi-89.hostingersite.com/sistema-semilleros && echo $b64 | base64 -d > ~/copiar_correo.php && php ~/copiar_correo.php; rm -f ~/copiar_correo.php; php artisan optimize > /dev/null && php artisan correo:probar"
$datos | ssh hostinger-semilleros $remoto
