/*
 * Export LaTeX compatible Auto Multiple Choice (question, questionmult, choices, AMCOpen).
 * Dans la maquette, l'onglet LaTeX est en lecture seule ; l'import viendra ensuite.
 */
import { frNumber, gradingSteps } from './subject.js';

export function toLatex(items) {
    let n = 0;
    return items.map((x) => {
        if (x.k === 'sec') return `\\section*{${x.t}}`;
        if (x.k === 'grp') return `% Texte commun : ${x.t}\n\\noindent ${x.x}`;
        n++;
        if (x.ty === 'o') {
            const choices = gradingSteps(x.p).map((v) => `\\wrongchoice[${frNumber(v)}]{${frNumber(v)}}\\scoring{${v}}`).join('');
            return `\\begin{question}{q${n}}\\bareme{b=${x.p}}\n  ${x.e}\n  \\AMCOpen{lines=${x.l || 5}}{${choices}}\n\\end{question}`;
        }
        const env = x.ty === 'm' ? 'questionmult' : 'question';
        const choices = x.a.map((a) => `    \\${a.ok ? 'correct' : 'wrong'}choice{${a.t}}`).join('\n');
        return `\\begin{${env}}{q${n}}\\bareme{b=${x.p}}\n  ${x.e}\n  \\begin{choices}\n${choices}\n  \\end{choices}\n\\end{${env}}`;
    }).join('\n\n');
}
