/**
 * Ordena un texto largo escrito o pegado por el usuario (por ejemplo, la
 * descripción de un evento copiada de un PDF) en bloques legibles:
 *   - párrafos, uniendo las líneas que el PDF cortó a mitad de frase;
 *   - títulos (líneas cortas sin punto final, seguidas de un párrafo);
 *   - listas (líneas que empiezan con ●, •, -, *, ▪, ◦ o «1.»).
 *
 * Devuelve [{ tipo: 'parrafo' | 'titulo' | 'lista', texto?, items? }].
 */
const VINETA = /^\s*(?:[●•▪◦‣∙·*–-]|\d{1,2}[.)])\s+/;
const FIN_DE_FRASE = /[.:;!?»”)]$/;

const percentil = (valores, p) => {
    if (!valores.length) return 0;
    const ordenados = [...valores].sort((a, b) => a - b);
    return ordenados[Math.min(ordenados.length - 1, Math.floor(p * ordenados.length))];
};

export function formatearTexto(texto) {
    const lineas = String(texto ?? '').replace(/\r\n?/g, '\n').split('\n').map((l) => l.replace(/\s+$/, ''));
    const conTexto = lineas.filter((l) => l.trim());
    if (!conTexto.length) return [];

    // ¿El texto viene con cortes de línea a mitad de frase (pegado de un PDF)?
    const anchoTipico = percentil(conTexto.map((l) => l.trim().length), 0.8);
    const sinCierre = conTexto.filter((l) => !FIN_DE_FRASE.test(l.trim())).length / conTexto.length;
    const cortado = conTexto.length >= 6 && anchoTipico >= 45 && sinCierre > 0.35;

    const bloques = [];
    let actual = null; // bloque abierto (párrafo o ítem de lista)
    let anterior = '';

    const cerrar = () => { actual = null; };
    const esTitulo = (linea, indice) => {
        const limpia = linea.trim();
        const siguiente = lineas.slice(indice + 1).find((l) => l.trim()) ?? '';
        return limpia.length <= 60 && !FIN_DE_FRASE.test(limpia) && !VINETA.test(limpia)
            && /^[A-ZÁÉÍÓÚÑ0-9¿¡"«]/.test(limpia)
            && (!anterior.trim() || FIN_DE_FRASE.test(anterior.trim()))
            && /^[A-ZÁÉÍÓÚÑ¿¡"«●•▪◦*-]/.test(siguiente.trim())
            && limpia.split(/\s+/).length <= 8;
    };

    lineas.forEach((linea, indice) => {
        const limpia = linea.trim();
        if (!limpia) { cerrar(); anterior = ''; return; }

        if (VINETA.test(limpia)) {
            const item = limpia.replace(VINETA, '');
            let lista = bloques[bloques.length - 1];
            if (!lista || lista.tipo !== 'lista' || !actual) {
                lista = { tipo: 'lista', items: [] };
                bloques.push(lista);
            }
            lista.items.push(item);
            actual = { lista, indice: lista.items.length - 1 };
        } else if (cortado && esTitulo(linea, indice)) {
            bloques.push({ tipo: 'titulo', texto: limpia });
            cerrar();
        } else {
            // Línea que continúa la anterior: en un texto cortado, si la línea
            // previa llegaba al ancho normal (no era el final de un párrafo).
            const continua = actual && (cortado
                ? anterior.trim().length >= anchoTipico * 0.75 || !FIN_DE_FRASE.test(anterior.trim())
                : false);
            if (continua) {
                if (actual.lista) actual.lista.items[actual.indice] += ' ' + limpia;
                else actual.bloque.texto += ' ' + limpia;
            } else {
                const bloque = { tipo: 'parrafo', texto: limpia };
                bloques.push(bloque);
                actual = { bloque };
            }
        }
        anterior = linea;
    });

    return bloques.map((b) => (b.tipo === 'lista'
        ? { ...b, items: b.items.map((i) => i.replace(/\s{2,}/g, ' ').trim()) }
        : { ...b, texto: b.texto.replace(/\s{2,}/g, ' ').trim() }));
}
