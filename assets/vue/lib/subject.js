/*
 * Modèle du sujet partagé par l'éditeur, l'aperçu et les conversions.
 *
 * Un sujet est une liste ordonnée d'éléments :
 *   { k: 'sec', t, x?, o? }               section titrée ; x consigne sous le titre ; o questions gardées dans l'ordre
 *   { k: 'grp', t, x }                    texte commun ; les questions suivantes avec g: true lui sont rattachées
 *   { k: 'q', ty, p, e, a, g, l }         question : ty 'u' (une réponse), 'm' (plusieurs), 'o' (rédigée)
 *                                         p points, e énoncé, a réponses [{ t, ok }], o réponses gardées dans l'ordre
 *                                         rédigée : l lignes, lh hauteur d'une ligne en mm, d pointillés (false : cadre vide) ;
 *                                         lh et d absents : valeurs par défaut (ANSWER_LINES)
 *   { k: 'ann', id, t, x }                annexe, imprimée à la fin de la copie ; [annexe:id] y renvoie
 * Le même modèle est produit côté PHP par App\Demo\DemoData::subject().
 */

import { richTokens } from './richText.js';

/** Une lettre par réponse : 26 réponses au plus (SubjectMapper::MAX_ANSWERS). */
export const LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

export const TYPE_LABELS = { u: 'Une réponse', m: 'Plusieurs réponses', o: 'Réponse rédigée' };

const nf = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 });
export const frNumber = (x) => nf.format(Number(x));
export const pointsLabel = (p) => `${frNumber(p)} pt${p > 1 ? 's' : ''}`;

export const newQuestion = (grouped = false) => ({
    k: 'q', ty: 'u', p: 1, e: '', g: grouped, a: [{ t: '', ok: true }, { t: '', ok: false }],
});

export const questions = (items) => items.filter((x) => x.k === 'q');

export const totalPoints = (items) => questions(items).reduce((sum, q) => sum + (Number(q.p) || 0), 0);

/** Lettre de chaque annexe, par clé : A, B, C… dans l'ordre du sujet (comme App\Exam\Appendices). */
export function appendixLetters(items) {
    const letters = {};
    items.filter((x) => x.k === 'ann').forEach((x) => {
        if (!(x.id in letters)) letters[x.id] = appendixLetter(Object.keys(letters).length);
    });
    return letters;
}

export function appendixLetter(index) {
    let letter = '';
    for (let n = index + 1; n > 0; n = Math.floor((n - 1) / 26)) letter = String.fromCharCode(65 + ((n - 1) % 26)) + letter;
    return letter;
}

/** Clé d'annexe : minuscules sans accents, chiffres et tirets (« Programme officiel » → « programme-officiel »). */
export function appendixKey(text) {
    return String(text ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
        .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40).replace(/-+$/, '');
}

/** Une clé libre, tirée du titre, pour une nouvelle annexe. */
export function freeAppendixKey(items, title = '', except = null) {
    const used = new Set(items.filter((x) => x.k === 'ann' && x !== except).map((x) => x.id));
    const base = appendixKey(title) || 'annexe';
    let key = base;
    for (let n = 2; used.has(key); n++) key = `${base.slice(0, 36)}-${n}`;
    return key;
}

/** Numéro (à partir de 1) de la question à l'index i. */
export const questionNumber = (items, i) => items.slice(0, i + 1).filter((x) => x.k === 'q').length;

/** L'élément i fait-il partie d'un texte commun (le texte ou une question rattachée) ? */
export const inGroup = (items, i) => Boolean(items[i] && (items[i].k === 'grp' || (items[i].k === 'q' && items[i].g)));

/** Index du texte commun dont dépend l'élément i, ou -1. */
export function groupOf(items, i) {
    for (let j = i; j >= 0; j--) {
        if (items[j].k === 'grp') return j;
        if (items[j].k !== 'q' || !items[j].g) return -1;
    }
    return -1;
}

/** Numéros [première, dernière] des questions rattachées au texte commun gi. */
export function groupRange(items, gi) {
    let first = null;
    let last = null;
    for (let j = gi + 1; j < items.length && items[j].k === 'q' && items[j].g; j++) {
        const n = questionNumber(items, j);
        if (first === null) first = n;
        last = n;
    }
    return [first, last];
}

/** Une question rattachée doit suivre un texte commun ou une autre question rattachée. */
export function normalize(items) {
    items.forEach((x, i) => {
        if (x.k === 'q' && x.g) {
            const prev = items[i - 1];
            if (!prev || !(prev.k === 'grp' || (prev.k === 'q' && prev.g))) x.g = false;
        }
    });
    return items;
}

/**
 * Lignes de réponse d'une question rédigée, par défaut : comme App\Exam\AnswerLines et templates/typst/rendu.json
 * (un test vérifie que les trois concordent). Hauteur en millimètres.
 */
export const ANSWER_LINES = Object.freeze({ count: 5, height: 8, dots: true, maxCount: 40, minHeight: 4, maxHeight: 20 });

/** Lignes d'une question rédigée, valeurs par défaut comprises : { count, height, dots }. */
export function answerLines(q) {
    const height = Number(q.lh);
    return {
        count: Math.max(1, Math.min(ANSWER_LINES.maxCount, Math.round(Number(q.l)) || ANSWER_LINES.count)),
        height: q.lh === undefined || q.lh === null || q.lh === '' || !Number.isFinite(height)
            ? ANSWER_LINES.height
            : Math.max(ANSWER_LINES.minHeight, Math.min(ANSWER_LINES.maxHeight, height)),
        dots: typeof q.d === 'boolean' ? q.d : ANSWER_LINES.dots,
    };
}

