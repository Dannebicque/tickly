/*
 * Modèle du sujet partagé par l'éditeur, l'aperçu et les conversions.
 *
 * Un sujet est une liste ordonnée d'éléments :
 *   { k: 'sec', t }                       section titrée
 *   { k: 'grp', t, x }                    texte commun ; les questions suivantes avec g: true lui sont rattachées
 *   { k: 'q', ty, p, e, a, g, l }         question : ty 'u' (une réponse), 'm' (plusieurs), 'o' (rédigée)
 *                                         p points, e énoncé, a réponses [{ t, ok }], l lignes (rédigée)
 * Le même modèle est produit côté PHP par App\Demo\DemoData::subject().
 */

export const LETTERS = 'ABCDEFGHIJ';

export const TYPE_LABELS = { u: 'Une réponse', m: 'Plusieurs réponses', o: 'Réponse rédigée' };

const nf = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 });
export const frNumber = (x) => nf.format(Number(x));
export const pointsLabel = (p) => `${frNumber(p)} pt${p > 1 ? 's' : ''}`;

export const newQuestion = (grouped = false) => ({
    k: 'q', ty: 'u', p: 1, e: '', g: grouped, a: [{ t: '', ok: true }, { t: '', ok: false }],
});

export const questions = (items) => items.filter((x) => x.k === 'q');

export const totalPoints = (items) => questions(items).reduce((sum, q) => sum + (Number(q.p) || 0), 0);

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

/** Valeurs proposées dans la zone « Réservé au correcteur » d'une question rédigée. */
export function gradingSteps(points) {
    const steps = [];
    const inc = points > 4 ? 1 : 0.5;
    for (let v = 0; v <= points + 1e-9; v += inc) steps.push(v);
    return steps;
}

/** Problèmes bloquants à signaler (sans bloquer la saisie). */
export function issues(items) {
    const found = [];
    items.forEach((x, i) => {
        if (x.k === 'q' && x.ty !== 'o' && !x.a.some((a) => a.ok)) {
            found.push(`Question ${questionNumber(items, i)} : aucune bonne réponse`);
        }
    });
    return found;
}
