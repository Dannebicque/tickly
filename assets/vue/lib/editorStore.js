/*
 * État de l'éditeur de questions : le sujet, l'élément sélectionné, les actions.
 * Partagé entre les composants de l'îlot par provide / inject.
 */
import { reactive, toRaw } from 'vue';
import { LETTERS, appendixKey, freeAppendixKey, inGroup, newQuestion, normalize } from './subject.js';

export const EDITOR_KEY = Symbol('tickly-editor');

/**
 * @param {Array} initialItems le sujet à éditer
 * @param {{ onChange?: (items: Array) => void, selected?: number }} options onChange reçoit le sujet après chaque
 *        modification ; selected : élément ouvert au départ (-1 : aucun)
 */
export function createEditorStore(initialItems, { onChange = () => {}, selected = -1 } = {}) {
    const state = reactive({
        items: normalize(JSON.parse(JSON.stringify(initialItems))),
        selected,
        announcement: '',
    });

    const touch = () => {
        normalize(state.items);
        onChange(JSON.parse(JSON.stringify(state.items)));
    };

    const announce = (message) => {
        // Vider puis remplir pour que deux annonces identiques soient lues
        state.announcement = '';
        setTimeout(() => (state.announcement = message), 30);
    };

    const current = () => state.items[state.selected];

    const insertAfterSelected = (...added) => {
        let at = state.items.length ? state.selected + 1 : 0;
        const sel = current();
        if (sel && sel.k === 'grp' && added[0].k !== 'q') {
            while (inGroup(state.items, at)) at++;
        }
        state.items.splice(at, 0, ...added);
        state.selected = at;
        touch();
    };

    const skipGroup = () => {
        while (inGroup(state.items, state.selected + 1)) state.selected++;
    };

    return {
        state,
        touch,
        announce,
        current,
        select(i) {
            state.selected = i;
        },
        replaceAll(items) {
            state.items.splice(0, state.items.length, ...items);
            state.selected = -1;
            touch();
        },
        addQuestion() {
            insertAfterSelected(newQuestion(inGroup(state.items, state.selected)));
        },
        addGroup() {
            if (inGroup(state.items, state.selected)) skipGroup();
            insertAfterSelected({ k: 'grp', t: '', x: '' }, newQuestion(true));
        },
        addSection() {
            skipGroup();
            insertAfterSelected({ k: 'sec', t: '' });
        },
        /* Les annexes s'impriment à la fin de la copie : elles vont en fin de liste */
        addAppendix() {
            state.items.push({ k: 'ann', id: freeAppendixKey(state.items), t: '', x: '' });
            state.selected = state.items.length - 1;
            touch();
        },
        /* Nouvelle clé d'annexe : les renvois [annexe:ancienne] du sujet suivent */
        renameAppendix(item, wanted) {
            const before = item.id;
            const key = freeAppendixKey(state.items, appendixKey(wanted) || before, item);
            if (key === before) return before;
            const from = `[annexe:${before}]`;
            const to = `[annexe:${key}]`;
            const swap = (text) => (typeof text === 'string' ? text.split(from).join(to) : text);
            state.items.forEach((x) => {
                ['t', 'x', 'e'].forEach((field) => {
                    if (field in x) x[field] = swap(x[field]);
                });
                (x.a || []).forEach((a) => (a.t = swap(a.t)));
            });
            item.id = key;
            touch();
            announce(`Clé de l'annexe changée en « ${key} » ; les renvois suivent`);
            return key;
        },
        addGroupQuestion() {
            skipGroup();
            state.items.splice(state.selected + 1, 0, newQuestion(true));
            state.selected++;
            touch();
        },
        move(delta) {
            const from = state.selected;
            const to = from + delta;
            if (to < 0 || to >= state.items.length) return;
            const item = state.items[from];
            [state.items[from], state.items[to]] = [state.items[to], state.items[from]];
            state.selected = to;
            if (item.k === 'q' && inGroup(state.items, to - 1)) item.g = true;
            touch();
            announce('Élément déplacé');
        },
        duplicate() {
            const copy = JSON.parse(JSON.stringify(current()));
            // Deux annexes ne partagent jamais leur clé
            if (copy.k === 'ann') copy.id = freeAppendixKey(state.items, copy.id);
            state.items.splice(state.selected + 1, 0, copy);
            state.selected++;
            touch();
            announce('Élément dupliqué');
        },
        /* Supprime l'élément ouvert ; renvoie de quoi annuler, sans toucher aux modifications faites depuis */
        remove() {
            const at = state.selected;
            const [removed] = state.items.splice(at, 1);
            // Les questions d'un texte commun supprimé restent, détachées : les rattacher si on annule
            const attached = [];
            if (removed.k === 'grp') {
                for (let i = at; state.items[i]?.k === 'q' && state.items[i].g; i++) attached.push(state.items[i]);
            }
            state.selected = -1;
            touch();
            return () => {
                const index = Math.min(at, state.items.length);
                state.items.splice(index, 0, removed);
                attached.forEach((q) => (q.g = true));
                touch();
                return index;
            };
        },
        setType(type) {
            const q = current();
            q.ty = type;
            if (type === 'o') q.l = q.l || 5;
            else if (!q.a.length) q.a = [{ t: '', ok: true }, { t: '', ok: false }];
            if (type === 'u') {
                let found = false;
                q.a.forEach((a) => {
                    if (a.ok && found) a.ok = false;
                    if (a.ok) found = true;
                });
            }
            touch();
        },
        setCorrect(j, checked) {
            const q = current();
            if (q.ty === 'm') q.a[j].ok = checked;
            else q.a.forEach((a, k) => (a.ok = k === j));
            touch();
        },
        /* Nouvelle réponse vide après la réponse j ; faux si la question en a déjà 26 */
        addAnswer(j) {
            if (current().a.length >= LETTERS.length) return false;
            current().a.splice(j + 1, 0, { t: '', ok: false });
            touch();
            return true;
        },
        /* Liste collée dans la réponse j : une réponse par ligne, 26 au plus. Renvoie { count, undo } */
        pasteAnswers(j, rows) {
            const answers = current().a;
            const target = answers[j];
            const before = target.t;
            const kept = rows.slice(0, LETTERS.length - answers.length + 1);
            target.t += kept[0];
            answers.splice(j + 1, 0, ...kept.slice(1).map((t) => ({ t, ok: false })));
            const added = answers.slice(j + 1, j + kept.length).map(toRaw);
            touch();
            return {
                count: kept.length,
                undo() {
                    target.t = before;
                    for (let k = answers.length - 1; k >= 0; k--) if (added.includes(toRaw(answers[k]))) answers.splice(k, 1);
                    touch();
                },
            };
        },
        moveAnswer(j, delta) {
            const a = current().a;
            [a[j + delta], a[j]] = [a[j], a[j + delta]];
            touch();
            announce(`Réponse déplacée en ${LETTERS[j + delta]}`);
        },
        removeAnswer(j) {
            const q = current();
            const [removed] = q.a.splice(j, 1);
            touch();
            return () => {
                // Une autre bonne réponse a pu être choisie entre-temps
                if (q.ty === 'u' && q.a.some((a) => a.ok)) removed.ok = false;
                q.a.splice(Math.min(j, q.a.length), 0, removed);
                touch();
            };
        },
    };
}
