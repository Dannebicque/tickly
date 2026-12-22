/*
 * Mise en forme des textes du sujet, comme App\Exam\RichText côté serveur :
 *
 *   ```python        bloc de code sur ses propres lignes, langage facultatif
 *   print("x")
 *   ```
 *   `x = 1`          code dans la phrase
 *   ![description](0123456789abcdef.png)   image envoyée avec l'épreuve, texte alternatif obligatoire
 *   [annexe:programme]                     renvoi à une annexe, affiché « annexe A »
 *   **gras**, *italique*                   dans le texte (emphasisSpans), hors formules ; \* pour un astérisque
 *
 * Le reste est du texte avec ses formules $…$ (KaTeX). Le code n'est jamais lu comme une formule.
 */
import { escapeHtml, mathToHtml } from './math.js';

const IMAGE_NAME = '[a-f0-9]{16}\\.(?:png|jpg)';
const PATTERN = new RegExp(`\`\`\`([A-Za-z0-9+#._-]*)[ \\t]*\\r?\\n([\\s\\S]*?)\\r?\\n?[ \\t]*\`\`\`|\`([^\`\\n]+)\`|!\\[([^\\]\\n]*)\\]\\((${IMAGE_NAME})\\)|\\[annexe:([a-z0-9][a-z0-9-]{0,39})\\]`, 'g');

const EMPHASIS = /\*\*(?=\S)([^\n]+?)(?<=\S)\*\*|(?<![\p{L}\p{N}*\x01])\*(?=[^\s*])([^\n*]+?)(?<=\S)\*(?![\p{L}\p{N}*])/gu;

/**
 * Texte (hors code) en morceaux simples, en gras (**…**) ou en italique (*…*), comme App\Exam\RichText::emphasis().
 * Les formules $…$ ne sont jamais coupées ; un astérisque collé à une lettre ou un chiffre (2*3*4) n'ouvre rien ; \* en écrit un.
 *
 * @returns {Array<[string, ''|'b'|'i']>}
 */
export function emphasisSpans(text) {
    const source = String(text ?? '');
    if (!source.includes('*')) return [[source, '']];
    // Formules et astérisques échappés masqués (même longueur) : ils ne servent jamais de délimiteurs
    const masked = source.replace(/(?<!\\)\$[^$]*(?<!\\)\$|\\\*/gu, (m) => '\x01'.repeat(m.length));
    const plain = (part) => part.replaceAll('\\*', '*');
    const spans = [];
    let offset = 0;
    for (const m of masked.matchAll(EMPHASIS)) {
        if (m.index > offset) spans.push([plain(source.slice(offset, m.index)), '']);
        const bold = m[1] !== undefined;
        const start = m.index + (bold ? 2 : 1);
        spans.push([plain(source.slice(start, start + (bold ? m[1] : m[2]).length)), bold ? 'b' : 'i']);
        offset = m.index + m[0].length;
    }
    if (offset < source.length) spans.push([plain(source.slice(offset)), '']);
    return spans;
}

/** Texte et formules, avec gras et italique, en HTML sûr. */
const textToHtml = (text) => emphasisSpans(text).map(([part, style]) => {
    const html = mathToHtml(part);
    return style === 'b' ? `<strong>${html}</strong>` : style === 'i' ? `<em>${html}</em>` : html;
}).join('');

/** Nom d'image tel que l'attribue le serveur (empreinte du contenu). */
export const isImageName = (name) => new RegExp(`^${IMAGE_NAME}$`).test(String(name));

/** @returns {Array<{t: string}|{c: string, lang: string, b: boolean}|{img: string, alt: string}|{ref: string}>} */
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
        if (block) tokens.push({ c: m[2], lang: (m[1] || '').toLowerCase(), b: true });
        else if (m[3] !== undefined) tokens.push({ c: m[3], lang: '', b: false });
        else if (m[5] !== undefined) tokens.push({ img: m[5], alt: m[4] });
        else tokens.push({ ref: m[6] });
        offset = m.index + m[0].length;
        afterBlock = block;
    }
    let rest = source.slice(offset);
    if (afterBlock) rest = rest.replace(/^\r?\n/, '');
    pushText(rest);
    return tokens;
}

/**
 * Texte du sujet → HTML sûr : texte échappé, formules KaTeX, code en chasse fixe, images.
 * imageUrl(nom) donne l'adresse d'une image ; sans elle, l'image est remplacée par sa description.
 * letters : lettre de chaque annexe, par clé (appendixLetters de subject.js).
 */
export function richToHtml(text, { imageUrl = null, inline = false, letters = {} } = {}) {
    return richTokens(text).map((token) => {
        if (token.t !== undefined) return textToHtml(token.t);
        if (token.ref !== undefined) return `annexe ${escapeHtml(letters[token.ref] ?? '?')}`;
        if (token.img !== undefined) {
            const alt = escapeHtml(token.alt);
            if (!imageUrl) return `<span class="paper-img-missing">[image : ${alt}]</span>`;
            return `<img class="paper-img${inline ? ' paper-img--inline' : ''}" src="${escapeHtml(imageUrl(token.img))}" alt="${alt}">`;
        }
        const code = escapeHtml(token.c);
        const lang = token.lang ? ` data-lang="${escapeHtml(token.lang)}"` : '';
        return token.b ? `<pre class="paper-code"${lang}><code>${code}</code></pre>` : `<code class="paper-code-inline">${code}</code>`;
    }).join('');
}

/** Résumé sur une ligne (liste des questions) : un bloc de code devient « [code python] ». */
export function richSummaryHtml(text) {
    return richTokens(text).map((token) => {
        if (token.t !== undefined) return textToHtml(token.t.replace(/\s*\n\s*/g, ' '));
        if (token.img !== undefined) return ` [image : ${escapeHtml(token.alt)}] `;
        if (token.ref !== undefined) return `[annexe ${escapeHtml(token.ref)}]`;
        if (token.b) return ` [code${token.lang ? ` ${escapeHtml(token.lang)}` : ''}] `;
        return `<code>${escapeHtml(token.c)}</code>`;
    }).join('').trim();
}

/** Le texte s'imprime-t-il autrement qu'il s'écrit (formule, code, gras, italique, image, renvoi) ? */
export const isMarkedUp = (text) => richTokens(text).some((token) => token.t === undefined || /\$[^$]+\$/.test(token.t) || emphasisSpans(token.t).some(([, style]) => style));

/** Lignes d'un texte, en distinguant celles qui ouvrent ou ferment un bloc de code (format texte). */
export const isFence = (line) => line.trim().startsWith('```');
