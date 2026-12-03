# Guía personal de exposición

**Sistema de Gestión de Semilleros de Investigación · Universidad Mariana**

[Mapa técnico del código y la base de datos](MAPA_TECNICO.md) · [Recorrido de demostración preparado](../demo_exposicion/Recorrido_evento_completo.md)

## Si tienes poco tiempo

Ensaya este recorrido de **6 a 8 minutos**. Usa **Encuentro de Semilleros 2026 – Recorrido completo**, que tiene **20 certificados vigentes** en la base local. Deja abierta la ficha de uno para presentar el resultado sin esperar a que finalice otro evento en vivo.

| Tiempo | Qué decir | Qué mostrar |
| --- | --- | --- |
| 0:00–0:45 | El sistema organiza el trabajo del semillero y la participación en eventos académicos, desde el documento inicial hasta el certificado. | Inicio de un estudiante y los accesos de su rol. |
| 0:45–2:00 | El coordinador asigna el semillero. El estudiante crea un proyecto y sube sus entregas. | **Mi Semillero** como estudiante, con el coordinador, el equipo del proyecto y sus entregas. |
| 2:00–3:30 | El evento define quién puede participar, sus modalidades, precios y rúbrica. El formulario adjunta automáticamente la última entrega. | Detalle de **Eventos**, rúbrica visible y propuesta en **Mis inscripciones**. |
| 3:30–5:00 | Coordinación decide por carrera y asigna uno o dos evaluadores. El sistema habilita la calificación durante el evento y publica el resultado al completar las evaluaciones. | **Propuestas** como coordinador. Después, **Mis evaluaciones** o **Mis notas** con un resultado existente. |
| 5:00–6:30 | Cuando el evento termina, el sistema emite un certificado por integrante registrado de cada propuesta admitida y evaluada. | **Mis certificados**, descarga del PDF y verificación por código o QR. |
| 6:30–8:00 | Laravel aplica las reglas, Vue muestra las pantallas y MariaDB relaciona los datos. | Abre `routes/web.php`, `EventoController.php` y `EmisionCertificadosEventos.php`. Si te preguntan por tablas, abre el diagrama del mapa técnico. |

**Presentación inicial que puedes decir**

> El Sistema de Semilleros reúne en una sola aplicación el seguimiento de proyectos de investigación y su participación en eventos. Cada persona entra con un rol distinto. El estudiante trabaja su proyecto en el semillero, el tutor aprueba el documento, coordinación revisa la propuesta del evento y los evaluadores califican con la rúbrica establecida. Después del evento, el sistema emite el certificado y permite comprobar su vigencia con un código QR.

## Antes de presentar en Windows

