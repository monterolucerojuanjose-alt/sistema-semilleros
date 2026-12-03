# Sistema de Gestión de Semilleros de Investigación

Aplicación web para administrar semilleros de investigación, gestionar proyectos y sus versiones, presentar propuestas a eventos, calificar con rúbricas y emitir certificados verificables.

[Guía de exposición](docs/GUIA_EXPOSICION.md) · [Mapa técnico, tablas y flujos](docs/MAPA_TECNICO.md)

## Tecnologías

| Capa | Tecnología |
|---|---|
| Backend | Laravel 12 (PHP 8.2 o superior) |
| Frontend | Vue 3 + Inertia.js |
| Estilos | Tailwind CSS 3 |
| Build | Vite 5 |
| Base de datos | MySQL 8 / MariaDB 10.4+ |
| Autenticación y roles | Laravel Breeze + Spatie Laravel Permission |
| Reportes | maatwebsite/excel (Excel) y barryvdh/laravel-dompdf (PDF) |

> En desarrollo no se necesita Apache ni Nginx: se usa el servidor integrado de Laravel (`php artisan serve`) junto al servidor de desarrollo de Vite.

## Requisitos

- PHP 8.2 o superior de la serie 8, con las extensiones `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `curl`, `gd`, `zip`, `bcmath` y `fileinfo`
- Composer 2
- Node.js >= 18 y npm
- Un servidor MySQL o MariaDB

## Instalación

### 1. Dependencias

```bash
composer install
npm install
```

### 2. Variables de entorno

```bash
cp .env.example .env
php artisan key:generate
```

Ajuste la conexión a la base de datos en `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=semilleros_db
DB_USERNAME=root
DB_PASSWORD=
```

Por defecto los correos se escriben en `storage/logs` (`MAIL_MAILER=log`). Para enviarlos de verdad configure las variables `MAIL_*` con su proveedor SMTP.

### 3. Base de datos

Cree la base de datos:

```sql
CREATE DATABASE semilleros_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Cree las tablas y los roles del sistema. La instalación queda **en blanco**: sin semilleros, proyectos ni usuarios de ejemplo, lista para configurarse.

```bash
php artisan migrate --seed
```

Cree el primer administrador (el comando pide nombre, correo y contraseña):

```bash
php artisan semilleros:crear-administrador
```

Con esa cuenta se inicia sesión y se configura todo desde la aplicación: usuarios y roles, semilleros, eventos y rúbricas. Los estudiantes también pueden registrarse por su cuenta desde la pantalla de inicio de sesión.

### 4. Enlace de almacenamiento público

```bash
php artisan storage:link
```

### 5. Verificar la instalación

```bash
php artisan db:check       # comprueba la conexión y muestra estadísticas
php artisan sistema:estado # estado general del sistema
```

## Datos de demostración (opcional)

Para ver el sistema funcionando con datos de ejemplo (semilleros, proyectos, eventos, rúbricas, evaluaciones, certificados y notificaciones), cárguelos **sobre una base de datos de pruebas**:

```bash
php artisan db:seed --class=DatosDemostracionSeeder
```

Crea un usuario por cada rol:

| Rol | Correo | Contraseña |
|---|---|---|
| Administrador | `admin@umariana.edu.co` | Ver [Usuarios de prueba](demo_exposicion/Usuarios_de_prueba.md) |
| Coordinador | `coordinador.rol@umariana.edu.co` | `password` |
| Docente/Tutor | `tutor.rol@umariana.edu.co` | `password` |
| Estudiante | `estudiante.rol@umariana.edu.co` | `password` |
| Jurado | `jurado.rol@umariana.edu.co` | `password` |

y además `admin@semilleros.edu` (contraseña `admin123`). Estas contraseñas son públicas: no cargue estos datos en una instalación real.

## Ejecución

**Windows con XAMPP.** `iniciar_sistema_windows.bat` inicia MariaDB si hace falta, el programador de tareas y el servidor de Laravel. La interfaz se carga desde los archivos ya compilados.

Durante el desarrollo con recarga de Vue se puede ejecutar Vite junto al servidor de Laravel.

**macOS (doble clic):** `iniciar_sistema.command` (también `abrir_en_celular.command` para verlo desde el celular y `recompilar_interfaz.command` tras cambiar archivos `.vue`).

