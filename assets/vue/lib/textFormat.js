/*
 * Format texte maison de Tickly (≠ syntaxe AMC, voir le cahier des charges).
 *
 *   ## Titre                     ouvre une section
 *   >>> Titre                    ouvre un texte commun, suivi de son texte puis de ses questions
 *   <<<                          ferme le texte commun
 *   # Énoncé {options}           ouvre une question ; options : multiple | rédigée, 6 lignes | 2 pts
 *   + réponse juste / - réponse fausse
 */
import { pointsLabel } from './subject.js';

export function toText(items) {
    const out = [];
    let inGroup = false;
    items.forEach((x) => {
        if (inGroup && !(x.k === 'q' && x.g)) {
            out.push('<<<');
            inGroup = false;
        }
        if (x.k === 'sec') {
            out.push(`## ${x.t}`);
        } else if (x.k === 'grp') {
            out.push(`>>> ${x.t}${x.x ? `\n${x.x}` : ''}`);
            inGroup = true;
        } else {
            const opts = (x.ty === 'm' ? 'multiple, ' : x.ty === 'o' ? `rédigée, ${x.l || 5} lignes, ` : '') + pointsLabel(x.p);
            const answers = x.ty === 'o' ? '' : `\n${x.a.map((a) => `${a.ok ? '+' : '-'} ${a.t}`).join('\n')}`;
            out.push(`# ${x.e} {${opts}}${answers}`);
        }
    });
    if (inGroup) out.push('<<<');
    return out.join('\n\n');
}

export function parseText(text) {
    const out = [];
    let question = null;
    let group = null;
    let inGroup = false;

    for (const raw of text.split('\n')) {
        const line = raw.trim();
        if (line.startsWith('## ')) {
            out.push({ k: 'sec', t: line.slice(3).trim() });
            question = null;
            group = null;
            inGroup = false;
        } else if (line.startsWith('>>>')) {
            group = { k: 'grp', t: line.slice(3).trim(), x: '' };
            out.push(group);
            inGroup = true;
            question = null;
        } else if (line.startsWith('<<<')) {
            inGroup = false;
            group = null;
            question = null;
        } else if (line.startsWith('#')) {
            let statement = line.replace(/^#+\s*/, '');
            const m = /\{([^}]*)\}\s*$/.exec(statement);
            let opts = '';
            if (m) {
                opts = m[1];
                statement = statement.slice(0, m.index).trim();
            }
            const pts = /([\d.,]+)\s*pt/.exec(opts);
            const lines = /(\d+)\s*ligne/.exec(opts);
            question = {
                k: 'q',
                e: statement,
                ty: /r[ée]dig|ouverte/i.test(opts) ? 'o' : /multiple/i.test(opts) ? 'm' : 'u',
                p: pts ? parseFloat(pts[1].replace(',', '.')) : 1,
                l: lines ? Number(lines[1]) : 5,
                g: inGroup,
                a: [],
            };
            out.push(question);
            group = null;
        } else if (question && question.ty !== 'o' && /^[+\-−]\s?/.test(line)) {
            question.a.push({ t: line.replace(/^[+\-−]\s?/, ''), ok: line[0] === '+' });
        } else if (line) {
            if (question && !question.a.length) question.e += ` ${line}`;
            else if (group) group.x += (group.x ? ' ' : '') + line;
        }
    }

    // Plusieurs réponses justes sans « multiple » : la question devient à choix multiple
    out.forEach((q) => {
        if (q.k === 'q' && q.ty === 'u' && q.a.filter((a) => a.ok).length > 1) q.ty = 'm';
    });
    return out;
}
