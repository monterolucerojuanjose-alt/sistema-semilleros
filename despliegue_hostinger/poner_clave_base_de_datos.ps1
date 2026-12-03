# Pide la contraseña de la base de datos de Hostinger (sin mostrarla) y la
# escribe en el .env del servidor por SSH. La contraseña viaja por el canal
# cifrado de SSH y no queda en el historial ni en ningún archivo de este PC.
$segura = Read-Host "Contraseña de la base de datos u950502843_semilleros" -AsSecureString
$ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($segura)
try {
    $clave = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr)
} finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr)
}

$php = @'
$clave = rtrim(stream_get_contents(STDIN), "\r\n");
$archivo = '.env';
if (strpos($clave, "'") === false) {
    $valor = "'" . $clave . "'";
} else {
    $valor = '"' . addcslashes($clave, "\\\"$") . '"';
}
$env = preg_replace('/^DB_PASSWORD=.*$/m', 'DB_PASSWORD=' . str_replace(['\\', '$'], ['\\\\', '\\$'], $valor), file_get_contents($archivo));
file_put_contents($archivo, $env);
echo "Clave guardada en el .env del servidor.\n";
'@
$b64 = [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($php))

$clave | ssh hostinger-semilleros "cd ~/domains/planetary-chocolate-okapi-89.hostingersite.com/sistema-semilleros && php -r 'eval(base64_decode(\`"$b64\`"));' && php artisan db:show --counts 2>&1 | head -5"
$clave = $null
