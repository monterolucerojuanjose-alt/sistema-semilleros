#!/bin/bash
# Prepara el escenario de la prueba de usabilidad (coordinador y jurado).
# Se puede ejecutar varias veces: deja el escenario como nuevo.
cd "$(dirname "$0")" || exit 1
if [ -x /opt/homebrew/bin/brew ]; then
    eval "$(/opt/homebrew/bin/brew shellenv)"
    brew services start mariadb >/dev/null 2>&1
    sleep 3
fi
php artisan storage:link >/dev/null 2>&1
php artisan db:seed --class=PruebaUsabilidadSeeder --force
echo
echo "Ahora inicie el sistema con ./iniciar.sh y abra http://127.0.0.1:8000"
echo "Puede cerrar esta ventana."
