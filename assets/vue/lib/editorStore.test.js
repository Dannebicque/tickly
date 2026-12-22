import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createEditorStore } from './editorStore.js';

const question = (e, extra = {}) => ({ k: 'q', ty: 'u', e, p: 1, a: [{ t: 'oui', ok: true }, { t: 'non', ok: false }], ...extra });
const texts = (store) => store.state.items.map((x) => x.e ?? x.t);

test('rien n\'est ouvert au départ, ni après le remplacement du sujet', () => {
    const store = createEditorStore([question('A')]);
    assert.equal(store.state.selected, -1);
    store.select(0);
    store.replaceAll([question('B')]);
    assert.equal(store.state.selected, -1);
});

test('annuler une suppression remet la question à sa place, sans perdre les saisies faites depuis', () => {
    const store = createEditorStore([question('A'), question('B'), question('C')], { selected: 1 });
    const undo = store.remove();
    assert.deepEqual(texts(store), ['A', 'C']);
    store.state.items[0].e = 'A modifiée';
    assert.equal(undo(), 1);
    assert.deepEqual(texts(store), ['A modifiée', 'B', 'C']);
});

test('annuler la suppression d\'un texte commun rattache ses questions', () => {
    const store = createEditorStore([{ k: 'grp', t: 'Texte', x: '' }, question('A', { g: true }), question('B')], { selected: 0 });
    const undo = store.remove();
    assert.ok(!store.state.items[0].g);
    undo();
    assert.equal(store.state.items[1].g, true);
    assert.ok(!store.state.items[2].g);
});

test('ajouter une réponse l\'insère après la réponse en cours, 26 au plus', () => {
    const store = createEditorStore([question('A')], { selected: 0 });
    assert.equal(store.addAnswer(0), true);
    assert.deepEqual(store.current().a.map((a) => a.t), ['oui', '', 'non']);
    while (store.current().a.length < 26) store.addAnswer(0);
    assert.equal(store.addAnswer(0), false);
    assert.equal(store.current().a.length, 26);
});

test('coller une liste crée une réponse par ligne, et s\'annule', () => {
    const store = createEditorStore([question('A')], { selected: 0 });
    store.addAnswer(1);
    const { count, undo } = store.pasteAnswers(2, ['un', 'deux', 'trois']);
    assert.equal(count, 3);
    assert.deepEqual(store.current().a.map((a) => a.t), ['oui', 'non', 'un', 'deux', 'trois']);
    undo();
    assert.deepEqual(store.current().a.map((a) => a.t), ['oui', 'non', '']);
});

test('coller une liste trop longue s\'arrête à 26 réponses', () => {
    const store = createEditorStore([question('A')], { selected: 0 });
    const { count } = store.pasteAnswers(1, Array.from({ length: 40 }, (_, i) => `r${i}`));
    assert.equal(count, 25);
    assert.equal(store.current().a.length, 26);
});

test('annuler la suppression d\'une réponse la remet, bonne réponse comprise', () => {
    const store = createEditorStore([question('A')], { selected: 0 });
    const undo = store.removeAnswer(0);
    assert.deepEqual(store.current().a.map((a) => a.t), ['non']);
    undo();
    assert.deepEqual(store.current().a, [{ t: 'oui', ok: true }, { t: 'non', ok: false }]);
});
