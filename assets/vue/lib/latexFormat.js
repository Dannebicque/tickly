/*
 * Export LaTeX compatible Auto Multiple Choice (question, questionmult, choices, AMCOpen).
 * Dans la maquette, l'onglet LaTeX est en lecture seule ; l'import viendra ensuite.
 */
import { emphasisSpans, richTokens } from './richText.js';
import { answerLines, appendixLetters, frNumber, gradingSteps } from './subject.js';

/** Options de \\AMCOpen : nombre de lignes, hauteur (en cm, comme AMC) et pointillés. */
export function amcOpenOptions(q) {
    const { count, height, dots } = answerLines(q);
    return `lines=${count},lineheight=${Number((height / 10).toFixed(2))}cm,dots=${dots}`;
}

const TT_ESCAPES = { '\\': '\\textbackslash{}', '{': '\\{', '}': '\\}', '$': '\\$', '&': '\\&', '#': '\\#', '%': '\\%', '_': '\\_', '^': '\\^{}', '~': '\\~{}' };

/** Texte du sujet en LaTeX : formules telles quelles, gras et italique en \textbf et \emph, code en verbatim ou en \texttt, images en \includegraphics. */
export function latexText(text, letters = {}) {
    return richTokens(text).map((token) => {
        if (token.t !== undefined) {
            return emphasisSpans(token.t).map(([part, style]) => (style === 'b' ? `\\textbf{${part}}` : style === 'i' ? `\\emph{${part}}` : part)).join('');
        }
        if (token.ref !== undefined) return `annexe ${letters[token.ref] ?? '?'}`;
        if (token.img !== undefined) return `\\includegraphics[height=6.5cm]{${token.img}} % ${token.alt.replace(/[\r\n]+/g, ' ')}\n`;
        if (token.b) return `\n\\begin{verbatim}\n${token.c}\n\\end{verbatim}\n`;
        return `\\texttt{${token.c.replace(/[\\{}$&#%_^~]/g, (c) => TT_ESCAPES[c])}}`;
    }).join('');
}

export function toLatex(items) {
    let n = 0;
    const letters = appendixLetters(items);
    const tex = (text) => latexText(text, letters);
    return items.map((x) => {
        if (x.k === 'ann') return `% Annexe ${letters[x.id]}, imprimée à la fin de la copie\n\\section*{Annexe ${letters[x.id]}${x.t ? ` : ${tex(x.t)}` : ''}}\n${tex(x.x)}`;
        if (x.k === 'sec') {
            // Barèmes de Tickly (syntaxe propre, docs/specs/bareme.md) : rappelés en commentaire.
            // L'export AMC-TXT, côté serveur, les traduit pour AMC.
            const scoring = [x.ss && `% Barème de la section, une réponse : ${x.ss}`, x.sm && `% Barème de la section, plusieurs réponses : ${x.sm}`].filter(Boolean);
            return [`\\section*{${x.t}}`, ...scoring].join('\n');
        }
        if (x.k === 'grp') return `% Texte commun : ${x.t}\n\\noindent ${tex(x.x)}`;
        n++;
        if (x.ty === 'o') {
            const choices = gradingSteps(x.p).map((v) => `\\wrongchoice[${frNumber(v)}]{${frNumber(v)}}\\scoring{${v}}`).join('');
            return `\\begin{question}{q${n}}\\bareme{b=${x.p}}\n  ${tex(x.e)}\n  \\AMCOpen{${amcOpenOptions(x)}}{${choices}}\n\\end{question}`;
        }
        const env = x.ty === 'm' ? 'questionmult' : 'question';
        const choices = x.a.map((a) => `    \\${a.ok ? 'correct' : 'wrong'}choice{${tex(a.t)}}${a.s ? ` % Barème Tickly : ${a.s}` : ''}`).join('\n');
        const scoring = x.s ? `% Barème Tickly : ${x.s}\n` : '';
        return `${scoring}\\begin{${env}}{q${n}}\\bareme{b=${x.p}}\n  ${tex(x.e)}\n  \\begin{choices}\n${choices}\n  \\end{choices}\n\\end{${env}}`;
    }).join('\n\n');
}
