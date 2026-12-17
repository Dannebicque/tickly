import assert from 'node:assert/strict';
import { test } from 'node:test';
import { toLatex } from './latexFormat.js';
import { gradingSteps, issues, normalize, totalPoints } from './subject.js';
import { parseText, toText } from './textFormat.js';

const SAMPLE = `## Partie A

# Dérivée de $x^2$ ? {1 pt}
+ $2x$
- $x$

>>> Une fonction
On pose $f(x)=x^3$.

# Intervalles ? {multiple, 2 pts}
+ A
- B
+ C

# Justifiez. {rédigée, 6 lignes, 3 pts}

<<<`;

test('le format texte reconnaît sections, textes communs et types de questions', () => {
    const items = parseText(SAMPLE);
    assert.deepEqual(items.map((x) => x.k), ['sec', 'q', 'grp', 'q', 'q']);
    assert.equal(items[2].x, 'On pose $f(x)=x^3$.');
    assert.equal(items[3].ty, 'm');
    assert.equal(items[3].g, true);
    assert.equal(items[4].ty, 'o');
    assert.equal(items[4].l, 6);
    assert.equal(totalPoints(items), 6);
});

test('texte → modèle → texte est stable', () => {
    const once = toText(parseText(SAMPLE));
    assert.equal(toText(parseText(once)), once);
});

test('plusieurs bonnes réponses sans « multiple » donnent une question à choix multiple', () => {
    const [q] = parseText('# Q\n+ a\n+ b\n- c');
    assert.equal(q.ty, 'm');
});

test('les points acceptent la virgule', () => {
    const [q] = parseText('# Q {1,5 pt}\n+ a');
    assert.equal(q.p, 1.5);
});

test('une question sans bonne réponse est signalée', () => {
    assert.deepEqual(issues(parseText('# Q\n- a\n- b')), ['Question 1 : aucune bonne réponse']);
});

test('une question rattachée sans texte commun avant elle est détachée', () => {
    const items = normalize([{ k: 'sec', t: 'S' }, { k: 'q', ty: 'u', p: 1, e: 'Q', g: true, a: [] }]);
    assert.equal(items[1].g, false);
});

test('zone du correcteur : pas de 0,5 jusqu’à 4 points, de 1 au-delà', () => {
    assert.deepEqual(gradingSteps(2), [0, 0.5, 1, 1.5, 2]);
    assert.deepEqual(gradingSteps(5), [0, 1, 2, 3, 4, 5]);
});

test('l’export LaTeX utilise les environnements AMC', () => {
    const latex = toLatex(parseText(SAMPLE));
    assert.match(latex, /\\begin\{questionmult\}\{q2\}/);
    assert.match(latex, /\\correctchoice\{\$2x\$\}/);
    assert.match(latex, /\\AMCOpen\{lines=6,lineheight=0.8cm,dots=true\}/);
});

test('le premier élément ajouté à un sujet vide est sélectionné', async () => {
    const { createEditorStore } = await import('./editorStore.js');
    const changes = [];
    const editor = createEditorStore([], { onChange: (items) => changes.push(items) });
    editor.addQuestion();
    assert.equal(editor.state.selected, 0);
    assert.equal(editor.current().k, 'q');
    assert.equal(changes.length, 1);
});

test('les barèmes détaillés passent par le format texte', () => {
    const text = `## Partie B {barème unique: juste=2, faux=-1; barème plusieurs: toutourien=3}

# Intervalles ? {multiple, 2 pts, barème: formule=max(0, BONNES-MAUVAISES)}
+ A {barème: juste=2}
- B`;
    const items = parseText(text);
    assert.deepEqual(items[0], { k: 'sec', t: 'Partie B', ss: 'juste=2, faux=-1', sm: 'toutourien=3' });
    assert.equal(items[1].s, 'formule=max(0, BONNES-MAUVAISES)');
    assert.equal(items[1].p, 2);
    assert.deepEqual(items[1].a, [{ t: 'A', ok: true, s: 'juste=2' }, { t: 'B', ok: false }]);
    assert.equal(toText(items), text);
});

