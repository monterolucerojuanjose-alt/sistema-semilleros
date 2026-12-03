@echo off
title Sistema de Semilleros
cd /d "%~dp0"

echo Iniciando MariaDB (XAMPP)...
tasklist /FI "IMAGENAME eq mysqld.exe" | find /I "mysqld.exe" >nul
if errorlevel 1 (
    start "" /B "C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini" --standalone
    timeout /t 5 /nobreak >nul
) else (
    echo MariaDB ya estaba en ejecucion.
)

echo Iniciando el programador de tareas (certificados automaticos de eventos)...
start "Programador de tareas - Semilleros" /MIN php artisan schedule:work

echo Abriendo el navegador en http://127.0.0.1:8000/login ...
start "" "http://127.0.0.1:8000/login"

echo.
echo Sistema corriendo. NO cierres esta ventana durante la exposicion.
echo (La interfaz ya esta compilada; si cambias archivos .vue ejecuta: npm run build)
echo.
php artisan serve --host=127.0.0.1 --port=8000
pause
