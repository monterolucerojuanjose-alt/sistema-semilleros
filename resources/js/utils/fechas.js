import { computed, onMounted, onUnmounted, ref } from 'vue';

export function useHoraProgramacion(zonaHoraria) {
    const minutoActual = () => Math.floor(Date.now() / 60_000);
    const minuto = ref(minutoActual());
    const formato = new Intl.DateTimeFormat('en-CA', {
        timeZone: zonaHoraria,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    });

    let reloj;
    onMounted(() => { reloj = setInterval(() => { minuto.value = minutoActual(); }, 1000); });
    onUnmounted(() => clearInterval(reloj));

    return computed(() => {
        const partes = Object.fromEntries(formato.formatToParts(minuto.value * 60_000).map(({ type, value }) => [type, value]));
        return `${partes.year}-${partes.month}-${partes.day}T${partes.hour}:${partes.minute}`;
    });
}