test('l’export LaTeX rappelle les barèmes de la question et des réponses en commentaire', () => {
    const latex = toLatex([{ k: 'q', ty: 'm', p: 2, e: 'Q', s: 'retrait=3', a: [{ t: 'A', ok: true, s: 'juste=2' }, { t: 'B', ok: false }] }]);
    assert.match(latex, /% Barème Tickly : retrait=3\n\\begin\{questionmult\}\{q1\}\\bareme\{b=2\}/);
    assert.match(latex, /\\correctchoice\{A\} % Barème Tickly : juste=2/);
});

test('les blocs de code passent par le format texte, lignes et retraits compris', () => {
    const items = [
        { k: 'q', ty: 'u', p: 1, g: false, e: 'Que vaut `f(3)` ?\n```python\ndef f(x):\n    # carré\n    return x ** 2\n```\nUne seule réponse.', a: [{ t: '9', ok: true }, { t: '- 6', ok: false }] },
        { k: 'q', ty: 'm', p: 2, g: false, e: '```\n+ pas une réponse\n```', a: [{ t: 'a', ok: true }, { t: 'b', ok: true }] },
    ];
    const text = toText(items);
    const back = parseText(text);
    assert.equal(back[0].e, items[0].e);
    assert.deepEqual(back[0].a, items[0].a);
    assert.equal(back[1].e, items[1].e);
    assert.equal(back[1].a.length, 2);
});

test('le contrôle du sujet signale une image sans description ou inconnue', async () => {
    const { issues } = await import('./subject.js');
    const items = [{ k: 'q', ty: 'u', p: 1, e: 'Voir ![](0123456789abcdef.png)', a: [{ t: '![B](fedcba9876543210.jpg)', ok: true }] }];
    assert.deepEqual(issues(items, { images: ['0123456789abcdef.png'] }), [
        'Question 1 : image sans texte alternatif',
        'Question 1 : image « B » introuvable',
    ]);
});

test('les annexes passent par le format texte, et les renvois suivent leur clé', async () => {
    const { appendixLetters, issues } = await import('./subject.js');
    const { createEditorStore } = await import('./editorStore.js');
    const { richToHtml } = await import('./richText.js');
    const items = [
        { k: 'q', ty: 'u', p: 1, g: false, e: 'D’après [annexe:programme], que dit [annexe:carte] ?', a: [{ t: 'a', ok: true }, { t: 'b', ok: false }] },
        { k: 'ann', id: 'programme', t: 'Programme officiel', x: 'Ligne 1\n```\ncode\n```' },
        { k: 'ann', id: 'carte', t: '', x: '' },
    ];
    const text = toText(items);
    assert.match(text, /^=== Programme officiel \{programme\}\nLigne 1\n```/m);
    const back = parseText(text);
    assert.equal(back[0].e, items[0].e);
    assert.deepEqual(back.slice(1), items.slice(1));
    assert.equal(parseText('=== Cartes du monde')[0].id, 'cartes-du-monde');

    const letters = appendixLetters(items);
    assert.deepEqual(letters, { programme: 'A', carte: 'B' });
    assert.equal(richToHtml('Voir [annexe:carte] et [annexe:x]', { letters }), 'Voir annexe B et annexe ?');
    assert.deepEqual(issues([...items, { k: 'q', ty: 'o', p: 1, e: '[annexe:x]', a: [] }]), ['Question 2 : renvoi à l’annexe « x », qui n’existe pas'.replace(/’/g, "'")]);

    const editor = createEditorStore(items);
    editor.renameAppendix(editor.state.items[1], 'Le Programme');
    assert.equal(editor.state.items[1].id, 'le-programme');
    assert.equal(editor.state.items[0].e, 'D’après [annexe:le-programme], que dit [annexe:carte] ?');
    editor.renameAppendix(editor.state.items[2], 'le-programme');
    assert.equal(editor.state.items[2].id, 'le-programme-2');
});

test('ordre fixe et consigne de section passent par le format texte (comme TicklyText.php)', () => {
    const text = "## Auto-évaluation {dans l'ordre; barème unique: juste=2}\nCochez **un seul** niveau.\n\n# Votre niveau ? {4 pts, dans l'ordre}\n- 0\n+ 4";
    const items = parseText(text);
    assert.deepEqual(items[0], { k: 'sec', t: 'Auto-évaluation', x: 'Cochez **un seul** niveau.', o: true, ss: 'juste=2' });
    assert.equal(items[1].o, true);
    assert.equal(toText(items), text);
    assert.equal('x' in parseText('## Partie\n# Q\n+ a')[0], false);
});
