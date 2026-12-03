/**
 * Datos del formato de inscripción en el formulario de postulación
 * (ver Components/FormatoInscripcionModalidad.vue).
 */

/** Formato vacío, con los datos de la universidad ya escritos. */
export const formatoVacio = () => ({
    artes: false,
    generales: {
        pais: 'Colombia',
        nodo: 'Nariño',
        institucion: 'Universidad Mariana',
        subarea: '',
    },
    integrantes: [],
    contenido: {},
    consentimiento: false,
});

/**
 * Copia en el formulario un formato ya diligenciado (el de una propuesta
 * rechazada que se corrige, o el último enviado para el mismo proyecto).
 * El consentimiento no se copia: se vuelve a aceptar en cada envío.
 */
export const aplicarFormatoGuardado = (destino, guardado) => {
    if (!guardado) return;
    destino.artes = guardado.formato === 'artes';
    Object.assign(destino.generales, {
        pais: guardado.generales?.pais ?? destino.generales.pais,
        nodo: guardado.generales?.nodo ?? destino.generales.nodo,
        institucion: guardado.generales?.institucion ?? destino.generales.institucion,
        subarea: guardado.generales?.subarea ?? '',
    });
    // Formatos anteriores guardaban nivel y semestre una sola vez para todo el
    // equipo («6.º semestre»); se usan como punto de partida de cada integrante.
    const nivelComun = guardado.generales?.nivel_formacion ?? '';
    const semestreComun = parseInt(guardado.generales?.semestre, 10) || '';
    destino.integrantes.splice(0, destino.integrantes.length, ...(guardado.integrantes ?? []).map((i) => ({
        nombre: i.nombre,
        email: i.email,
        programa: i.programa ?? null,
        nivel_formacion: i.nivel_formacion ?? nivelComun,
        semestre: i.semestre ?? semestreComun,
        identificacion: i.identificacion ?? '',
        telefono: i.telefono ?? '',
        ponente: !!i.ponente,
    })));
    destino.contenido = Object.fromEntries((guardado.contenido ?? []).map((c) => [c.clave, c.texto ?? '']));
};
