# =============================================================================
# Configura la pasarela de pagos Wompi del Sistema de Semilleros.
#
# Las llaves se escriben aquí, en tu PC, y solo se guardan en el archivo .env
# del proyecto (que NO se sube a GitHub: está en .gitignore). Nadie más las ve.
#
# Qué necesitas antes de ejecutarlo:
#   1. Una cuenta de comercio en https://comercios.wompi.co
#   2. En el panel: Desarrolladores -> Programación (o «Llaves»). Copia:
#        - Llave pública ............ pub_test_...   (o pub_prod_...)
#        - Secreto de integridad .... test_integrity_...
#        - Secreto de eventos ....... test_events_...
#      Usa primero las de PRUEBAS («test»): no mueven dinero real.
#
# Para desactivar Wompi (volver al enlace manual del coordinador): ejecuta
# este script y responde «D» en la primera pregunta.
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

function Read-Secreto([string]$mensaje) {
    $seguro = Read-Host $mensaje -AsSecureString
    $ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($seguro)
    try { return ([Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr)).Trim() }
    finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr) }
}

Write-Host ''
Write-Host '=== Configurar Wompi - Sistema de Semilleros ===' -ForegroundColor Cyan
$modo = Read-Host '¿Configurar Wompi (W) o desactivarlo (D)? [W/D]'

$texto = [IO.File]::ReadAllText($envFile)
Copy-Item $envFile "$envFile.antes_de_wompi" -Force

if ($modo -match '^[Dd]') {
    $texto = Set-EnvValue $texto 'WOMPI_PUBLIC_KEY' ''
    $texto = Set-EnvValue $texto 'WOMPI_INTEGRITY_SECRET' ''
    [IO.File]::WriteAllText($envFile, $texto, (New-Object Text.UTF8Encoding $false))
    Push-Location $proyecto; php artisan config:clear | Out-Null; Pop-Location
    Write-Host 'Listo: «Pagar» vuelve a usar el enlace manual del coordinador.' -ForegroundColor Green
    exit 0
}

$publica = (Read-Host 'Llave pública (pub_test_... o pub_prod_...)').Trim()
if ($publica -notmatch '^pub_(test|prod)_\S+$') { Write-Host 'La llave pública debe empezar por pub_test_ o pub_prod_.' -ForegroundColor Red; exit 1 }
$entorno = if ($publica -like 'pub_test_*') { 'test' } else { 'prod' }

$integridad = Read-Secreto 'Secreto de integridad (no se muestra al escribir)'
$eventos    = Read-Secreto 'Secreto de eventos (no se muestra al escribir)'
if ($integridad.Length -lt 10 -or $eventos.Length -lt 10) { Write-Host 'Los secretos parecen incompletos. Cópialos de nuevo del panel de Wompi.' -ForegroundColor Red; exit 1 }
if ($integridad -notlike "${entorno}_integrity_*") { Write-Host "Aviso: el secreto de integridad normalmente empieza por ${entorno}_integrity_. Revísalo si el pago falla." -ForegroundColor Yellow }
if ($eventos -notlike "${entorno}_events_*") { Write-Host "Aviso: el secreto de eventos normalmente empieza por ${entorno}_events_. Revísalo si los pagos no se confirman." -ForegroundColor Yellow }

$texto = Set-EnvValue $texto 'WOMPI_PUBLIC_KEY'       $publica
$texto = Set-EnvValue $texto 'WOMPI_INTEGRITY_SECRET' $integridad
$texto = Set-EnvValue $texto 'WOMPI_EVENTS_SECRET'    $eventos
[IO.File]::WriteAllText($envFile, $texto, (New-Object Text.UTF8Encoding $false))
$integridad = $null; $eventos = $null

Push-Location $proyecto
php artisan config:clear | Out-Null
Write-Host ''
Write-Host 'Comprobando las llaves con Wompi ...'
php artisan wompi:verificar
$ok = $LASTEXITCODE -eq 0
Pop-Location

if ($ok) {
    Write-Host ''
    Write-Host 'Wompi quedó configurado. La copia anterior del .env está en .env.antes_de_wompi' -ForegroundColor Green
} else {
    Write-Host ''
    Write-Host 'Algo no cuadró (arriba está el detalle). Puedes volver a ejecutar este script.' -ForegroundColor Red
}
