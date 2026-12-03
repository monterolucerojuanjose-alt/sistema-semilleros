<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEventoRequest;
use App\Http\Requests\UpdateEventoRequest;
use App\Models\Evaluacion;
use App\Models\Evento;
use App\Models\EventoParticipante;
use App\Models\Pago;
use App\Models\Proyecto;
use App\Models\Rubrica;
use App\Models\User;
use App\Models\VersionProyecto;
use App\Services\VencimientoPropuestas;
use App\Support\CatalogoAcademico;
use App\Support\CatalogosEvento;
use App\Support\FormatosInscripcion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

class EventoController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(VencimientoPropuestas $vencimiento): Response
    {
        $user = auth()->user();
        $puedePostular = $this->puedePostular($user);

        if ($user->hasRole(['Administrador', 'Coordinador'])) {
            $eventos = Evento::with('creador')
                ->withCount(['participantes' => fn ($q) => $q->paraGestion($user)])
                ->orderBy('fecha_inicio', 'desc')
                ->get();

            $eventos->each(function (Evento $evento) {
                $evento->estado_dinamico = $evento->estado_dinamico;
                $evento->opciones_participacion = $evento->opcionesParticipacion();
            });
        } else {
            if ($puedePostular) {
                $vencimiento->rechazarPendientes(EventoParticipante::porUsuario($user->id));
            }

            $eventos = Evento::activos()
                ->visiblesPara($user)
                ->with('creador')
                ->when($puedePostular, fn ($q) => $q->with([
                    'participantes' => fn ($query) => $query
                        ->where('user_id', $user->id)
                        ->latest('created_at'),
                ]))
                ->withCount('participantes')
                ->orderBy('fecha_inicio', 'asc')
                ->get();

            $eventos->each(function (Evento $evento) use ($puedePostular) {
                $evento->estado_dinamico = $evento->estado_dinamico;
                $evento->cupos_disponibles = $evento->cupos_disponibles;
                $evento->opciones_participacion = $evento->opcionesParticipacion();
                if (! $puedePostular) {
                    return;
                }
                $participacion = $evento->participantes->first();
                $this->agregarEstadoInscripcion($evento, $participacion);
            });

            // Los que aún admiten propuestas van primero, del más próximo al
            // más lejano; detrás, los cerrados del más reciente al más antiguo.
            // Ordenar solo por fecha dejaba los eventos ya terminados arriba y
            // el único abierto al final de la lista, donde no se veía.
            $eventos = $eventos->sortBy(fn ($evento) => [
                $evento->estado_dinamico === 'activo' ? 0 : 1,
                $evento->estado_dinamico === 'activo'
                    ? $evento->fecha_inicio->timestamp
                    : -$evento->fecha_inicio->timestamp,
            ])->values();
        }

        return Inertia::render('Eventos/Index', [
            'eventos' => $eventos,
            // Cuántos admiten propuestas ahora mismo: la pantalla lo usa para
            // explicar al estudiante por qué no ve ningún botón de envío.
            'eventosAbiertos' => $puedePostular ? $eventos->where('estado_dinamico', 'activo')->count() : null,
            'puedePostular' => $puedePostular,
            'areasParticipacion' => CatalogosEvento::AREAS_PARTICIPACION,
            'documentosParaPostular' => $this->documentosParaPostular($user),
            'formatosInscripcion' => $puedePostular ? $this->formatosParaFormulario() : null,
            'auth' => [
                'user' => $user->load('roles'),
            ],
        ]);
    }

    public function create(): Response
    {
        $user = auth()->user();

        if (!$user->hasRole(['Administrador', 'Coordinador'])) {
            abort(403, 'No tienes permisos para crear eventos.');
        }

        // Rúbricas de eventos anteriores que se pueden reutilizar: se copian al
        // formulario (nombre, instrucciones y criterios) y el evento nuevo
        // queda con su propia copia, sin tocar la original ni sus notas.
        $rubricasReutilizables = Rubrica::with(['criterios:id,rubrica_id,criterio,peso,puntaje_maximo', 'evento:id,titulo'])
            ->latest('id')->get()
            ->filter(fn (Rubrica $r) => $r->completa)
            ->map(fn (Rubrica $r) => [
                'id' => $r->id,
                'nombre' => $r->nombre,
                'descripcion' => $r->descripcion,
                'evento' => $r->evento?->titulo,
                'criterios' => $r->criterios->map(fn ($c) => [
                    'criterio' => $c->criterio,
                    'peso' => (float) $c->peso,
                    'puntaje_maximo' => (float) $c->puntaje_maximo,
                ])->values(),
            ])->values();

        return Inertia::render('Eventos/Create', [
            'facultades' => CatalogoAcademico::facultades(),
            'modalidades' => CatalogosEvento::MODALIDADES,
            'rubricasReutilizables' => $rubricasReutilizables,
            'zonaHoraria' => config('app.timezone'),
            'auth' => [
                'user' => $user->load('roles'),
            ],
        ]);
    }

    public function store(StoreEventoRequest $request): RedirectResponse
    {
        $validated = $this->normalizeEventoData($request->safe()->except('rubrica'));
        $validated['estado'] = $validated['estado'] ?? 'activo';
        $validated['creado_por'] = $request->user()->id;

        $imagen = $request->file('imagen')?->store('eventos', 'public');
        if ($imagen === false) {
            throw ValidationException::withMessages(['imagen' => 'No se pudo guardar la imagen.']);
        }
        $validated['imagen'] = $imagen;
        $rubrica = $request->validated('rubrica');

        try {
            DB::transaction(function () use ($validated, $rubrica) {
                $evento = Evento::create($validated);
                $principal = $evento->rubricas()->create(Arr::only($rubrica, ['nombre', 'descripcion']) + ['es_principal' => true]);
                $principal->criterios()->createMany($rubrica['criterios']);
            });
        } catch (\Throwable $error) {
            if ($imagen) {
                Storage::disk('public')->delete($imagen);
            }
            throw $error;
        }

        return redirect()->route('eventos.index')
            ->with('success', 'Evento y rúbrica de evaluación creados.');
    }

    public function show(Evento $evento, VencimientoPropuestas $vencimiento): Response
    {
        $user = auth()->user();
        $gestiona = $user->hasRole(['Administrador', 'Coordinador']);
        $puedePostular = $this->puedePostular($user);

        abort_unless($gestiona || $evento->admiteFacultad($user->facultad), 404);

        $evento->load('creador');
        if ($gestiona) {
            $vencimiento->rechazarPendientes(EventoParticipante::paraGestion($user)->porEvento($evento->id));
            $evento->load(['participantes' => fn ($q) => $q->paraGestion($user)->with('usuario')]);
        }
        $evento->estado_dinamico = $evento->estado_dinamico;
        $evento->cupos_disponibles = $evento->cupos_disponibles;
        $evento->opciones_participacion = $evento->opcionesParticipacion();

        if ($puedePostular) {
            $vencimiento->rechazarPendientes(EventoParticipante::porUsuario($user->id)->porEvento($evento->id));
            $participacion = $evento->participantes()
                ->where('user_id', $user->id)
                ->latest('created_at')
                ->first();

            $this->agregarEstadoInscripcion($evento, $participacion);
        }

        return Inertia::render('Eventos/Show', [
            'evento' => $evento,
            'rubricasEvaluacion' => $evento->rubricasParaEvaluar(),
            'puedePostular' => $puedePostular,
            'areasParticipacion' => CatalogosEvento::AREAS_PARTICIPACION,
            'documentosParaPostular' => $this->documentosParaPostular($user),
            'formatosInscripcion' => $puedePostular ? $this->formatosParaFormulario() : null,
            'auth' => [
                'user' => $user->load('roles'),
            ],
        ]);
    }

    public function edit(Evento $evento): Response
    {
        $user = auth()->user();

        if (!$user->hasRole(['Administrador', 'Coordinador'])) {
            abort(403, 'No tienes permisos para editar eventos.');
        }

        $evento->opciones_participacion = $evento->opcionesParticipacion();
        $rubrica = $this->rubricasOrdenadas($evento)->with('criterios')->withExists('evaluaciones')->first();

        return Inertia::render('Eventos/Edit', [
            'evento' => $evento,
            'rubricaEvento' => $rubrica,
            'zonaHoraria' => config('app.timezone'),
            'fechaInicioLocal' => $evento->fecha_inicio?->format('Y-m-d\TH:i'),
            'fechaFinLocal' => $evento->fecha_fin?->format('Y-m-d\TH:i'),
            'facultades' => CatalogoAcademico::facultades(),
            'modalidades' => CatalogosEvento::MODALIDADES,
            'auth' => [
                'user' => $user->load('roles'),
            ],
        ]);
    }

    public function update(UpdateEventoRequest $request, Evento $evento): RedirectResponse
    {
        $validated = $this->normalizeEventoData($request->safe()->except('rubrica'));
        $datosRubrica = $request->validated('rubrica');

        if (empty($validated['estado'])) {
            unset($validated['estado']);
        }

        $imagenNueva = $request->file('imagen')?->store('eventos', 'public');
        if ($imagenNueva === false) {
            throw ValidationException::withMessages(['imagen' => 'No se pudo guardar la imagen.']);
        }
        unset($validated['imagen']);

        try {
            $imagenAnterior = DB::transaction(function () use ($evento, $validated, $datosRubrica, $imagenNueva, $request) {
                $vigente = Evento::query()->lockForUpdate()->findOrFail($evento->id);
                if (! isset($validated['modalidades_participacion']) && $vigente->modalidades_participacion !== null) {
                    unset($validated['precio']);
                }
                $anterior = $vigente->imagen;
                if ($imagenNueva) {
                    $validated['imagen'] = $imagenNueva;
                }
                if ($datosRubrica) {
                    $rubricas = isset($datosRubrica['id'])
                        ? $vigente->rubricas()->whereKey($datosRubrica['id'])
                        : $this->rubricasOrdenadas($vigente);
                    $rubrica = $rubricas->lockForUpdate()->first();
                    if (! $rubrica) {
                        throw ValidationException::withMessages(['rubrica' => 'La rúbrica seleccionada ya no está vinculada a este evento. Vuelve a abrir la edición.']);
                    }
                    Gate::forUser($request->user())->authorize('update', $rubrica);
                    if (isset($datosRubrica['criterios'])) {
                        if ($rubrica->evaluaciones()->exists()) {
                            throw ValidationException::withMessages(['rubrica.criterios' => 'Ya hay evaluaciones registradas. Puedes editar el nombre y las instrucciones de la rúbrica.']);
                        }
                        $rubrica->reemplazarCriterios($datosRubrica['criterios']);
                    }
                    $rubrica->update(Arr::only($datosRubrica, ['nombre', 'descripcion']));
                }
                $vigente->update($validated);

                return $anterior;
            });
        } catch (\Throwable $error) {
            if ($imagenNueva) {
                Storage::disk('public')->delete($imagenNueva);
            }
            throw $error;
        }
        if ($imagenNueva && $imagenAnterior && $imagenNueva !== $imagenAnterior) {
            Storage::disk('public')->delete($imagenAnterior);
        }

        return redirect()->route('eventos.index')
            ->with('success', 'Evento actualizado exitosamente.');
    }

    public function destroy(Evento $evento): RedirectResponse
    {
        $user = auth()->user();

        if (!$user->hasRole(['Administrador', 'Coordinador'])) {
            return redirect()->back()
                ->with('error', 'No tienes permisos para eliminar eventos.');
        }

        if ($evento->imagen) {
            Storage::disk('public')->delete($evento->imagen);
        }

        $evento->delete();

        return redirect()->route('eventos.index')
            ->with('success', 'Evento eliminado exitosamente.');
    }

    /**
     * Registra la propuesta con la última entrega del autor. Se copia
     * el archivo y el equipo para conservar lo presentado a ese evento.
     */
    public function inscribir(Request $request, Evento $evento): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->puedePostular($user), 403);
        abort_unless($evento->admiteFacultad($user->facultad), 404);

        $archivoNuevo = null;
        $archivoAnterior = null;
        $discoPublico = Storage::disk('public');

        try {
            $respuesta = DB::transaction(function () use ($request, $evento, $user, $discoPublico, &$archivoNuevo, &$archivoAnterior) {
                $evento = Evento::query()->lockForUpdate()->findOrFail($evento->id);
                abort_unless($evento->admiteFacultad($user->facultad), 404);

                if ($evento->estado_dinamico !== 'activo') {
                    $mensaje = match ($evento->estado_dinamico) {
                        'en_curso' => 'Este evento ya está en curso. No se permiten más inscripciones.',
                        'finalizado' => 'Este evento ya ha finalizado.',
                        default => 'Este evento no está disponible para inscripciones.',
                    };

                    return back()->with('error', $mensaje);
                }

                $participacion = $evento->participantes()->where('user_id', $user->id)->lockForUpdate()->first();
                if ($participacion && in_array($participacion->estado, ['pendiente', ...EventoParticipante::ESTADOS_ACEPTADOS], true)) {
                    return back()->with('error', 'Ya estás inscrito en este evento.');
                }

                $documentoMostrado = $request->validate(['version_proyecto_id' => 'nullable|integer'])['version_proyecto_id'] ?? null;
                $proyectos = Proyecto::postulablesPor($user);
                $proyectoId = $documentoMostrado !== null
                    ? VersionProyecto::whereKey($documentoMostrado)->value('proyecto_id')
                    : VersionProyecto::whereIn('proyecto_id', (clone $proyectos)->select('proyectos.id'))
                        ->latest()->latest('id')->value('proyecto_id');
                $proyecto = $proyectos->whereKey($proyectoId)->lockForUpdate()->first();
                $version = $proyecto?->versiones()->latest()->latest('id')->lockForUpdate()->first();

                if (! $version) {
                    return back()->withErrors(['version_proyecto_id' => 'Para inscribirte, sube un documento a un proyecto del que seas autor en «Mi Semillero».']);
                }
                if ($documentoMostrado !== null && $version->id !== (int) $documentoMostrado) {
                    return back()->withErrors(['version_proyecto_id' => 'La entrega más reciente cambió. Abre de nuevo la inscripción para ver el documento actualizado.']);
                }
                if (! $evento->tieneCuposDisponibles()) {
                    return back()->with('error', 'Este evento ya no tiene cupos disponibles.');
                }
                if ($participacion?->estado === 'rechazado' && $participacion->version_proyecto_id === $version->id) {
                    return back()->withErrors(['version_proyecto_id' => 'Sube el documento corregido en «Mi Semillero» antes de reenviar tu propuesta.']);
                }

                $modalidadPedida = (string) $request->input('modalidad');
                $artes = $request->boolean('formato.artes');
                $datos = $request->validate([
                    // Formato oficial de inscripción de la modalidad (RedCOLSI).
                    ...FormatosInscripcion::reglas($modalidadPedida, $artes),
                    'titulo_proyecto' => 'required|string|max:255',
                    'descripcion_proyecto' => 'required|string|max:2000',
                    'archivo_proyecto' => 'prohibited',
                    'modalidad' => ['required', 'string', Rule::in(array_column($evento->opcionesParticipacion(), 'modalidad'))],
                    // El área se asigna sola según la facultad del semillero del
                    // proyecto; solo se usa lo enviado si esa facultad no se conoce.
                    'area_participacion' => 'nullable|string|in:' . implode(',', CatalogosEvento::AREAS_PARTICIPACION),
                ], [
                    'archivo_proyecto.prohibited' => 'Sube el documento en «Mi Semillero». La inscripción adjunta la última entrega del proyecto.',
                    'modalidad.in' => 'Esta modalidad ya no está disponible. Selecciona una de las modalidades del evento.',
                    ...FormatosInscripcion::mensajes($modalidadPedida, $artes),
                ]);
                $formato = $datos['formato'] ?? null;
                unset($datos['formato']);

                $equipo = $proyecto->participantesParaEvento();
                if (FormatosInscripcion::paraModalidad($datos['modalidad'], $artes)) {
                    if ($error = FormatosInscripcion::errorDeIntegrantes($formato ?? [], $equipo)) {
                        return back()->withErrors(['formato.integrantes' => $error]);
                    }
                    if ($errores = FormatosInscripcion::erroresDeSemestre($formato, $equipo)) {
                        return back()->withErrors($errores);
                    }
                    $datos['formato_inscripcion'] = FormatosInscripcion::armar($datos['modalidad'], $formato, $equipo);
                } else {
                    $datos['formato_inscripcion'] = null;
                }

                $sector = EventoParticipante::sectorDelProyecto($proyecto, $user);
                $datos['area_participacion'] = CatalogosEvento::areaParaFacultad($sector['facultad']) ?? ($datos['area_participacion'] ?? null);
                if (! $datos['area_participacion']) {
                    return back()->withErrors(['area_participacion' => 'Selecciona el área de participación.']);
                }

                $documento = Storage::readStream($version->archivo);
                if (! is_resource($documento)) {
                    return back()->withErrors(['version_proyecto_id' => 'El archivo de la última entrega no está disponible. Sube una nueva versión en «Mi Semillero».']);
                }

                $archivoNuevo = 'proyectos_eventos/' . Str::uuid() . '.' . $version->extension;
                try {
                    $copiado = $discoPublico->put($archivoNuevo, $documento);
                } finally {
                    if (is_resource($documento)) {
                        fclose($documento);
                    }
                }
                if (! $copiado) {
                    $discoPublico->delete($archivoNuevo);

                    return back()->withErrors(['version_proyecto_id' => 'No se pudo guardar el documento para el evento.']);
                }

                $archivoAnterior = $participacion?->archivo_proyecto;
                unset($datos['archivo_proyecto']);
                $datos += [
                    'user_id' => $user->id,
                    'estado' => 'pendiente',
                    'archivo_proyecto' => $archivoNuevo,
                    'participantes' => $equipo,
                ];
                $datos['programa_proyecto'] = $sector['programa'];
                $datos['facultad_proyecto'] = $sector['facultad'];
                $datos['version_proyecto_id'] = $version->id;

                if ($participacion?->estado === 'cancelado') {
                    $participacion->delete();
                    $participacion = null;
                }
                if ($participacion) {
                    $participacion->update($datos + ['intentos_envio' => $participacion->intentos_envio + 1]);
                } else {
                    $participacion = $evento->participantes()->create($datos);
                }

                // Si la modalidad elegida tiene costo, el mensaje se lo recuerda
                // al estudiante; el enlace de pago queda en «Mis inscripciones».
                $tarifa = $evento->opcionParaModalidad($datos['modalidad']);
                $this->prepararOrdenDePago($participacion, (float) ($tarifa['precio'] ?? 0));
                $mensaje = 'Tu propuesta ha sido enviada y está pendiente de revisión.';
                if (($tarifa['precio'] ?? 0) > 0) {
                    $mensaje .= ' Esta modalidad tiene un costo de $' . number_format($tarifa['precio'], 0, ',', '.') . ' COP: '
                        . ($tarifa['enlace_pago']
                            ? 'realiza el pago desde el botón «Pagar» en Mis inscripciones.'
                            : 'consulta al coordinador cómo realizar el pago.');
                }

                return back()->with('success', $mensaje);
            });
        } catch (\Throwable $error) {
            if ($archivoNuevo !== null) {
                $discoPublico->delete($archivoNuevo);
            }

            throw $error;
        }

        if ($archivoAnterior) {
            $discoPublico->delete($archivoAnterior);
        }

        return $respuesta;
    }

    public function cancelarInscripcion(Evento $evento, VencimientoPropuestas $vencimiento): RedirectResponse
    {
        $user = auth()->user();
        abort_unless($this->puedePostular($user), 403);

        return DB::transaction(function () use ($evento, $user, $vencimiento) {
            $evento = Evento::lockForUpdate()->findOrFail($evento->id);
            $participacion = $evento->participantes()->where('user_id', $user->id)->lockForUpdate()->first();

            if (! $participacion) {
                return back()->with('error', 'No estás inscrito en este evento.');
            }
            if (in_array($participacion->estado, EventoParticipante::ESTADOS_ACEPTADOS, true)) {
                return back()->with('error', 'Una inscripción aceptada no se puede cancelar.');
            }
            if ($vencimiento->rechazarSiVencio($participacion, $evento) || $participacion->rechazo_por_plazo) {
                return back()->with('error', EventoParticipante::MOTIVO_VENCIMIENTO);
            }
            if (! $participacion->puedeCancelar($evento)) {
                return back()->with('error', 'Solo puedes cancelar propuestas pendientes antes del inicio del evento.');
            }

            $participacion->update(['estado' => 'cancelado']);

            return back()->with('success', 'Tu inscripción ha sido cancelada.');
        }, 3);
    }

    public function participantes(Evento $evento): Response
    {
        $user = auth()->user();

        if (!$user->hasRole(['Administrador', 'Coordinador'])) {
            abort(403, 'No tienes permisos para ver esta información.');
        }

        $propuestas = EventoParticipante::where('evento_id', $evento->id)
            ->paraGestion($user)
            ->with(['usuario:id,name,email,facultad,programa,avatar_path', 'pagoVigente'])
            ->orderBy('created_at', 'desc')
            ->get();

        // Integrantes del equipo (se guardan por correo): se cargan todos de
        // una vez para mostrar su facultad y carrera y poder filtrar por ellas.
        $correos = $propuestas->flatMap(fn ($p) => collect($p->participantes ?? [])->pluck('email'))->filter()->unique();
        $usuariosPorCorreo = User::whereIn('email', $correos)
            ->get(['id', 'name', 'email', 'facultad', 'programa', 'avatar_path'])
            ->keyBy(fn ($u) => mb_strtolower($u->email));

        $participantes = $propuestas->map(function (EventoParticipante $p) use ($usuariosPorCorreo) {
            $estudiantes = collect([$p->usuario])->filter();
            foreach ($p->participantes ?? [] as $integrante) {
                $correo = mb_strtolower((string) ($integrante['email'] ?? ''));
                $estudiantes->push($usuariosPorCorreo[$correo] ?? (object) [
                    'id' => null, 'name' => $integrante['nombre'] ?? $correo, 'email' => $correo,
                    'facultad' => null, 'programa' => null,
                ]);
            }

            return [
                'id' => $p->id,
                'titulo_proyecto' => $p->titulo_proyecto,
                'modalidad' => $p->modalidad,
                'area_participacion' => $p->area_participacion,
                'estado' => $p->estado,
                'estado_texto' => $p->estado_texto,
                'estado_pago' => $p->estado_pago,
                'created_at' => $p->created_at,
                'observaciones' => $p->observaciones,
                'estudiantes' => $estudiantes->unique('email')->map(fn ($u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'facultad' => $u->facultad,
                    'programa' => $u->programa,
                    'avatar_url' => $u->avatar_url ?? null,
                    'es_autor' => $u->id !== null && $u->id === $p->user_id,
                ])->values(),
            ];
        });

        return Inertia::render('Eventos/Participantes', [
            'evento' => $evento,
            'participantes' => $participantes,
            'facultades' => CatalogoAcademico::FACULTADES,
            'auth' => [
                'user' => $user->load('roles'),
            ],
        ]);
    }

    public function propuestas(Request $request, VencimientoPropuestas $vencimiento): Response
    {
        $user = auth()->user();

        if (!$user->hasRole(['Administrador', 'Coordinador'])) {
            abort(403, 'No tienes permisos para ver esta información.');
        }

        $consulta = EventoParticipante::paraGestion($user);
        $vencimiento->rechazarPendientes(clone $consulta);

        $propuestas = $consulta
            ->whereIn('estado', ['pendiente', 'rechazado', ...EventoParticipante::ESTADOS_ACEPTADOS])
            ->with(['evento:id,titulo', 'usuario:id,name,email,facultad,programa,avatar_path', 'versionProyecto.proyecto.semillero'])
            ->latest()
            ->get()
            ->each(function (EventoParticipante $propuesta) {
                $propuesta->sector = $propuesta->sectorAcademico();
                $propuesta->append('estado_texto');
                $propuesta->unsetRelation('versionProyecto');
            });
        $esAdministrador = $user->hasRole('Administrador');

        return Inertia::render('Eventos/Propuestas', [
            'propuestas' => $propuestas,
            'facultades' => $esAdministrador ? CatalogoAcademico::FACULTADES : [],
            'esAdministrador' => $esAdministrador,
            'programaCoordinador' => $esAdministrador ? null : $user->programa,
            'vistaInicial' => match ($request->query('estado')) {
                'aceptadas' => 'aceptadas',
                'rechazadas' => 'rechazadas',
                default => 'pendientes',
            },
            'auth' => [
                'user' => $user->load('roles'),
            ],
        ]);
    }

    public function verPropuesta(EventoParticipante $participante, VencimientoPropuestas $vencimiento): Response
    {
        $user = auth()->user();

        if (!$user->hasRole(['Administrador', 'Coordinador'])) {
            abort(403, 'No tienes permisos para ver esta información.');
        }

        abort_unless(EventoParticipante::paraGestion($user)->whereKey($participante->id)->exists(), 404);
        if ($vencimiento->rechazarPendientes(EventoParticipante::whereKey($participante->id)) > 0) {
            $participante->refresh();
        }
        $participante->load(['evento', 'usuario', 'revisor', 'evaluador:id,name', 'segundoEvaluador:id,name', 'pagoVigente']);
        $participante->append(['estado_texto', 'rechazo_por_plazo']);
        $sector = $participante->sectorAcademico();
        $participante->unsetRelation('versionProyecto');

        return Inertia::render('Eventos/VerPropuesta', [
            'propuesta' => $participante,
            'sector' => $sector,
            'evaluadores' => $participante->estado === 'pendiente'
                ? $this->candidatosAEvaluar($sector)->with('roles:id,name')->orderBy('name')->get(['id', 'name'])
                : [],
            'auth' => [
                'user' => $user->load('roles'),
            ],
        ]);
    }

    /**
     * Decide la admisión antes del inicio y asigna hasta dos evaluadores del
     * sector académico de la propuesta. La calificación se guarda por separado.
     */
    public function aprobarPropuesta(Request $request, EventoParticipante $participante, VencimientoPropuestas $vencimiento): RedirectResponse
    {
        $user = auth()->user();

        if (!$user->hasRole(['Administrador', 'Coordinador'])) {
            return redirect()->back()
                ->with('error', 'No tienes permisos para realizar esta acción.');
        }

        abort_unless(EventoParticipante::paraGestion($user)->whereKey($participante->id)->exists(), 404);
        $validated = $request->validate([
            'programacion' => 'required|string|max:1000',
            'aula' => 'required|string|max:100',
            'horario' => ['required', 'date_format:H:i'],
            'evaluador_id' => 'required|integer',
            'segundo_evaluador_id' => 'nullable|integer|different:evaluador_id',
        ], [
            'programacion.required' => 'La programación es obligatoria.',
            'aula.required' => 'El aula es obligatoria.',
            'horario.required' => 'Selecciona la hora de la ponencia.',
            'horario.date_format' => 'Selecciona una hora válida de la ponencia.',
            'evaluador_id.required' => 'Debes seleccionar un evaluador.',
            'segundo_evaluador_id.different' => 'Selecciona dos evaluadores distintos.',
        ]);

        return DB::transaction(function () use ($participante, $validated, $user, $vencimiento) {
            $evento = Evento::lockForUpdate()->findOrFail($participante->evento_id);
            $actual = EventoParticipante::paraGestion($user)->lockForUpdate()->findOrFail($participante->id);
            if ($vencimiento->rechazarSiVencio($actual, $evento) || $actual->rechazo_por_plazo) {
                return back()->with('error', EventoParticipante::MOTIVO_VENCIMIENTO);
            }
            if ($actual->estado !== 'pendiente') {
                return back()->with('error', 'Esta propuesta ya fue revisada.');
            }

            $candidatos = $this->candidatosAEvaluar($actual->sectorAcademico());
            foreach (['evaluador_id', 'segundo_evaluador_id'] as $campo) {
                if (isset($validated[$campo]) && ! (clone $candidatos)->whereKey($validated[$campo])->exists()) {
                    throw ValidationException::withMessages([$campo => 'Selecciona un jurado o tutor del sector académico de la propuesta.']);
                }
            }

            $actual->update($validated + [
                'estado' => 'aprobado',
                'fecha_revision' => now(),
                'revisado_por' => $user->id,
                'segundo_evaluador_id' => null,
                'estado_evaluacion' => 'sin_evaluar',
            ]);

            $this->avisarAEvaluadores($actual, $user);

            return back()->with('success', 'Propuesta aprobada. El equipo evaluador ya fue notificado.');
        }, 3);
    }

    public function rechazarPropuesta(Request $request, EventoParticipante $participante, VencimientoPropuestas $vencimiento): RedirectResponse
    {
        $user = auth()->user();

        if (!$user->hasRole(['Administrador', 'Coordinador'])) {
            return redirect()->back()
                ->with('error', 'No tienes permisos para realizar esta acción.');
        }

        abort_unless(EventoParticipante::paraGestion($user)->whereKey($participante->id)->exists(), 404);
        $validated = $request->validate([
            'motivo_rechazo' => 'required|string|max:1000',
        ], [
            'motivo_rechazo.required' => 'Debes proporcionar un motivo de rechazo.',
        ]);

        return DB::transaction(function () use ($participante, $validated, $user, $vencimiento) {
            $evento = Evento::lockForUpdate()->findOrFail($participante->evento_id);
            $actual = EventoParticipante::paraGestion($user)->lockForUpdate()->findOrFail($participante->id);
            if ($vencimiento->rechazarSiVencio($actual, $evento) || $actual->rechazo_por_plazo) {
                return back()->with('error', EventoParticipante::MOTIVO_VENCIMIENTO);
            }
            if ($actual->estado !== 'pendiente') {
                return back()->with('error', 'Esta propuesta ya fue revisada.');
            }

            $actual->update([
                'estado' => 'rechazado',
                'motivo_rechazo' => $validated['motivo_rechazo'],
                'fecha_revision' => now(),
                'revisado_por' => $user->id,
            ]);

            return back()->with('success', 'Propuesta rechazada. El estudiante puede consultar el motivo en «Mis inscripciones».');
        }, 3);
    }

    private function candidatosAEvaluar(array $sector): Builder
    {
        $consulta = User::whereHas('roles', fn ($roles) => $roles->whereIn('name', \App\Support\RolesDisponibles::filtrar(['Jurado', 'Docente/Tutor'])))
            ->where('estado', 'activo')
            ->verificados();
        if ($sector['programa']) {
            return $consulta->where('programa', $sector['programa']);
        }

        return $sector['facultad'] ? $consulta->where('facultad', $sector['facultad']) : $consulta->whereRaw('1 = 0');
    }

    public function proyectosAsignados(): Response
    {
        $user = auth()->user();

        if (!$user->hasRole(['Jurado', 'Docente/Tutor'])) {
            abort(403, 'No tienes permisos para acceder a esta sección.');
        }

        $asignados = EventoParticipante::porEvaluador($user->id)
            ->where('estado', 'aprobado');

        // Esta pantalla es la bandeja de trabajo: sólo lo que falta por
        // calificar. Las notas ya puestas se consultan en "Mis evaluaciones".
        $proyectos = (clone $asignados)
            ->whereNot(fn ($q) => $q->evaluadasPor($user->id))
            ->with(['evento', 'usuario'])
            ->orderBy('created_at')
            ->get();
        $proyectos->each(function (EventoParticipante $propuesta) {
            $propuesta->ventana_evaluacion = $propuesta->evento->ventanaEvaluacion();
        });

        return Inertia::render('Eventos/ProyectosAsignados', [
            'proyectos' => $proyectos,
            'totalEvaluados' => (clone $asignados)->evaluadasPor($user->id)->count(),
            'auth' => [
                'user' => $user->load('roles'),
            ],
        ]);
    }

    public function mostrarFormularioEvaluacion(EventoParticipante $participante): Response
    {
        $user = auth()->user();

        abort_unless($participante->estado === 'aprobado' && in_array($user->id, $participante->evaluadorIds(), true), 403);

        $participante->load(['evento', 'usuario']);

        // El jurado ve el contenido del formato, no la identificación ni el
        // teléfono de los integrantes (datos personales que no necesita).
        if ($formato = $participante->formato_inscripcion) {
            $formato['integrantes'] = collect($formato['integrantes'] ?? [])
                ->map(fn ($i) => array_diff_key($i, array_flip(['identificacion', 'telefono'])))->all();
            $participante->setAttribute('formato_inscripcion', $formato);
        }

        $evaluacionExistente = $participante->evaluaciones()
            ->where('jurado_id', $user->id)
            ->where('estado', 'Evaluado')
            ->with('detalleEvaluaciones.criterio')
            ->first();
        $ventana = $participante->evento->ventanaEvaluacion();
        $calificacion = $participante->calificacionDelEvaluador($evaluacionExistente);
        $proximoCambio = match ($ventana) {
            'pendiente' => $participante->evento->fecha_inicio,
            'abierta' => $participante->evento->fecha_fin,
            default => null,
        };

        $rubrica = $ventana === 'abierta' && ! $calificacion
            ? $participante->evento->rubricaParaModalidad($participante->modalidad)
            : null;

        return Inertia::render('Eventos/EvaluarProyecto', [
            'participante' => $participante->makeHidden(['nota_final', 'analisis_proyecto', 'fortalezas', 'debilidades', 'recomendaciones']),
            'rubricas' => $rubrica ? [$rubrica] : [],
            'evaluacionExistente' => $evaluacionExistente,
            'calificacion' => $calificacion,
            'ventanaEvaluacion' => $ventana,
            'evaluacionCambiaEnMs' => $proximoCambio && ! $calificacion
                ? max(0, (int) now()->diffInMilliseconds($proximoCambio, false))
                : null,
            'auth' => [
                'user' => $user->load('roles'),
            ],
        ]);
    }

    /**
     * Guarda la evaluación de cada persona asignada con la rúbrica del evento.
     * La propuesta publica su nota cuando completa todas las asignaciones.
     */
    public function evaluarProyecto(Request $request, EventoParticipante $participante): RedirectResponse
    {
        $user = auth()->user();

        abort_unless($participante->estado === 'aprobado' && in_array($user->id, $participante->evaluadorIds(), true), 403);
        if ($participante->evento->ventanaEvaluacion() !== 'abierta') {
            return back()->with('error', 'Solo puedes calificar entre el inicio y el cierre del evento.');
        }

        $validated = $request->validate([
            'rubrica_id' => 'nullable|integer',
            'puntajes' => 'required|array',
            'puntajes.*' => 'required|integer|min:1',
            'analisis_proyecto' => 'required|string|max:2000',
            'fortalezas' => 'required|string|max:1000',
            'debilidades' => 'required|string|max:1000',
            'recomendaciones' => 'required|string|max:1000',
        ], [
            'puntajes.required' => 'Debes calificar cada criterio de la rúbrica.',
            'analisis_proyecto.required' => 'El análisis del proyecto es obligatorio.',
            'fortalezas.required' => 'Debes indicar las fortalezas del proyecto.',
            'debilidades.required' => 'Debes indicar las debilidades del proyecto.',
            'recomendaciones.required' => 'Las recomendaciones son obligatorias.',
        ]);

        return DB::transaction(function () use ($validated, $user, $participante) {
            $evento = Evento::query()->lockForUpdate()->findOrFail($participante->evento_id);
            $participante = EventoParticipante::query()->lockForUpdate()->findOrFail($participante->id);
            abort_unless($participante->estado === 'aprobado' && in_array($user->id, $participante->evaluadorIds(), true), 403);
            if ($evento->ventanaEvaluacion() !== 'abierta') {
                return back()->with('error', 'Solo puedes calificar entre el inicio y el cierre del evento.');
            }
            if (EventoParticipante::whereKey($participante->id)->evaluadasPor($user->id)->exists()) {
                return back()->with('error', 'Ya guardaste tu evaluación de esta propuesta.');
            }

            $asignada = $evento->rubricaParaModalidad($participante->modalidad);
            $rubrica = $asignada ? Rubrica::query()->lockForUpdate()->find($asignada->id) : null;
            if ($rubrica) {
                $rubrica->setRelation('criterios', $rubrica->criterios()->lockForUpdate()->get());
            }
            if (! $rubrica || ! $rubrica->completa || $rubrica->evento_id !== $asignada->evento_id || $rubrica->modalidad !== $asignada->modalidad) {
                throw ValidationException::withMessages(['rubrica_id' => 'La propuesta aún no tiene una rúbrica de evaluación disponible.']);
            }
            if (isset($validated['rubrica_id']) && (int) $validated['rubrica_id'] !== $rubrica->id) {
                throw ValidationException::withMessages(['rubrica_id' => 'Solo puedes usar la rúbrica asignada por el evento.']);
            }

            $criterios = $rubrica->criterios->keyBy('id');
            $puntajes = collect($validated['puntajes']);
            if ($criterios->keys()->diff($puntajes->keys())->isNotEmpty() || $puntajes->keys()->diff($criterios->keys())->isNotEmpty()) {
                throw ValidationException::withMessages(['puntajes' => 'Califica todos los criterios de la rúbrica del evento.']);
            }

            foreach ($puntajes as $criterioId => $puntaje) {
                $criterio = $criterios[$criterioId];
                if ($puntaje > $criterio->puntaje_maximo) {
                    throw ValidationException::withMessages([
                        "puntajes.{$criterioId}" => "El puntaje para «{$criterio->criterio}» debe estar entre 1 y {$criterio->puntaje_maximo}.",
                    ]);
                }
            }

            $evaluacion = Evaluacion::updateOrCreate(
                [
                    'evento_participante_id' => $participante->id,
                    'jurado_id' => $user->id,
                ],
                [
                    'rubrica_id' => $rubrica->id,
                    'observaciones' => $validated['analisis_proyecto'],
                    'retroalimentacion_evento' => array_intersect_key($validated, array_flip(['fortalezas', 'debilidades', 'recomendaciones'])),
                    'estado' => 'Pendiente',
                ]
            );

            $evaluacion->detalleEvaluaciones()->delete();

            foreach ($puntajes as $criterioId => $puntaje) {
                $evaluacion->detalleEvaluaciones()->create([
                    'criterio_id' => $criterioId,
                    'puntaje' => $puntaje,
                ]);
            }

            $evaluacion->completarEvaluacion();

            $evaluaciones = $participante->evaluaciones()->whereIn('jurado_id', $participante->evaluadorIds())
                ->where('estado', 'Evaluado')->with('jurado:id,name')->orderBy('id')->get();
            $completa = $evaluaciones->count() === count($participante->evaluadorIds());

            if ($completa) {
                $resultado = [
                    'nota_final' => round($evaluaciones->avg('nota_final'), 2),
                    'estado_evaluacion' => 'evaluado',
                    'fecha_evaluacion' => now(),
                ];
                foreach (['analisis_proyecto', 'fortalezas', 'debilidades', 'recomendaciones'] as $campo) {
                    $resultado[$campo] = $evaluaciones->map(function (Evaluacion $nota) use ($campo, $evaluaciones) {
                        $texto = $campo === 'analisis_proyecto' ? $nota->observaciones : ($nota->retroalimentacion_evento[$campo] ?? '');

                        return $evaluaciones->count() > 1 ? "{$nota->jurado->name}: {$texto}" : $texto;
                    })->implode("\n\n");
                }
                $participante->update($resultado);
            } else {
                $participante->update(['estado_evaluacion' => 'en_revision']);
            }

            return redirect()->route('proyectos.asignados')->with('success', $completa
                ? 'Evaluación guardada. El estudiante ya puede consultar el resultado.'
                : 'Tu evaluación se guardó. El resultado se publicará cuando se complete la otra evaluación.');
        });
    }

    /**
     * Avisa al jurado de que tiene un proyecto nuevo por evaluar.
     *
     * Antes la asignación era silenciosa: el jurado sólo se enteraba si entraba
     * por su cuenta a "Evaluar proyectos".
     */
    private function avisarAEvaluadores(EventoParticipante $participante, User $asignadoPor): void
    {
        $participante->loadMissing('evento');

        $titulo = $participante->titulo_proyecto ?: 'un proyecto';
        $evento = $participante->evento?->titulo;

        $detalles = array_filter([
            $evento ? "Evento: {$evento}" : null,
            $participante->aula ? "Aula: {$participante->aula}" : null,
            $participante->horario ? "Horario: {$participante->horario}" : null,
        ]);

        \App\Models\Notificacion::crearParaUsuarios(
            $participante->evaluadorIds(),
            'Tienes un proyecto nuevo por evaluar',
            "Se te asignó «{$titulo}» para evaluar."
                . ($detalles ? ' ' . implode(' · ', $detalles) . '.' : '')
                . ' Podrás calificar durante el evento.',
            'info',
            [
                'evento_participante_id' => $participante->id,
                'evento_id' => $participante->evento_id,
                'url' => route('proyectos.formulario-evaluacion', $participante->id, false),
            ],
            $asignadoPor->id
        );
    }

    /**
     * Datos de la propuesta rechazada que el estudiante puede corregir.
     *
     * Se envían a la pantalla para dos cosas: mostrar el motivo del rechazo
     * sin que el estudiante tenga que ir a otra pantalla a buscarlo, y
     * prellenar el formulario de reenvío con lo que ya había escrito, para
     * que sólo tenga que corregir lo que el revisor señaló.
     */
    private function agregarEstadoInscripcion(Evento $evento, ?EventoParticipante $participacion): void
    {
        $evento->esta_inscrito = $participacion
            && in_array($participacion->estado, ['pendiente', ...EventoParticipante::ESTADOS_ACEPTADOS], true);
        $evento->estado_inscripcion = $participacion?->estado;
        $evento->puede_cancelar_inscripcion = $participacion?->puedeCancelar($evento) ?? false;
        $evento->fue_rechazado = $participacion?->estado === 'rechazado';
        $evento->propuesta_rechazada = $evento->fue_rechazado
            ? $this->propuestaRechazadaPayload($participacion)
            : null;
    }

    private function propuestaRechazadaPayload(EventoParticipante $participacion): array
    {
        return [
            'version_proyecto_id' => $participacion->version_proyecto_id,
            'motivo_rechazo' => $participacion->motivo_rechazo,
            'rechazo_por_plazo' => $participacion->rechazo_por_plazo,
            'fecha_revision' => $participacion->fecha_revision,
            'titulo_proyecto' => $participacion->titulo_proyecto,
            'formato_inscripcion' => $participacion->formato_inscripcion,
            'descripcion_proyecto' => $participacion->descripcion_proyecto,
            'modalidad' => $participacion->modalidad,
            'area_participacion' => $participacion->area_participacion,
            'intentos_envio' => $participacion->intentos_envio,
        ];
    }

    private function documentosParaPostular(User $usuario): array
    {
        if (! $this->puedePostular($usuario)) {
            return [];
        }

        $proyectos = Proyecto::postulablesPor($usuario)
            ->with(['ultimaVersion', 'autor:id,name,email,programa', 'coautores:id,name,email,programa', 'semillero:id,nombre,facultad,programa'])
            ->get()
            ->filter(fn (Proyecto $proyecto) => $proyecto->ultimaVersion && Storage::exists($proyecto->ultimaVersion->archivo))
            ->sortByDesc(fn (Proyecto $proyecto) => [$proyecto->ultimaVersion->created_at, $proyecto->ultimaVersion->id]);

        if ($proyectos->isEmpty()) {
            return [];
        }

        $formatosAnteriores = EventoParticipante::query()
            ->whereNotNull('evento_participantes.formato_inscripcion')
            ->join('versiones_proyecto', 'versiones_proyecto.id', '=', 'evento_participantes.version_proyecto_id')
            ->whereIn('versiones_proyecto.proyecto_id', $proyectos->modelKeys())
            ->orderByDesc('evento_participantes.updated_at')
            ->get(['versiones_proyecto.proyecto_id', 'evento_participantes.formato_inscripcion'])
            ->unique('proyecto_id')->keyBy('proyecto_id');

        return $proyectos
            ->map(function (Proyecto $proyecto) use ($usuario, $formatosAnteriores) {
                $sector = EventoParticipante::sectorDelProyecto($proyecto, $usuario);

                return [
                    'id' => $proyecto->ultimaVersion->id,
                    'titulo' => $proyecto->titulo,
                    'resumen' => $proyecto->resumen,
                    'nombre_archivo' => $proyecto->ultimaVersion->nombre_archivo,
                    'participantes' => $proyecto->participantesParaEvento(),
                    // Área que se asigna sola al postular (según el semillero).
                    'area_participacion' => CatalogosEvento::areaParaFacultad($sector['facultad']),
                    'programa' => $sector['programa'],
                    'facultad' => $sector['facultad'],
                    'semillero' => $proyecto->semillero?->nombre,
                    // Lo último que el equipo diligenció para este proyecto: se
                    // precarga para no reescribirlo en cada evento.
                    'formato_anterior' => $formatosAnteriores[$proyecto->id]->formato_inscripcion ?? null,
                ];
            })->values()->all();
    }

    /**
     * PDF del formato de inscripción que el equipo diligenció, con la
     * estructura del formato oficial (para archivarlo o enviarlo a RedCOLSI).
     * Lo ven: la gestión de ese programa, los jurados asignados y el equipo.
     */
    public function formatoInscripcionPdf(EventoParticipante $participante): \Symfony\Component\HttpFoundation\Response
    {
        $user = auth()->user();
        abort_unless($participante->formato_inscripcion, 404, 'Esta propuesta no tiene formato de inscripción.');
        abort_unless($this->puedeVerFormato($user, $participante), 403);

        $participante->load(['evento:id,titulo,fecha_inicio', 'versionProyecto.proyecto.semillero:id,nombre']);
        $sector = $participante->sectorAcademico();

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.formato_inscripcion', [
            'propuesta' => $participante,
            'formato' => $participante->formato_inscripcion,
            'semillero' => $participante->versionProyecto?->proyecto?->semillero?->nombre,
            'programa' => $sector['programa'],
            'logo' => \App\Support\RecursosPdf::logo(),
        ])->setPaper('letter');

        return $pdf->download('formato_inscripcion_' . Str::slug($participante->titulo_proyecto ?: 'propuesta') . '.pdf');
    }

    /** Gestión del programa, jurados asignados o integrantes del equipo. */
    private function puedeVerFormato(User $user, EventoParticipante $participante): bool
    {
        if ($user->hasRole(['Administrador', 'Coordinador'])
            && EventoParticipante::paraGestion($user)->whereKey($participante->id)->exists()) {
            return true;
        }
        if (in_array($user->id, $participante->evaluadorIds(), true)) {
            return true;
        }

        return $participante->user_id === $user->id
            || collect($participante->participantes ?? [])->pluck('email')
                ->map(fn ($c) => mb_strtolower((string) $c))->contains(mb_strtolower($user->email));
    }

    /** Lo que necesita el formulario para diligenciar el formato de cada modalidad. */
    private function formatosParaFormulario(): array
    {
        return [
            'formatos' => FormatosInscripcion::definiciones(),
            'modalidadesInvestigacion' => FormatosInscripcion::MODALIDADES_INVESTIGACION,
            'porModalidad' => collect(CatalogosEvento::MODALIDADES)->mapWithKeys(fn ($m) => [$m => FormatosInscripcion::paraModalidad($m)])->all(),
            'niveles' => FormatosInscripcion::NIVELES_FORMACION,
            'semestresPorPrograma' => CatalogoAcademico::SEMESTRES,
            'semestresPorDefecto' => CatalogoAcademico::SEMESTRES_POR_DEFECTO,
            'subareasArtes' => FormatosInscripcion::SUBAREAS_ARTES,
            'consentimiento' => FormatosInscripcion::CONSENTIMIENTO,
            'limites' => FormatosInscripcion::LIMITES,
        ];
    }

    /**
     * Orden de pago de la propuesta (modalidad paga). Su referencia única es la
     * que la pasarela devuelve en el webhook para confirmar el pago.
     *
     *  - Gratis: no hay orden; se anulan las que quedaran pendientes.
     *  - Ya pagada: se respeta (un reenvío por corrección no cobra otra vez).
     *  - Pendiente con el mismo valor: se reutiliza.
     *  - Si cambió el valor (otra modalidad): se anula la vieja y se crea otra.
     */
    private function prepararOrdenDePago(EventoParticipante $participacion, float $precio): void
    {
        if (in_array($participacion->estado_pago, ['pagado', 'pagado_sin_cupo'], true)) {
            return;
        }

        $pendiente = $participacion->pagos()->where('estado', 'pendiente')->latest('id')->first();

        if ($precio <= 0) {
            $participacion->pagos()->where('estado', 'pendiente')->update(['estado' => 'anulado']);
            $participacion->update(['estado_pago' => null]);

            return;
        }

        if (! $pendiente || (float) $pendiente->monto !== round($precio, 2)) {
            $pendiente?->update(['estado' => 'anulado']);
            Pago::create([
                'evento_participante_id' => $participacion->id,
                'referencia' => Pago::nuevaReferencia($participacion->id),
                'monto' => $precio,
                'moneda' => 'COP',
            ]);
        }

        $participacion->update(['estado_pago' => 'pendiente']);
    }

    private function puedePostular(User $usuario): bool
    {
        return $usuario->hasRole('Estudiante') && ! $usuario->hasRole('Docente/Tutor');
    }

    private function rubricasOrdenadas(Evento $evento): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $evento->rubricas()->orderByDesc('es_principal')
            ->orderByRaw('CASE WHEN modalidad IS NULL THEN 0 ELSE 1 END')
            ->orderBy('id');
    }

    private function normalizeEventoData(array $validated): array
    {
        if (isset($validated['modalidades_participacion'])) {
            $validated['modalidades_participacion'] = array_map(function (array $opcion): array {
                $precio = (float) ($opcion['precio'] ?? 0);

                return [
                    'modalidad' => $opcion['modalidad'],
                    'precio' => $precio > 0 ? $precio : null,
                    'enlace_pago' => $precio > 0 ? ($opcion['enlace_pago'] ?? null) : null,
                ];
            }, $validated['modalidades_participacion']);

            $validated['precio'] = min(array_map(fn (array $opcion) => $opcion['precio'] ?? 0, $validated['modalidades_participacion']));
        }

        // Estos campos son opcionales: si el formulario no los envía, la clave
        // no existe en los datos validados y acceder a ella provocaba un error.
        foreach (['cupo_maximo', 'ubicacion', 'fecha_fin'] as $campo) {
            $validated[$campo] = ($validated[$campo] ?? null) ?: null;
        }
        foreach (['fecha_inicio', 'fecha_fin'] as $campo) {
            if (isset($validated[$campo])) {
                $validated[$campo] = Carbon::parse($validated[$campo])
                    ->setTimezone(config('app.timezone'))->toDateTimeString();
            }
        }

        if (isset($validated['alcance_facultades'])) {
            if ($validated['alcance_facultades'] === 'todas') {
                $validated['facultades_permitidas'] = null;
            }

            unset($validated['alcance_facultades']);
        }

        return $validated;
    }
}
