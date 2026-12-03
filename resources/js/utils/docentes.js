/**
 * El rol Docente/Tutor se puede apagar (DOCENTES_ACTIVOS en el .env). Si está
 * apagado, las pantallas no mencionan a los docentes.
 */
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

export const useDocentesActivos = () => {
    const pagina = usePage();
    return computed(() => !!pagina.props.docentesActivos);
};
