/*
 * Format texte maison de Tickly (≠ syntaxe AMC, voir le cahier des charges).
 *
 *   ## Titre {dans l'ordre}      ouvre une section, suivie de sa consigne éventuelle ; « dans l'ordre » : questions non mélangées
 *   >>> Titre                    ouvre un texte commun, suivi de son texte puis de ses questions
 *   <<<                          ferme le texte commun
 *   # Énoncé {options}           ouvre une question ; options : multiple | rédigée, 6 lignes | 2 pts | dans l'ordre (réponses)
 *                                rédigée : « 6 lignes de 8 mm » (hauteur d'une ligne), « sans pointillés » (cadre vide)
 *   + réponse juste / - réponse fausse
 *   === Titre {clé}              ouvre une annexe, suivie de son texte ; [annexe:clé] y renvoie
 *
 * Code (richText.js) : un bloc ``` … ``` se recopie tel quel, lignes et retraits compris,
 * dans l'énoncé ou le texte commun en cours ; ses lignes ne sont jamais lues comme des commandes.
 *
 * Barèmes détaillés (docs/specs/bareme.md), toujours en fin de ligne :
 *   # Énoncé {multiple, 2 pts, barème: retrait=3}
 *   + réponse {barème: juste=2}
 *   ## Titre {barème unique: juste=2, faux=-1; barème plusieurs: toutourien=3}
 *
 * Mise en forme (richText.js) : **gras**, *italique*, `code`, formules $…$.
 */
import { isFence } from './richText.js';
import { answerLinesLabel, appendixKey, freeAppendixKey, parseAnswerLines, pointsLabel } from './subject.js';