**macOS / Linux (terminal)**

```bash
./iniciar.sh
```

**Manual** (dos terminales):

```bash
php artisan serve    # backend  -> http://127.0.0.1:8000
```

```bash
npm run dev          # frontend -> http://localhost:5173
```

La aplicación queda disponible en **http://127.0.0.1:8000**.

`php artisan schedule:work` ejecuta las tareas periódicas en local. Las propuestas vencidas y la cola se revisan cada minuto. La emisión automática de certificados se revisa cada cinco minutos.

Para un despliegue en producción se compilan los assets en lugar de usar el servidor de Vite:

```bash
npm run build
```

## Estructura del proyecto

```
app/
  Console/Commands/    Comandos artisan propios del sistema
  Exports/             Exportaciones a Excel (maatwebsite/excel)
  Http/Controllers/    Controladores por módulo
  Jobs/                Envío de correos en cola
  Mail/                Plantillas de correo
  Models/              Modelos Eloquent
  Observers/           Avisos asociados con cambios en los modelos
  Policies/            Reglas de autorización
  Services/            Emisión automática, vencimiento de propuestas, alertas y pagos
  Support/             Utilidades compartidas (catálogos de eventos, textos y recursos de los PDF)
database/
  migrations/          Migraciones del esquema
  seeders/             Datos iniciales y de demostración
resources/
  js/Pages/            Vistas Vue por módulo (Inertia)
  js/Components/       Componentes reutilizables
  js/Layouts/          Plantillas de página
  views/               Plantillas Blade para PDF y correo
routes/
  web.php              Rutas de la aplicación
  auth.php             Rutas de autenticación
  console.php          Comandos y tareas periódicas
docs/                  Documentación técnica, anexos de la tesis y manual de usuario
scripts/               Respaldos (backup-semilleros.sh) y preparación de la base de pruebas
tests/                 Pruebas unitarias, de funcionalidad y de usabilidad
```

## Módulos

1. **Usuarios y roles** — autenticación y control de acceso por roles (Administrador, Coordinador, Docente/Tutor, Estudiante, Jurado) con Spatie Laravel Permission.
2. **Semilleros** — coordinación asigna al tutor y a los integrantes. El estudiante trabaja en **Mi Semillero** y el tutor revisa desde **Mis Semilleros**.
3. **Proyectos** — trabajo individual o en equipo con historial de entregas. Al postularse a un evento, el sistema adjunta la versión más reciente del proyecto.
4. **Eventos e inscripciones** — convocatorias por facultad, modalidades y tarifas. Coordinación admite o rechaza propuestas por programa. Las pendientes vencen al comenzar el evento.
5. **Evaluaciones** — rúbricas con criterios ponderados y notas sobre 100. Durante el evento califican los evaluadores asignados. Cuando hay dos evaluadores, el resultado final es el promedio.
6. **Certificados** — emisión automática para las propuestas admitidas y evaluadas al terminar el evento. El PDF institucional incluye un QR de verificación.
7. **Notificaciones** — avisos en la aplicación y envío de correo mediante colas (Jobs).
8. **Reportes** — vista previa y exportación a Excel y PDF de semilleros, proyectos, eventos, inscripciones, evaluaciones y participantes.
9. **Pagos** — creación y confirmación de órdenes de las modalidades pagas, con integración de Wompi y pasarela de pruebas.

## Modelo de datos

Tablas principales:

| Tabla | Contenido |
|---|---|
| `users` | Usuarios del sistema |
| `semilleros`, `semillero_user` | Semilleros y sus miembros |
| `proyectos`, `proyecto_coautor`, `versiones_proyecto` | Proyectos, integrantes e historial de entregas |
| `eventos`, `evento_participantes`, `inscripciones_evento` | Eventos, propuestas actuales e inscripciones históricas |
| `rubricas`, `criterio_rubricas` | Plantillas de evaluación y sus criterios |
| `evaluaciones`, `detalle_evaluaciones` | Evaluaciones (de un proyecto o de una propuesta de evento) y su detalle por criterio |
| `certificates` | Certificados emitidos y estado de vigencia |
| `pagos` | Órdenes y confirmaciones de pago por modalidad |
| `notificaciones` | Notificaciones a usuarios |
| `roles`, `permissions`, `model_has_roles` | Roles y permisos |

