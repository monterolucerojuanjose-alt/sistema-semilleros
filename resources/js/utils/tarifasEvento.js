const pesosColombianos = new Intl.NumberFormat('es-CO', {
    style: 'currency',
    currency: 'COP',
    currencyDisplay: 'code',
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
});

export const formatearTarifa = (precio) => Number(precio) > 0 ? pesosColombianos.format(precio) : 'Gratis';

export const resumirTarifas = (opciones) => {
    const precios = opciones.map(({ precio }) => Number(precio ?? 0));
    const menor = Math.min(...precios);
    const mayor = Math.max(...precios);

    if (menor === mayor) return formatearTarifa(menor);
    if (menor === 0) return 'Modalidades gratuitas y de pago';
    return `Desde ${formatearTarifa(menor)}`;
};
