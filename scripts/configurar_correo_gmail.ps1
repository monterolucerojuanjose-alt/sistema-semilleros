# =============================================================================
# Configura el envío REAL de correos del Sistema de Semilleros con Gmail.
#
# Lo usan: el correo de verificación al registrarse y el de «¿Olvidaste tu
# contraseña?». Sin esta configuración los correos solo se guardan en
# storage/logs/laravel.log (MAIL_MAILER=log).
#
# Qué necesitas antes de ejecutarlo:
#   1. Una cuenta de Gmail con verificación en dos pasos activada.
#   2. Una «contraseña de aplicación» de 16 letras, creada en
#      https://myaccount.google.com/apppasswords
#
# La contraseña se escribe aquí, en tu PC, y solo se guarda en el archivo .env
# del proyecto (que NO se sube a GitHub: está en .gitignore).
#
# Para volver a guardar los correos en el registro: ejecuta este script y
# responde «L» en la primera pregunta.
# =============================================================================

$ErrorActionPreference = 'Stop'
$proyecto = Split-Path -Parent $PSScriptRoot
$envFile  = Join-Path $proyecto '.env'

function Set-EnvValue([string]$texto, [string]$clave, [string]$valor) {
    $linea = "$clave=$valor"
    if ($texto -match "(?m)^$([regex]::Escape($clave))=.*$") {
        return [regex]::Replace($texto, "(?m)^$([regex]::Escape($clave))=.*$", [System.Text.RegularExpressions.MatchEvaluator]{ param($m) $linea })
    }
    return $texto.TrimEnd() + "`r`n$linea`r`n"
}

Write-Host ''
Write-Host '=== Configurar correo del Sistema de Semilleros ===' -ForegroundColor Cyan
$modo = Read-Host '¿Usar Gmail (G) o volver a guardar los correos en el registro (L)? [G/L]'

$texto = [IO.File]::ReadAllText($envFile)

if ($modo -match '^[Ll]') {
    $texto = Set-EnvValue $texto 'MAIL_MAILER' 'log'
    [IO.File]::WriteAllText($envFile, $texto, (New-Object Text.UTF8Encoding $false))
    Push-Location $proyecto; php artisan config:clear | Out-Null; Pop-Location
    Write-Host 'Listo: los correos se guardan en storage\logs\laravel.log' -ForegroundColor Green
    exit 0
}

$gmail = Read-Host 'Correo de Gmail que enviará los mensajes (ej. sistema.semilleros@gmail.com)'
if ($gmail -notmatch '^[^@\s]+@gmail\.com$') { Write-Host 'Debe ser una dirección @gmail.com.' -ForegroundColor Red; exit 1 }

$seguro = Read-Host 'Contraseña de aplicación de 16 letras (no se muestra al escribir)' -AsSecureString
$ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($seguro)
try { $clave = ([Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr)) -replace '\s', '' }
finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr) }
if ($clave.Length -ne 16) { Write-Host 'La contraseña de aplicación debe tener 16 letras.' -ForegroundColor Red; exit 1 }

# Copia de seguridad del .env antes de tocarlo
Copy-Item $envFile "$envFile.antes_de_correo" -Force

$texto = Set-EnvValue $texto 'MAIL_MAILER'       'smtp'
$texto = Set-EnvValue $texto 'MAIL_HOST'         'smtp.gmail.com'
$texto = Set-EnvValue $texto 'MAIL_PORT'         '587'
$texto = Set-EnvValue $texto 'MAIL_USERNAME'     $gmail
$texto = Set-EnvValue $texto 'MAIL_PASSWORD'     $clave
$texto = Set-EnvValue $texto 'MAIL_ENCRYPTION'   'tls'
$texto = Set-EnvValue $texto 'MAIL_FROM_ADDRESS' "`"$gmail`""
$texto = Set-EnvValue $texto 'MAIL_FROM_NAME'    '"Sistema de Semilleros"'
[IO.File]::WriteAllText($envFile, $texto, (New-Object Text.UTF8Encoding $false))
$clave = $null

Push-Location $proyecto
php artisan config:clear | Out-Null

$destino = Read-Host '¿A qué correo envío una prueba? (Enter = el mismo Gmail)'
if ([string]::IsNullOrWhiteSpace($destino)) { $destino = $gmail }

Write-Host "Enviando correo de prueba a $destino ..."
php artisan correo:probar $destino
$ok = $LASTEXITCODE -eq 0
Pop-Location

if ($ok) {
    Write-Host 'Listo. Revisa la bandeja de entrada (y la carpeta Spam).' -ForegroundColor Green
} else {
    Write-Host 'No se pudo enviar. Revisa la contraseña de aplicación y vuelve a ejecutar el script.' -ForegroundColor Red
    Write-Host "Tu .env anterior quedó guardado en .env.antes_de_correo"
}
