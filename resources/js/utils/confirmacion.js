import { shallowRef } from 'vue';

export const confirmacionActiva = shallowRef(null);
let resolver;

export function confirmarAccion({ titulo, mensaje, accion, peligrosa = false }) {
    if (confirmacionActiva.value) {
        return Promise.resolve(false);
    }

    return new Promise((resolve) => {
        resolver = resolve;
        confirmacionActiva.value = { titulo, mensaje, accion, peligrosa };
    });
}

export function resolverConfirmacion(aceptada) {
    if (!resolver) {
        return;
    }

    const terminar = resolver;
    resolver = undefined;
    confirmacionActiva.value = null;
    terminar(aceptada);
}
