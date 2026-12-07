/*
 * Export LaTeX compatible Auto Multiple Choice (question, questionmult, choices, AMCOpen).
 * Dans la maquette, l'onglet LaTeX est en lecture seule ; l'import viendra ensuite.
 */
import { frNumber, gradingSteps } from './subject.js';

export function toLatex(items) {
    let n = 0;
    return items.map((x) => {
        if (x.k === 'sec') {
            // Barèmes de Tickly (syntaxe propre, docs/specs/bareme.md) : rappelés en commentaire.
            // L'export AMC-TXT, côté serveur, les traduit pour AMC.
            const scoring = [x.ss && `% Barème de la section, une réponse : ${x.ss}`, x.sm && `% Barème de la section, plusieurs réponses : ${x.sm}`].filter(Boolean);
            return [`\\section*{${x.t}}`, ...scoring].join('\n');
        }
        if (x.k === 'grp') return `% Texte commun : ${x.t}\n\\noindent ${x.x}`;
        n++;
        if (x.ty === 'o') {
            const choices = gradingSteps(x.p).map((v) => `\\wrongchoice[${frNumber(v)}]{${frNumber(v)}}\\scoring{${v}}`).join('');
            return `\\begin{question}{q${n}}\\bareme{b=${x.p}}\n  ${x.e}\n  \\AMCOpen{lines=${x.l || 5}}{${choices}}\n\\end{question}`;
        }
        const env = x.ty === 'm' ? 'questionmult' : 'question';
        const choices = x.a.map((a) => `    \\${a.ok ? 'correct' : 'wrong'}choice{${a.t}}${a.s ? ` % Barème Tickly : ${a.s}` : ''}`).join('\n');
        const scoring = x.s ? `% Barème Tickly : ${x.s}\n` : '';
        return `${scoring}\\begin{${env}}{q${n}}\\bareme{b=${x.p}}\n  ${x.e}\n  \\begin{choices}\n${choices}\n  \\end{choices}\n\\end{${env}}`;
    }).join('\n\n');
}
