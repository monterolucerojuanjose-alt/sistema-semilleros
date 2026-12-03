# Subir el Sistema de Semilleros a Hostinger (plan Premium)

El paquete **`sistema-semilleros-hostinger.zip`** (en esta misma carpeta) ya trae todo listo:

- el código con las dependencias de producción (`vendor/`) y la interfaz compilada (`public/build/`), así que **no** hace falta Node ni npm en el servidor;
- los archivos subidos hasta hoy (documentos, imágenes de eventos y certificados);
- `semilleros_hostinger.sql`: la base de datos actual, con los 90 usuarios por carrera, el administrador único y el evento del recorrido;
- `.env.hostinger.example`: la plantilla de configuración, **sin claves**.

Ya se probó en modo producción: todos los roles entran, todas las pantallas cargan, los archivos se ven y el `.env` no queda expuesto.

> Donde dice `<dominio>` va tu dominio (por ejemplo `semilleros.com`) y donde dice `<usuario>` el usuario de hosting (`u123456789`).
> Las contraseñas de la base y del correo las escribes tú directamente en hPanel o en el `.env`; no se las pases a nadie por chat.

---

## 1. Ajustar PHP (hPanel → Avanzado → Configuración de PHP)

1. **Versión de PHP: 8.2 o 8.3.**
2. En **Extensiones PHP**, que estén activas: `gd`, `zip`, `fileinfo`, `mbstring`, `pdo_mysql`, `bcmath`, `intl`.
3. En **Opciones de PHP**: `upload_max_filesize = 64M`, `post_max_size = 64M`, `max_execution_time = 300`, `memory_limit = 512M` (para las tesis de hasta 50 MB).

## 2. Crear la base de datos (hPanel → Bases de datos → Bases de datos MySQL)

1. Crea una base y un usuario. Anota los nombres (llevan el prefijo `u123456789_`) y la contraseña.
2. Entra a **phpMyAdmin** de esa base → **Importar** → elige `semilleros_hostinger.sql` (sácalo antes del zip en tu PC) → **Continuar**.
3. Deben quedar 29 tablas, y `users` con 138 registros.

## 3. Subir los archivos (hPanel → Archivos → Administrador de archivos)

1. Abre la carpeta `domains/<dominio>/` (la que contiene `public_html`).
2. Sube `sistema-semilleros-hostinger.zip`, haz clic derecho en él → **Extraer**.
   Debe quedar la carpeta `domains/<dominio>/sistema-semilleros/`.
3. Borra del servidor el zip y el archivo `semilleros_hostinger.sql` (ya está importado).

## 4. Conectar el dominio y configurar (por SSH)

Activa el acceso en **hPanel → Avanzado → Acceso SSH**. Ahí aparecen el comando de conexión y la contraseña; conéctate desde PowerShell:

```powershell
ssh -p 65002 <usuario>@<ip-del-servidor>
```

Y en el servidor, uno por uno:

```bash
cd ~/domains/<dominio>

# El dominio muestra la carpeta public/ del proyecto (el resto del código queda fuera de internet)
mv public_html public_html_respaldo
ln -s sistema-semilleros/public public_html

cd sistema-semilleros
cp .env.hostinger.example .env
nano .env        # completa APP_URL, DB_DATABASE, DB_USERNAME y DB_PASSWORD; guarda con Ctrl+O, Enter, Ctrl+X

php -v           # debe decir 8.2 o superior (si no, usa /opt/alt/php82/usr/bin/php en lugar de php)
php artisan key:generate --force
ln -sfn ../storage/app/public public/storage   # «php artisan storage:link» no funciona: Hostinger desactiva symlink() en PHP
php artisan migrate --force          # debe decir «Nothing to migrate»
php artisan optimize
chmod -R 775 storage bootstrap/cache
```

## 5. Tareas automáticas (hPanel → Avanzado → Cron Jobs)

Crea **un** cron que corra **cada minuto** (`* * * * *`) con este comando:

```
/usr/bin/php /home/<usuario>/domains/<dominio>/sistema-semilleros/artisan schedule:run
```

Con eso funcionan solos:
- la emisión de certificados al terminar cada evento (cada 5 minutos);
- el rechazo de las propuestas vencidas;
- el envío de correos y notificaciones en cola.

## 6. Certificado SSL (hPanel → Seguridad → SSL)

Instala el SSL gratuito para el dominio y activa **Forzar HTTPS**. `APP_URL` en el `.env` debe empezar por `https://`.

## 7. Probar

Abre `https://<dominio>` y entra con las cuentas de [Usuarios_de_prueba.md](../demo_exposicion/Usuarios_de_prueba.md)
(administrador, un coordinador, un tutor, un estudiante y un jurado). Si algo falla, el detalle queda en
`sistema-semilleros/storage/logs/` (el sitio nunca muestra el error técnico al visitante).

---

## Estado actual (instalado el 2 de diciembre de 2026)

- Dirección: **https://planetary-chocolate-okapi-89.hostingersite.com** (dominio temporal de Hostinger, con SSL).
- Servidor: `~/domains/planetary-chocolate-okapi-89.hostingersite.com/sistema-semilleros`. `public_html` es un enlace a su carpeta `public`,
  y la página por defecto de Hostinger quedó en `public_html_respaldo`.
- Base de datos: `u950502843_semilleros`. Para cambiar su contraseña: hPanel → Bases de datos, y después correr
  `despliegue_hostinger\poner_clave_base_de_datos.ps1` y `php artisan optimize` en el servidor.
- Acceso SSH desde este PC con la llave `~/.ssh/hostinger_semilleros` (alias `ssh hostinger-semilleros`).
  Se puede borrar en hPanel → Avanzado → Acceso SSH → Claves SSH.
- Hostinger desactiva `proc_open`, `exec` y `symlink` en PHP. Por eso las tareas programadas usan `Schedule::call`
  (ver `routes/console.php`) y el enlace de `storage` se crea con `ln -s`.

## Importante

- **Contraseñas públicas:** las cuentas de prueba usan contraseñas conocidas (`admin123`, `Semilleros2026`). Ya en internet,
  cualquiera que las sepa puede entrar. **Después de la exposición cambia la contraseña del administrador** (Perfil → Contraseña)
  o desactiva las cuentas de prueba.
- **Correos:** el `.env` deja `MAIL_MAILER=log`, así que no sale ningún correo, porque los usuarios de prueba tienen direcciones
  @umariana.edu.co inventadas. Para enviar correos reales, crea un buzón en hPanel → Correos y cambia los datos `MAIL_` del `.env`
  como indica la plantilla. Después corre `php artisan optimize`.
- **Pagos:** quedan en modo de pruebas (`PAGOS_DEMO=true`), sin dinero real.
- **Para actualizar después:** sube los archivos cambiados (si cambiaste pantallas, sube también `public/build/`) y corre
  `php artisan migrate --force && php artisan optimize`.

### Si no puedes usar SSH

Extrae el zip **dentro de `public_html`** y mueve el contenido de `public_html/sistema-semilleros/` un nivel arriba,
de modo que `artisan` quede en `public_html/artisan`. El `.htaccess` incluido envía todo a `public/` y bloquea `.env`
y las carpetas internas. Crea el `.env` con el Administrador de archivos.

Para `key:generate`, `storage:link`, `migrate --force` y `optimize`, crea un cron temporal que ejecute cada comando una vez,
por ejemplo `/usr/bin/php /home/<usuario>/domains/<dominio>/public_html/artisan storage:link`. Bórralo apenas corra.

La opción por SSH es más segura y es la recomendada.
