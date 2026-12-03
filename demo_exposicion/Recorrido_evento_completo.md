# Recorrido completo de un evento (20 estudiantes)

Evento de demostración creado de punta a punta por las pantallas reales del
sistema, cada paso con el usuario del rol que corresponde.

| Paso | Quién lo hace | Qué pasa |
|---|---|---|
| 1 | Coordinador | Crea el evento «Encuentro de Semilleros 2026 – Recorrido completo» con 2 modalidades (Ponencia oral $30.000 y Póster gratis), rúbrica de 4 criterios y nota mínima 70. |
| 2 | Administrador | Crea 20 estudiantes y 2 jurados (Ingeniería de Sistemas). |
| 3 | Coordinador | Crea el semillero «Semillero Recorrido – Inteligencia Artificial y Datos» con el tutor y los 20 estudiantes. |
| 4 | Estudiantes | 10 parejas registran su proyecto y suben el documento PDF. |
| 5 | Tutor | Revisa y aprueba cada documento para eventos. |
| 6 | Estudiantes | Cada pareja postula su proyecto (5 ponencias, 5 pósteres). |
| 7 | Estudiantes | Las 5 ponencias pagan $30.000 en la pasarela de pruebas. |
| 8 | Coordinador | Aprueba las 10 propuestas y asigna 2 jurados a cada una. |
| 9 | Jurados | Con el evento en curso, los 2 jurados califican las 10 propuestas. |
| 10 | Sistema | Al terminar el evento, emite automáticamente los 20 certificados. |

## Cuentas para revisarlo

Todas usan la contraseña de prueba que está en `phpunit.recorrido.xml`
(variable `RECORRIDO_CLAVE`).

- Estudiantes: `recorrido.est01@umariana.edu.co` … `recorrido.est20@umariana.edu.co`
  (est01 y est02 son la pareja del proyecto 1, est03 y est04 del proyecto 2, etc.).
- Jurados: `recorrido.jurado1@umariana.edu.co` y `recorrido.jurado2@umariana.edu.co`
- Coordinador, tutor y administrador: las cuentas de demostración de siempre
  (`coordinador.rol@`, `tutor.rol@`, `admin@umariana.edu.co`).

## Qué mirar

- **Administrador / Coordinador:** Eventos → el evento → «Ver detalles» y «Ver inscritos»
  (20 estudiantes con su carrera); Resultados de evaluación; Historial de inscripciones;
  Reportes; Certificados.
- **Estudiante (p. ej. est01):** Mi Semillero (proyecto, entregas, revisión del tutor y participación en el evento), Mis inscripciones (pago confirmado), Mis notas, Mis certificados
  (descarga del PDF con el QR) y la campana de alertas.
- **Tutor (tutor.rol@):** Semilleros → «Semillero Recorrido…» → Proyectos del semillero (revisión desde ahí).
- **Jurado:** Mis evaluaciones.
- **Verificación pública:** escanear el QR del certificado o abrir `/verificar`.

## Repetirlo

```powershell
php vendor/bin/phpunit -c phpunit.recorrido.xml
```

Antes hay que restaurar la copia `backups/semilleros_expo_antes_recorrido.sql`
(el recorrido se niega a correr dos veces sobre los mismos datos). Tarda unos
9 minutos porque espera a que el evento empiece y termine en tiempo real.
