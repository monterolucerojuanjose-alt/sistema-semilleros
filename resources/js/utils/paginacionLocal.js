import { computed, nextTick, ref, watch } from 'vue';

export function usePaginacionLocal(lista, porPagina, filtros = []) {
    const actual = ref(1);
    const inicioLista = ref(null);
    const totalPaginas = computed(() => Math.max(1, Math.ceil(lista.value.length / porPagina)));

    const pagina = computed({
        get: () => Math.min(actual.value, totalPaginas.value),
        async set(numero) {
            if (numero === pagina.value) return;

            actual.value = numero;
            await nextTick();
            inicioLista.value?.focus({ preventScroll: true });
            inicioLista.value?.scrollIntoView({ block: 'start' });
        },
    });

    watch(totalPaginas, (total) => { actual.value = Math.min(actual.value, total); });
    if (filtros.length) {
        watch(filtros, () => { actual.value = 1; });
    }

    const elementos = computed(() => {
        const inicio = (pagina.value - 1) * porPagina;
        return lista.value.slice(inicio, inicio + porPagina);
    });

    return { pagina, elementos, inicioLista };
}
