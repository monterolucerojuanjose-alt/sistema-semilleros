@echo off
title Configurar Wompi - Sistema de Semilleros
cd /d "%~dp0"
powershell -NoProfile -ExecutionPolicy Bypass -File "scripts\configurar_wompi.ps1"
echo.
pause
