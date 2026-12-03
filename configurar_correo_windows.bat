@echo off
title Configurar correo - Sistema de Semilleros
cd /d "%~dp0"
powershell -NoProfile -ExecutionPolicy Bypass -File "scripts\configurar_correo_gmail.ps1"
echo.
pause
