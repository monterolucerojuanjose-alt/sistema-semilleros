#!/bin/bash
# Doble clic: deja el sistema disponible en la red Wi-Fi para abrirlo desde el celular.
# El celular debe estar conectado a la MISMA red Wi-Fi que este computador.
cd "$(dirname "$0")" || exit 1
if [ -x /opt/homebrew/bin/brew ]; then
    eval "$(/opt/homebrew/bin/brew shellenv)"
    brew services start mariadb >/dev/null 2>&1
fi

echo "==> Deteniendo el sistema si ya estaba abierto..."
for PUERTO in 8000 5173; do
    PIDS=$(lsof -ti tcp:$PUERTO 2>/dev/null)
    [ -n "$PIDS" ] && kill $PIDS 2>/dev/null
done
sleep 2
rm -f public/hot

echo "==> Preparando la interfaz (puede tardar un minuto)..."
npm run build >/dev/null 2>&1 || { echo "ERROR al compilar la interfaz (npm run build)"; read -r -p "Enter para cerrar"; exit 1; }
php artisan storage:link >/dev/null 2>&1

IP=$(ipconfig getifaddr en0 2>/dev/null)
[ -z "$IP" ] && IP=$(ipconfig getifaddr en1 2>/dev/null)
[ -z "$IP" ] && IP=$(ifconfig | awk '/inet / && $2 != "127.0.0.1" {print $2; exit}')
echo "http://$IP:8000/login" > direccion_celular.txt

echo ""
echo "=================================================================="
echo "  ABRA EN EL CELULAR (misma red Wi-Fi):"
echo ""
echo "      http://$IP:8000/login"
echo ""
echo "  Si el Mac pregunta si permite conexiones entrantes a 'php',"
echo "  haga clic en PERMITIR."
echo "  No cierre esta ventana mientras dure la prueba (Ctrl+C la detiene)."
echo "=================================================================="
echo ""
( sleep 3; open "http://$IP:8000/login" ) &
php artisan serve --host=0.0.0.0 --port=8000
