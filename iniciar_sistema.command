#!/bin/bash
# Doble clic: arranca el sistema y abre el navegador en la pantalla de inicio de sesión.
cd "$(dirname "$0")" || exit 1
( sleep 8; open "http://127.0.0.1:8000/login" ) &
./iniciar.sh
