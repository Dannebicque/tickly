import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { amcOpenOptions } from './latexFormat.js';
import { ANSWER_LINES, answerColumns, answerLines, answerLinesLabel, headingLevel, incompleteReason, parseAnswerLines, pastedAnswers } from './subject.js';
import { parseText, toText } from './textFormat.js';

test('les lignes de réponse par défaut sont celles de la copie imprimée (rendu.json)', () => {
    const rendering = JSON.parse(readFileSync(new URL('../../../templates/typst/rendu.json', import.meta.url), 'utf8'));
    assert.deepEqual(rendering.answerLines, { count: ANSWER_LINES.count, height: ANSWER_LINES.height, dots: ANSWER_LINES.dots });
});

test('lignes de réponse : valeurs par défaut, bornes et pointillés', () => {
    assert.deepEqual(answerLines({ l: 6 }), { count: 6, height: 8, dots: true });
    assert.deepEqual(answerLines({ l: 4, lh: 5, d: false }), { count: 4, height: 5, dots: false });
    assert.deepEqual(answerLines({ l: '', lh: '' }), { count: 5, height: 8, dots: true });
    assert.deepEqual(answerLines({ l: 99, lh: 1 }), { count: 40, height: 4, dots: true });
});

test('format texte : hauteur de ligne et cadre vide, dans les deux sens', () => {
    assert.deepEqual(parseAnswerLines('rédigée, 6 lignes de 7,5 mm, sans pointillés, 2 pts'), { lh: 7.5, d: false });
    assert.deepEqual(parseAnswerLines('rédigée, 3 lignes de 1 cm'), { lh: 10 });
    assert.deepEqual(parseAnswerLines('rédigée, 3 lignes, cadre vide'), { d: false });
    assert.deepEqual(parseAnswerLines('rédigée, 3 lignes'), {});
    assert.equal(answerLinesLabel({ l: 6, lh: 7.5, d: false }), '6 lignes de 7,5 mm, sans pointillés');
    assert.equal(answerLinesLabel({ l: 6 }), '6 lignes');

    const text = '# Justifiez. {rédigée, 4 lignes de 10 mm, sans pointillés, 3 pts}';
    const [q] = parseText(text);
    assert.deepEqual({ ty: q.ty, l: q.l, lh: q.lh, d: q.d, p: q.p }, { ty: 'o', l: 4, lh: 10, d: false, p: 3 });
    assert.equal(toText([q]), text);
});

test('export LaTeX : options de \\AMCOpen d’AMC (lineheight en cm)', () => {
    assert.equal(amcOpenOptions({ l: 4, lh: 5, d: false }), 'lines=4,lineheight=0.5cm,dots=false');
    assert.equal(amcOpenOptions({ l: 3 }), 'lines=3,lineheight=0.8cm,dots=true');
});

test('colonnes des réponses comme sur la copie (CopyBuilder)', () => {
    assert.equal(answerColumns(['2', '3', '4', '5']), 4);
    assert.equal(answerColumns(['court', 'court']), 2);
    assert.equal(answerColumns(['une réponse un peu plus longue que trente-deux signes', 'b']), 1);
    assert.equal(answerColumns(['réponse moyenne', 'autre', 'trois', 'quatre réponses']), 2);
});

test('pastedAnswers retire puces, lettres et numéros', () => {
    assert.deepEqual(pastedAnswers('- un\r\n\nb) deux\n3. trois\n• quatre\n'), ['un', 'deux', 'trois', 'quatre']);
    assert.deepEqual(pastedAnswers('3.14\n-5'), ['3.14', '-5']);
});

test('incompleteReason dit ce qui manque', () => {
    const q = { k: 'q', ty: 'u', e: 'Énoncé', a: [{ t: 'a', ok: true }, { t: 'b', ok: false }] };
    assert.equal(incompleteReason(q), '');
    assert.equal(incompleteReason({ ...q, e: ' ' }), 'Énoncé vide');
    assert.equal(incompleteReason({ ...q, a: [{ t: 'a', ok: false }] }), 'Bonne réponse à cocher');
    assert.equal(incompleteReason({ ...q, ty: 'o', a: [] }), '');
});

test('headingLevel : h3 sous une section, sauf section et annexe', () => {
    const items = [{ k: 'q' }, { k: 'sec' }, { k: 'q' }, { k: 'ann' }];
    assert.deepEqual(items.map((_, i) => headingLevel(items, i)), ['h2', 'h2', 'h3', 'h2']);
});