const SECTION_OPTIONS = /\s*\{\s*((?:dans\s+l['’]ordre|barème\s+(?:unique|plusieurs)\s*:)[^}]*)\}\s*$/u;
const IN_ORDER = /dans\s+l['’]ordre/u;
const ANSWER_SCORING = /\s*\{\s*barème\s*:\s*([^}]*)\}\s*$/u;
const OPTION_SCORING = /(?:^|,)\s*barème\s*:\s*(.*)$/u;

/** « dans l'ordre; barème unique: …; barème plusieurs: … » → { o, ss, sm } */
export function parseSectionScoring(text) {
    const out = {};
    for (const part of text.split(';')) {
        const m = /barème\s+(unique|plusieurs)\s*:\s*(.*)$/u.exec(part.trim());
        if (m && m[2].trim()) out[m[1] === 'unique' ? 'ss' : 'sm'] = m[2].trim();
        else if (IN_ORDER.test(part)) out.o = true;
    }
    return out;
}

function sectionScoringText(x) {
    const parts = [];
    if (x.o) parts.push('dans l\'ordre');
    if (x.ss) parts.push(`barème unique: ${x.ss}`);
    if (x.sm) parts.push(`barème plusieurs: ${x.sm}`);
    return parts.length ? ` {${parts.join('; ')}}` : '';
}

export function toText(items) {
    const out = [];
    let inGroup = false;
    items.forEach((x) => {
        if (inGroup && !(x.k === 'q' && x.g)) {
            out.push('<<<');
            inGroup = false;
        }
        if (x.k === 'sec') {
            out.push(`## ${x.t}${sectionScoringText(x)}${x.x ? `\n${x.x}` : ''}`);
        } else if (x.k === 'grp') {
            out.push(`>>> ${x.t}${x.x ? `\n${x.x}` : ''}`);
            inGroup = true;
        } else if (x.k === 'ann') {
            out.push(`=== ${x.t ? `${x.t} ` : ''}{${x.id}}${x.x ? `\n${x.x}` : ''}`);
        } else {
            const opts = (x.ty === 'm' ? 'multiple, ' : x.ty === 'o' ? `rédigée, ${answerLinesLabel(x)}, ` : '') + pointsLabel(x.p)
                + (x.ty !== 'o' && x.o ? ', dans l\'ordre' : '')
                + (x.ty !== 'o' && x.s ? `, barème: ${x.s}` : '');
            const answers = x.ty === 'o' ? '' : `\n${x.a.map((a) => `${a.ok ? '+' : '-'} ${a.t}${a.s ? ` {barème: ${a.s}}` : ''}`).join('\n')}`;
            // Options sur la première ligne ; un énoncé qui commence par du code laisse cette ligne vide
            const [first, ...rest] = String(x.e ?? '').split('\n');
            const head = isFence(first) ? `# {${opts}}\n${x.e}` : `# ${first} {${opts}}${rest.length ? `\n${rest.join('\n')}` : ''}`;
            out.push(`${head}${answers}`);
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
    let inCode = false;
    let afterCode = false;

    /* Ajoute une ligne à l'énoncé ou au texte commun : espace d'ordinaire, saut de ligne autour du code */
    const append = (current, line, code) => {
        if (!current) return code ? line : line.trim();
        return `${current}${code || afterCode ? '\n' : ' '}${code ? line : line.trim()}`;
    };

    for (const raw of text.split('\n')) {
        const line = raw.trim();
        const target = question && !question.a.length ? question : !question && group ? group : null;
        if (target && (inCode || isFence(line))) {
            const key = target === question ? 'e' : 'x';
            target[key] = append(target[key], raw.replace(/\r$/, ''), true);
            if (isFence(line)) inCode = !inCode;
            afterCode = !inCode;
            continue;
        }
        if (line.startsWith('## ')) {
            let title = line.slice(3).trim();
            const m = SECTION_OPTIONS.exec(title);
            const scoring = m ? parseSectionScoring(m[1]) : {};
            if (m) title = title.slice(0, m.index).trim();
            // Le texte qui suit le titre, avant la première question, est la consigne de la section
            group = { k: 'sec', t: title, x: '', ...scoring };
            out.push(group);
            question = null;
            inGroup = false;
        } else if (line.startsWith('>>>')) {
            group = { k: 'grp', t: line.slice(3).trim(), x: '' };
            out.push(group);
            inGroup = true;
            question = null;
        } else if (line.startsWith('===')) {
            let title = line.slice(3).trim();
            const m = /\{\s*([^}]*?)\s*\}\s*$/.exec(title);
            if (m) title = title.slice(0, m.index).trim();
            group = { k: 'ann', id: freeAppendixKey(out, m ? appendixKey(m[1]) : title), t: title, x: '' };
            out.push(group);
            inGroup = false;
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
            const scoring = OPTION_SCORING.exec(opts);
            if (scoring) opts = opts.slice(0, scoring.index);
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
            if (question.ty === 'o') Object.assign(question, parseAnswerLines(opts));
            if (scoring && scoring[1].trim()) question.s = scoring[1].trim();
            if (question.ty !== 'o' && IN_ORDER.test(opts)) question.o = true;
            out.push(question);
            group = null;
        } else if (question && question.ty !== 'o' && /^[+\-−]\s?/.test(line)) {
            let answerText = line.replace(/^[+\-−]\s?/, '');
            const m = ANSWER_SCORING.exec(answerText);
            if (m) answerText = answerText.slice(0, m.index).trimEnd();
            question.a.push({ t: answerText, ok: line[0] === '+', ...(m && m[1].trim() ? { s: m[1].trim() } : {}) });
        } else if (line) {
            if (question && !question.a.length) question.e = append(question.e, line, false);
            else if (group) group.x = append(group.x, line, false);
        }
        if (line) afterCode = false;
    }

    // Plusieurs réponses justes sans « multiple » : la question devient à choix multiple
    out.forEach((q) => {
        if (q.k === 'sec' && !q.x) delete q.x;
        if (q.k === 'q' && q.ty === 'u' && q.a.filter((a) => a.ok).length > 1) q.ty = 'm';
    });
    return out;
}
