@echo off
title Reiniciar datos de la demo
cd /d "%~dp0"

echo Este script deja la base semilleros_expo como estaba antes del ensayo:
echo se borra todo lo que se hizo en la demo (propuestas, notas, certificados nuevos).
echo La base semilleros_db (instalacion anterior) NO se toca.
echo.
pause

tasklist /FI "IMAGENAME eq mysqld.exe" | find /I "mysqld.exe" >nul
if errorlevel 1 (
    echo Iniciando MySQL de XAMPP...
    start "" /B "C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini" --standalone
    timeout /t 5 /nobreak >nul
)

"C:\xampp\mysql\bin\mysql.exe" -u root -e "DROP DATABASE IF EXISTS semilleros_expo; CREATE DATABASE semilleros_expo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
"C:\xampp\mysql\bin\mysql.exe" --default-character-set=utf8mb4 -u root semilleros_expo < "backups\semilleros_expo_inicial.sql"
if errorlevel 1 (
    echo ERROR: no se pudo restaurar la base.
    pause
    exit /b 1
)

del /q "storage\app\public\proyectos_eventos\*.pdf" 2>nul
php artisan optimize:clear >nul

echo.
echo Listo. La demo quedo como nueva. Si el sistema estaba abierto, recarga el navegador
echo y vuelve a iniciar sesion.
pause