## Comandos artisan propios

```bash
php artisan db:check                       # Verifica la conexión y muestra estadísticas
php artisan sistema:estado                 # Resumen del estado del sistema
php artisan user:assign-role {email} {rol} # Asigna un rol a un usuario
php artisan semilleros:crear-administrador  # Crea el primer administrador
```

## Pruebas

Hay dos suites.

**Pruebas unitarias y de funcionalidad**

```bash
php artisan test
```

Se ejecutan contra una base SQLite **en memoria**, definida en `phpunit.xml`. Esto es deliberado: usan el trait `RefreshDatabase`, que recrea el esquema desde cero, y sin ese aislamiento se borrarían los datos de `semilleros_db`. No comente esas dos líneas de `phpunit.xml`.

**Pruebas de usabilidad** (una por historia de usuario, por rol)

```bash
bash scripts/preparar-base-pruebas.sh               # copia semilleros_db en semilleros_db_test
php vendor/bin/phpunit -c phpunit.usabilidad.xml
```

Trabajan sobre la copia `semilleros_db_test` y cada prueba se revierte al terminar, de modo que la base real no se modifica. Requieren que `semilleros_db` tenga los datos de demostración (`php artisan db:seed --class=DatosDemostracionSeeder`).

## Respaldos

`scripts/backup-semilleros.sh` genera un respaldo completo: volcado de la base de datos, archivo comprimido del proyecto y un manifiesto con las instrucciones de restauración.

```bash
./scripts/backup-semilleros.sh
```

Los respaldos se guardan en `backups/`, que no se versiona porque contiene datos reales. Ver [docs/BACKUPS_AUTOMATICOS.md](docs/BACKUPS_AUTOMATICOS.md).

## Solución de problemas

**No conecta con la base de datos**

```bash
php artisan db:check
```
Verifique que el servidor MySQL/MariaDB esté iniciado y que las credenciales de `.env` sean correctas.

**Las tablas no existen**

```bash
php artisan migrate
```

**El puerto 8000 está ocupado**

```bash
php artisan serve --port=8001
```

**Comportamiento extraño tras cambiar configuración**

```bash
php artisan optimize:clear
```

**Los estilos o la interfaz no cargan**

Asegúrese de que `npm run dev` esté en ejecución, o compile los assets con `npm run build`.

## Documentación adicional

- [docs/evidencia/](docs/evidencia/README.md) — Evidencia de funcionamiento del prototipo (video del recorrido completo y certificado generado)
- [docs/INSTALACION.md](docs/INSTALACION.md) — Tutorial de instalación en un computador personal y en un servidor ([versión PDF](docs/Tutorial_de_Instalacion_Sistema_Semilleros.pdf))
- [docs/GUIA_EXPOSICION.md](docs/GUIA_EXPOSICION.md) — Guion, recorrido de demostración y preguntas probables
- [docs/MAPA_TECNICO.md](docs/MAPA_TECNICO.md) — Arquitectura vigente, mapa del código, esquema de datos y certificado automático
- [docs/manual/Manual_de_Usuario_Sistema_Semilleros.pdf](docs/manual/Manual_de_Usuario_Sistema_Semilleros.pdf) — Manual de usuario
- [docs/ANEXO_ARQUITECTURA_TESIS.md](docs/ANEXO_ARQUITECTURA_TESIS.md) — Anexo de arquitectura
- [docs/DIAGRAMAS_ARQUITECTURA_TESIS.md](docs/DIAGRAMAS_ARQUITECTURA_TESIS.md) — Diagramas del sistema
- [docs/ROLES_Y_PERMISOS.md](docs/ROLES_Y_PERMISOS.md) — Matriz de roles y permisos
- [docs/MODULO_EVENTOS.md](docs/MODULO_EVENTOS.md) — Módulo de eventos
- [docs/MODULO_EVALUACION_PROYECTOS_EVENTOS.md](docs/MODULO_EVALUACION_PROYECTOS_EVENTOS.md) — Evaluación de propuestas de evento
- [docs/BACKUPS_AUTOMATICOS.md](docs/BACKUPS_AUTOMATICOS.md) — Sistema de respaldos

## Licencia

Software desarrollado como trabajo de grado para la gestión de semilleros de investigación.
