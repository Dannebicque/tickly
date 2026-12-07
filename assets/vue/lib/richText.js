/*
 * Mise en forme des textes du sujet, comme App\Exam\RichText côté serveur :
 *
 *   ```python        bloc de code sur ses propres lignes, langage facultatif
 *   print("x")
 *   ```
 *   `x = 1`          code dans la phrase
 *
 * Le reste est du texte avec ses formules $…$ (KaTeX). Le code n'est jamais lu comme une formule.
 */
import { escapeHtml, mathToHtml } from './math.js';

const PATTERN = /```([A-Za-z0-9+#._-]*)[ \t]*\r?\n([\s\S]*?)\r?\n?[ \t]*```|`([^`\n]+)`/g;

/** @returns {Array<{t: string}|{c: string, lang: string, b: boolean}>} */
export function richTokens(text) {
    const source = String(text ?? '');
    const tokens = [];
    let offset = 0;
    let afterBlock = false;
    const pushText = (t) => {
        if (t) tokens.push({ t });
    };
    for (const m of source.matchAll(PATTERN)) {
        const block = m[2] !== undefined;
        let before = source.slice(offset, m.index);
        // Le saut de ligne qui entoure un bloc appartient au bloc
        if (afterBlock) before = before.replace(/^\r?\n/, '');
        if (block) before = before.replace(/\r?\n$/, '');
        pushText(before);
        tokens.push(block ? { c: m[2], lang: (m[1] || '').toLowerCase(), b: true } : { c: m[3], lang: '', b: false });
        offset = m.index + m[0].length;
        afterBlock = block;
    }
    let rest = source.slice(offset);
    if (afterBlock) rest = rest.replace(/^\r?\n/, '');
    pushText(rest);
    return tokens;
}

/** Texte du sujet → HTML sûr : texte échappé, formules KaTeX, code en chasse fixe. */
export function richToHtml(text) {
    return richTokens(text).map((token) => {
        if (token.t !== undefined) return mathToHtml(token.t);
        const code = escapeHtml(token.c);
        const lang = token.lang ? ` data-lang="${escapeHtml(token.lang)}"` : '';
        return token.b ? `<pre class="paper-code"${lang}><code>${code}</code></pre>` : `<code class="paper-code-inline">${code}</code>`;
    }).join('');
}

/** Résumé sur une ligne (liste des questions) : un bloc de code devient « [code python] ». */
export function richSummaryHtml(text) {
    return richTokens(text).map((token) => {
        if (token.t !== undefined) return mathToHtml(token.t.replace(/\s*\n\s*/g, ' '));
        if (token.b) return ` [code${token.lang ? ` ${escapeHtml(token.lang)}` : ''}] `;
        return `<code>${escapeHtml(token.c)}</code>`;
    }).join('').trim();
}

/** Lignes d'un texte, en distinguant celles qui ouvrent ou ferment un bloc de code (format texte). */
export const isFence = (line) => line.trim().startsWith('```');
