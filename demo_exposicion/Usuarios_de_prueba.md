# Usuarios de prueba para la exposición

Todos los correos son institucionales (`@umariana.edu.co`) y todos los usuarios tienen rol y carrera.
Hay **un solo administrador**.

| Cuenta | Correo | Contraseña |
|---|---|---|
| Administrador (único) | `admin@umariana.edu.co` | `admin123` |
| Usuarios por carrera (los 90) | ver tabla de abajo | `Semilleros2026` |
| Cuentas por rol de siempre | `coordinador.rol@`, `tutor.rol@`, `estudiante.rol@`, `jurado.rol@` | `password` |

## Un usuario por carrera y por rol

El correo sigue siempre el mismo patrón: **`demo.{rol}.{carrera}@umariana.edu.co`**

- `{rol}`: `coordinador`, `tutor`, `estudiante`, `estudiante2` (coautor del proyecto) o `jurado`
- `{carrera}`: el código de la tabla

| Facultad | Carrera | Código |
|---|---|---|
| Ingeniería | Ingeniería de Sistemas | `sistemas` |
| Ingeniería | Ingeniería Civil | `civil` |
| Ingeniería | Ingeniería Ambiental | `ambiental` |
| Ingeniería | Ingeniería de Procesos | `procesos` |
| Ingeniería | Ingeniería Mecatrónica | `mecatronica` |
| Ciencias de la Salud | Enfermería | `enfermeria` |
| Ciencias de la Salud | Fisioterapia | `fisioterapia` |
| Ciencias de la Salud | Terapia Ocupacional | `terapiaocupacional` |
| Ciencias de la Salud | Nutrición y Dietética | `nutriciondietetica` |
| Ciencias de la Salud | Tecnología en Radiodiagnóstico y Radioterapia | `radiologia` |
| Ciencias de la Salud | Tecnología en Regencia de Farmacia | `regenciafarmacia` |
| Ciencias Contables, Económicas y Administrativas | Contaduría Pública | `contaduriapublica` |
| Ciencias Contables, Económicas y Administrativas | Administración de Negocios Internacionales | `negocios` |
| Ciencias Contables, Económicas y Administrativas | Mercadeo | `mercadeo` |
| Humanidades y Ciencias Sociales | Psicología | `psicologia` |
| Humanidades y Ciencias Sociales | Derecho | `derecho` |
| Humanidades y Ciencias Sociales | Trabajo Social | `trabajosocial` |
| Humanidades y Ciencias Sociales | Comunicación Social | `comunicacionsocial` |

Ejemplos: coordinador de Enfermería → `demo.coordinador.enfermeria@umariana.edu.co`;
estudiante de Derecho → `demo.estudiante.derecho@umariana.edu.co`;
jurado de Ingeniería Civil → `demo.jurado.civil@umariana.edu.co`.

## Qué tiene cargado cada carrera

- **Semillero de {Carrera}** con su tutor y los dos estudiantes.
- **Proyecto de investigación en {Carrera}** (autor: `estudiante`, coautor: `estudiante2`) con una entrega aprobada por el tutor.
- Evento **«Encuentro de Semilleros por Carrera 2026»** (finalizado): la propuesta del proyecto fue aceptada,
  calificada con rúbrica por el jurado de la carrera y tiene certificados emitidos.
- Evento **«Feria de Proyectos por Carrera 2027»**: la propuesta del proyecto está **pendiente** de revisión.

## Qué debe mostrar cada rol (para enseñar a los jurados)

| Rol | Entrar y mirar | Lo que se debe comprobar |
|---|---|---|
| **Administrador** | Semilleros, Proyectos (filtro por facultad y carrera), Propuestas, Resultados, Historial, Certificados, Reportes | Ve **todo el sistema**, todas las facultades y carreras. |
| **Coordinador** | Semilleros, Propuestas pendientes, Resultados de evaluación, Historial de inscripciones, Certificados, Reportes | Solo ve **su carrera**: el coordinador de Sistemas no ve nada de Civil ni de Enfermería, y en Reportes el filtro de programa está fijo. |
| **Tutor (docente)** | Mis Semilleros → el semillero → Todos / Por revisar / Aprobados | Revisa las entregas de sus estudiantes; no tiene la sección «Proyectos». |
| **Estudiante** | Mi Semillero, Mis inscripciones, Mis notas, Mis certificados, Notificaciones | Un solo proyecto por semillero, sube entregas (hasta 50 MB), ve la revisión del tutor, la nota y su certificado. |
| **Jurado** | Evaluar proyectos, Mis evaluaciones | Solo ve las propuestas **que se le asignaron** (las de su carrera). |

Prueba sugerida en vivo: entrar como `demo.coordinador.sistemas@` y luego como `demo.coordinador.enfermeria@`
y mostrar que cada uno ve únicamente su información; después entrar como administrador y mostrar que ve las 18 carreras.

## Pagos

Están en **modo de pruebas** (no se cobra dinero real). Tarjeta aprobada `4242 4242 4242 4242`,
tarjeta rechazada `4111 1111 1111 1111`; Nequi aprobado `3991111111`, rechazado `3992222222`.

## Volver a dejar la base como al inicio

El respaldo `backups/semilleros_expo_inicial.sql` ya incluye estos usuarios y datos:

```powershell
cmd /c "C:\xampp\mysql\bin\mysql -uroot semilleros_expo < backups\semilleros_expo_inicial.sql"
```

Si solo faltan los usuarios por carrera, se pueden volver a crear sin duplicar nada:

```powershell
php artisan db:seed --class=UsuariosPorCarreraSeeder
```