/** « 6 lignes », « 6 lignes de 8 mm, sans pointillés » : seules les options choisies sont écrites (comme App\Format\TicklyText). */
export function answerLinesLabel(q) {
    let label = `${q.l || ANSWER_LINES.count} lignes`;
    if (q.lh !== undefined && q.lh !== null && q.lh !== '' && Number.isFinite(Number(q.lh))) label += ` de ${frNumber(q.lh)} mm`;
    if (typeof q.d === 'boolean') label += q.d ? ', pointillés' : ', sans pointillés';
    return label;
}

/** Options d'une question rédigée lues dans le format texte : { lh?, d? }. */
export function parseAnswerLines(opts) {
    const out = {};
    const h = /\d+\s*lignes?\s+de\s+(\d+(?:[.,]\d+)?)\s*(mm|cm)\b/iu.exec(opts);
    if (h) {
        const mm = parseFloat(h[1].replace(',', '.')) * (h[2].toLowerCase() === 'cm' ? 10 : 1);
        out.lh = Math.max(ANSWER_LINES.minHeight, Math.min(ANSWER_LINES.maxHeight, Math.round(mm * 2) / 2));
    }
    if (/sans\s+pointill|cadre\s+vide/iu.test(opts)) out.d = false;
    else if (/pointill/iu.test(opts)) out.d = true;
    return out;
}

/**
 * Nombre de colonnes des réponses sur la copie, comme App\Print\CopyBuilder :
 * 4 colonnes pour 4 réponses courtes ou plus, 2 pour des réponses moyennes, 1 sinon.
 */
export function answerColumns(texts) {
    const longest = texts.reduce((max, t) => Math.max(max, [...String(t ?? '')].length), 0);
    if (longest <= 12 && texts.length >= 4) return 4;
    return longest <= 32 ? 2 : 1;
}

/** Valeurs proposées dans la zone « Réservé à l'enseignant » d'une question rédigée. */
export function gradingSteps(points) {
    const steps = [];
    const inc = points > 4 ? 1 : 0.5;
    for (let v = 0; v <= points + 1e-9; v += inc) steps.push(v);
    return steps;
}

/** Une liste collée → une réponse par ligne, sans puce, lettre ni numéro (« - », « a) », « 1. ») ni ligne vide. */
export const pastedAnswers = (text) => String(text ?? '').split(/\r?\n/)
    .map((row) => row.replace(/^\s*(?:[-•–*]|(?:[A-Za-z]|\d{1,2})[.)])\s+/, '').trim())
    .filter(Boolean);

/** Titre d'un élément dans la page : h2, ou h3 pour ce qui suit une section. */
export const headingLevel = (items, i) => (items[i].k !== 'sec' && items[i].k !== 'ann' && items.slice(0, i).some((x) => x.k === 'sec') ? 'h3' : 'h2');

/** Ce qui manque à un élément, en quelques mots pour la liste et la lecture ; vide si rien. */
export function incompleteReason(x, { images = null, letters = {} } = {}) {
    if (x.k === 'q' && !x.e?.trim()) return 'Énoncé vide';
    if (x.k === 'q' && x.ty !== 'o' && !x.a.some((a) => a.ok)) return 'Bonne réponse à cocher';
    if (imageProblems(itemTexts(x), images).length) return 'Image à corriger';
    if (referenceProblems(itemTexts(x), letters).length) return "Renvoi d'annexe à corriger";
    return '';
}

/** Problèmes bloquants à signaler (sans bloquer la saisie). */
export function issues(items, { images = null } = {}) {
    const found = [];
    const letters = appendixLetters(items);
    items.forEach((x, i) => {
        if (x.k === 'q' && x.ty !== 'o' && !x.a.some((a) => a.ok)) {
            found.push(`Question ${questionNumber(items, i)} : aucune bonne réponse`);
        }
        const where = x.k === 'q' ? `Question ${questionNumber(items, i)}` : x.k === 'grp' ? `Texte commun « ${x.t || 'sans titre'} »`
            : x.k === 'ann' ? `Annexe ${letters[x.id] ?? '?'}` : `Section « ${x.t || 'sans titre'} »`;
        found.push(...imageProblems(itemTexts(x), images).map((p) => `${where} : ${p}`));
        found.push(...referenceProblems(itemTexts(x), letters).map((p) => `${where} : ${p}`));
        if (x.k === 'ann' && items.findIndex((y) => y.k === 'ann' && y.id === x.id) !== i) found.push(`${where} : même clé « ${x.id} » qu'une autre annexe`);
    });
    return found;
}

/** Textes d'un élément du sujet où peuvent figurer formules, code et images. */
export function itemTexts(x) {
    if (x.k === 'q') return [x.e, ...(x.a || []).map((a) => a.t)];
    if (x.k === 'grp' || x.k === 'ann') return [x.t, x.x];
    return [x.t];
}

/** Renvois à une annexe qui n'existe pas (imprimés « annexe ? »). */
export function referenceProblems(texts, letters) {
    const found = new Set();
    for (const text of texts) {
        for (const token of richTokens(text)) {
            if (token.ref !== undefined && !(token.ref in letters)) found.add(`renvoi à l'annexe « ${token.ref} », qui n'existe pas`);
        }
    }
    return [...found];
}

/**
 * Images sans texte alternatif, ou absentes de l'épreuve (images : noms envoyés ; null : non vérifié).
 * Mêmes règles que App\Exam\ExamImages::problems() côté serveur.
 */
export function imageProblems(texts, images = null) {
    const found = new Set();
    for (const text of texts) {
        for (const token of richTokens(text)) {
            if (token.img === undefined) continue;
            if (!token.alt.trim()) found.add('image sans texte alternatif');
            else if (images && !images.includes(token.img)) found.add(`image « ${token.alt} » introuvable`);
        }
    }
    return [...found];
}
