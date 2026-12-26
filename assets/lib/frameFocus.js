/*
 * Zone rechargée seule (Turbo Frame) : retrouver, dans le nouveau contenu, l'élément qui avait le focus.
 */
const FOCUSABLE = 'a[href], button, input, select, textarea, summary, [tabindex]';

/** Ce qui reconnaît un élément d'un chargement à l'autre. */
const signature = (element) => [
    element.tagName,
    element.id,
    element.getAttribute('name') ?? '',
    element.getAttribute('href') ?? element.form?.getAttribute('action') ?? '',
    element.id ? '' : element.textContent.replace(/\s+/g, ' ').trim(),
].join('|');

/** À appeler avant le remplacement ; renvoie de quoi rendre le focus après. */
export function rememberFocus(frame) {
    const active = document.activeElement;
    if (active === frame || !frame.contains(active)) return () => {};
    const wanted = signature(active);

    return (fallback) => {
        if (document.activeElement && document.activeElement !== document.body) return;
        const same = [...frame.querySelectorAll(FOCUSABLE)].find((element) => signature(element) === wanted);
        (same ?? fallback)?.focus({ preventScroll: true });
    };
}