- Si el proyecto ya está abierto, entra en [la aplicación local](http://127.0.0.1:8000/login). Si no responde, inicia MariaDB en XAMPP y usa [iniciar_sistema_windows.bat](../iniciar_sistema_windows.bat). Déjalo abierto durante la demostración.
- Abre de antemano **Mi Semillero**, un **evento**, **Mis notas** y **Mis certificados**. Usa cuentas de demostración ya verificadas, que puedes consultar en privado en [Usuarios de prueba](../demo_exposicion/Usuarios_de_prueba.md).
- En phpMyAdmin muestra la pestaña **Estructura** de `eventos`, `evento_participantes`, `evaluaciones` y `certificates`. Puedes explicar la relación usando identificadores y nombres de columnas.
- Muestra un PDF que ya esté emitido. Si el QR apunta a `127.0.0.1`, abre la verificación desde el mismo computador o escribe el código en `/verificar`. Esa dirección apunta al dispositivo que la abre, por eso el teléfono necesita una URL accesible desde su red.
- Ten a mano el [PDF de evidencia](evidencia/Certificado_generado_por_el_sistema.pdf) por si necesitas mostrar el formato del certificado fuera de la aplicación.
- Si quieres mostrar modalidades pagas, la tarjeta del evento y el estado en **Mis inscripciones** son suficientes. La demostración de un pago se hace únicamente cuando la pantalla identifica la pasarela de pruebas.
- Conserva los datos de la demostración. Para la exposición basta con abrir las pantallas existentes.

## Qué decir sobre las tecnologías

| Tecnología | Cómo explicarla con el proyecto |
| --- | --- |
| **PHP 8.2+ y Laravel 12** | Laravel es el framework del servidor. Recibe las solicitudes, valida datos, verifica permisos y ejecuta las reglas del proyecto. Los controladores están en `app/Http/Controllers`. |
| **Vue 3** | Es la parte de la interfaz que ve el usuario. Maneja los formularios, filtros, avisos y estados de las pantallas. Los archivos `.vue` viven en `resources/js/Pages`. |
| **Inertia.js 2** | Conecta los controladores de Laravel con las páginas de Vue. El controlador indica cuál pantalla mostrar y le entrega los datos como propiedades. |
| **MariaDB, Eloquent y migraciones** | MariaDB almacena la información. Eloquent permite trabajar con tablas y relaciones desde clases PHP. Las migraciones son el historial de cambios de la estructura de la base de datos. |
| **Tailwind CSS y Vite** | Tailwind aporta estilos y reglas para escritorio y móvil. Vite compila los recursos de Vue, JavaScript y CSS para que el navegador los cargue. |
| **Laravel Breeze y Spatie Permission** | Breeze sirve de base a la autenticación. Spatie administra los roles con los que Laravel controla el acceso. |
| **DomPDF y BaconQrCode** | DomPDF convierte la plantilla HTML Blade del certificado en un PDF. BaconQrCode genera el QR que apunta a la verificación pública. |
| **Laravel Scheduler y colas** | El programador ejecuta tareas periódicas. La cola permite enviar el correo con el certificado después de guardar el registro. |
| **Laravel Excel y Chart.js** | Se usan para exportar reportes a Excel y representar gráficas en Inicio. |

## Cómo seguir el código de una pantalla

Usa **Mi Semillero** como ejemplo y abre estos archivos en orden.

1. [routes/web.php](../routes/web.php). Define la dirección `/mi-semillero` y la limita al rol Estudiante.
2. [MiSemilleroController.php](../app/Http/Controllers/MiSemilleroController.php). Carga el semillero asignado, el tutor, el equipo y el proyecto.
3. [User.php](../app/Models/User.php), [Semillero.php](../app/Models/Semillero.php) y [Proyecto.php](../app/Models/Proyecto.php). Relacionan los registros de MariaDB y permiten consultar a los integrantes y sus proyectos.
4. [MiSemillero/Index.vue](../resources/js/Pages/MiSemillero/Index.vue). Recibe los datos que Laravel envía mediante Inertia y dibuja la pantalla.

> Una ruta indica adónde va la solicitud. El controlador decide qué hacer. Los modelos consultan los datos y la página Vue los presenta.

## Los cinco roles

| Rol | Responsabilidad principal |
| --- | --- |
| Administrador | Gestiona usuarios y tiene acceso general a semilleros, eventos, propuestas, certificados y reportes. |
| Coordinador | Crea semilleros y eventos, organiza la admisión de propuestas de su programa y asigna evaluadores. |
| Docente/Tutor | Acompaña sus semilleros, revisa las entregas y aprueba los documentos que pueden postularse. También evalúa propuestas de evento cuando se le asignan. |
| Estudiante | Trabaja con su equipo en su semillero, postula el documento aprobado y consulta sus inscripciones, notas y certificados. |
| Jurado | Consulta y califica las propuestas que le fueron asignadas durante la ventana del evento. |

## El certificado automático explicado paso a paso

1. **Se termina el evento.** El programador de Laravel revisa los eventos cada cinco minutos. Abrir **Certificados** o **Mis certificados** también ejecuta una comprobación. [Programación de tareas](../routes/console.php)
2. **Se comprueba que la propuesta fue admitida y evaluada.** En la base de datos esas condiciones son `estado = aprobado` y `estado_evaluacion = evaluado`. Si hay dos evaluadores, la propuesta pasa a evaluada al guardar las dos calificaciones. [Servicio de emisión](../app/Services/EmisionCertificadosEventos.php)
3. **Se identifica a quién le corresponde.** El servicio toma al autor y encuentra a los integrantes adicionales por los correos que quedaron guardados en la propuesta. Emite para las personas que tienen cuenta.
4. **Se guarda un registro por integrante.** La tabla `certificates` registra titular, evento, fecha, código y referencia de la propuesta en `metadata`. Al volver a ejecutar el proceso, el servicio busca si ya hay un certificado para esa persona, ese evento y esa propuesta.
5. **Se genera el PDF, se notifica y se encola el correo.** La descarga y el adjunto automático usan la misma plantilla institucional. El registro aparece en **Mis certificados** y el correo se procesa por separado. [Generador de PDF](../app/Support/PdfCertificado.php) · [Plantilla](../resources/views/certificados/pdf.blade.php) · [Correo](../app/Mail/CertificadoEmitidoMail.php)
6. **Se comprueba la vigencia.** El QR abre `/verificar/{codigo}`. Esa pantalla consulta `certificates` y determina si el certificado existe y está vigente. [Verificación pública](../app/Http/Controllers/VerificacionCertificadoController.php)

**Distinción importante para responder al jurado de la exposición.** La admisión al evento, la aprobación por nota y la emisión del certificado de **ponencia** son decisiones distintas. La versión actual usa la nota mínima del evento para clasificar el resultado académico. Para emitir automáticamente el certificado de ponencia exige que la propuesta esté admitida, completamente evaluada y que el evento haya terminado.

## Base de datos en un minuto

- `users` contiene las cuentas. `roles` y `model_has_roles` guardan su relación con los roles de Spatie.
- `semilleros` guarda cada grupo y su tutor. `semillero_user` indica quién pertenece al grupo.
- `proyectos` guarda el tema y el autor. `proyecto_coautor` registra el equipo y `versiones_proyecto` conserva el historial de archivos.
- `eventos` guarda fechas, alcance por facultades, modalidades y nota mínima. `evento_participantes` guarda la propuesta y relaciona evento, estudiante y versión del documento.
- `rubricas` y `criterio_rubricas` describen cómo se evalúa. `evaluaciones` y `detalle_evaluaciones` guardan la calificación de cada evaluador y sus puntajes.
- `certificates` guarda los certificados actuales. `notificaciones` guarda los avisos. `pagos` guarda las órdenes de las modalidades pagas.

**La relación que conviene recordar.** Un evento tiene varias propuestas. Una propuesta puede tener una o dos evaluaciones. Cuando termina el evento, la propuesta evaluada puede dar lugar a un certificado por cada integrante registrado.

El `id` identifica cada fila. Un campo como `evento_id` guarda el identificador del evento al que pertenece la propuesta. Eso permite consultar las propuestas de un evento sin repetir su título, fecha y ubicación en cada registro.

## Preguntas probables

| Pregunta | Respuesta corta |
| --- | --- |
| ¿Cómo se asegura que solo entren usuarios de la Universidad? | Se exige un correo `@umariana.edu.co` en el servidor. La cuenta tiene 90 minutos para verificarlo mediante un enlace firmado. El acceso a las pantallas exige correo verificado y el rol correspondiente. |
| ¿Puede el estudiante escoger otro semillero? | El coordinador lo asigna. **Mi Semillero** consulta la membresía aprobada y muestra el proyecto de su equipo. |
| ¿Qué pasa con una propuesta sin revisar al empezar el evento? | El sistema la rechaza automáticamente y registra que venció el plazo de revisión. Si ya estaba admitida, el estudiante no puede cancelar la inscripción. |
| ¿Quién decide qué rúbrica aplica? | El gestor la define al crear el evento. La pantalla del estudiante permite consultarla y el servidor comprueba que el evaluador use la rúbrica asignada. |
| ¿Cómo sale la nota final? | Para cada criterio se calcula `(puntaje obtenido / puntaje máximo) × peso` y se suman los aportes. Si califican dos evaluadores, el resultado final es el promedio de las dos notas. |
| ¿Qué pasa si la cola de correo está detenida? | El certificado guardado se puede consultar y descargar. El correo queda pendiente hasta que se procese la cola, siempre que el envío esté configurado. |
| ¿Cómo se comprueba un certificado? | El QR contiene un enlace de verificación con un código. La página busca ese código y muestra su estado de vigencia, incluso si se revocó. |
| ¿Qué se exporta en los reportes? | Desde **Reportes** se pueden filtrar y exportar datos como propuestas, admitidos, rechazados, evaluaciones y participantes. |
| ¿Cómo se probaron las reglas? | Con pruebas de Laravel y PHPUnit sobre SQLite en memoria. Hay casos de postulaciones, restricciones por rol, evaluación con rúbrica y emisión de certificados. |

**Cierre sugerido**

> La ventaja es que cada paso queda asociado con el rol que lo realiza y con el documento que se presentó. Así podemos seguir un proyecto desde su semillero hasta el resultado y comprobar el certificado que se emitió.
