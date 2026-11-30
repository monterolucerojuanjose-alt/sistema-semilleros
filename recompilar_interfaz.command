#!/bin/bash
# Doble clic: vuelve a compilar la interfaz (después de cambiar archivos .vue).
# El sistema puede seguir abierto; basta con recargar la página en el navegador.
cd "$(dirname "$0")" || exit 1
[ -x /opt/homebrew/bin/brew ] && eval "$(/opt/homebrew/bin/brew shellenv)"
rm -f public/hot
echo "==> Compilando la interfaz..."
if npm run build; then
    echo ""; echo "LISTO: recargue la página en el celular o en el navegador."
else
    echo ""; echo "ERROR al compilar. Revise el mensaje de arriba."
fi
read -r -p "Presione Enter para cerrar esta ventana" _
