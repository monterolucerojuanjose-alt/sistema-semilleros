export function normalizarBusqueda(texto) {
    return (texto ?? '').toString().trim().toLowerCase().normalize('NFD').replace(/\p{Diacritic}/gu, '');
}
