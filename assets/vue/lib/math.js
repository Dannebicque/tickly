import katex from 'katex';

const ESCAPES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };

export const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (c) => ESCAPES[c]);

/**
 * Transforme un texte contenant des formules $…$ en HTML sûr :
 * le texte est échappé, les formules sont rendues par KaTeX (HTML + MathML).
 */
export function mathToHtml(text) {
    return String(text ?? '')
        .split(/(\$[^$]+\$)/)
        .map((part, i) => {
            if (i % 2 === 0) {
                return escapeHtml(part);
            }
            try {
                return katex.renderToString(part.slice(1, -1), { throwOnError: false, output: 'htmlAndMathml' });
            } catch {
                return `<i>${escapeHtml(part.slice(1, -1))}</i>`;
            }
        })
        .join('');
}
