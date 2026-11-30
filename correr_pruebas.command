#!/bin/bash
# Ejecuta las dos suites de pruebas del sistema y guarda la salida en
# resultados_pruebas/. No modifica la base de datos real: la suite de
# usabilidad corre sobre la copia semilleros_db_test.
cd "$(dirname "$0")" || exit 1
if [ -x /opt/homebrew/bin/brew ]; then
    eval "$(/opt/homebrew/bin/brew shellenv)"
    brew services start mariadb >/dev/null 2>&1
    sleep 3
fi
mkdir -p resultados_pruebas
{
  echo "Fecha: $(date '+%Y-%m-%d %H:%M:%S %Z')"
  echo "Equipo: $(sw_vers -productName 2>/dev/null) $(sw_vers -productVersion 2>/dev/null)"
  php -v | head -1
  (mysql --version 2>/dev/null || mariadb --version 2>/dev/null) | head -1
} > resultados_pruebas/entorno.txt 2>&1

echo "==> 1/3 Preparando la copia de la base de datos para pruebas..."
bash scripts/preparar-base-pruebas.sh > resultados_pruebas/preparar_base.txt 2>&1
echo "    codigo de salida: $?" | tee -a resultados_pruebas/preparar_base.txt

echo "==> 2/3 Suite por historia de usuario (usabilidad)..."
php vendor/bin/phpunit -c phpunit.usabilidad.xml --testdox --colors=never \
    --log-junit resultados_pruebas/usabilidad.xml > resultados_pruebas/usabilidad.txt 2>&1
echo "    codigo de salida: $?" | tee -a resultados_pruebas/usabilidad.txt
tail -8 resultados_pruebas/usabilidad.txt

echo "==> 3/3 Suite principal (autenticacion, perfil, eventos, proyectos)..."
php vendor/bin/phpunit --testdox --colors=never \
    --log-junit resultados_pruebas/principal.xml > resultados_pruebas/principal.txt 2>&1
echo "    codigo de salida: $?" | tee -a resultados_pruebas/principal.txt
tail -8 resultados_pruebas/principal.txt

echo
echo "LISTO. Los resultados quedaron en la carpeta resultados_pruebas."
echo "Ya puedes volver al chat de Claude."
