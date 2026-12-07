/*
 * Barème détaillé (syntaxe AMC) dans l'éditeur : ce qui est envoyé au serveur pour l'aperçu.
 */

/** Section qui précède l'élément i, ou null. */
export function sectionOf(items, i) {
    for (let j = i - 1; j >= 0; j--) {
        if (items[j].k === 'sec') return items[j];
    }
    return null;
}

/** Paramètres de l'aperçu : la question sans ses textes, et les barèmes de sa section. */
export function scoringQuery(item, section) {
    const q = {
        ty: item.ty,
        p: Number(item.p) || 0,
        s: item.s || '',
        a: item.a.map((a) => ({ ok: Boolean(a.ok), s: a.s || '' })),
        ss: section?.ss || '',
        sm: section?.sm || '',
    };
    return new URLSearchParams({ q: JSON.stringify(q) }).toString();
}
