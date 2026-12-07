import assert from 'node:assert/strict';
import { test } from 'node:test';
import { scoringQuery, sectionOf } from './scoring.js';

test('la section d’une question est la dernière avant elle', () => {
    const items = [{ k: 'sec', t: 'A', ss: 'juste=2' }, { k: 'q' }, { k: 'sec', t: 'B' }, { k: 'q' }];
    assert.equal(sectionOf(items, 1).t, 'A');
    assert.equal(sectionOf(items, 3).t, 'B');
    assert.equal(sectionOf([{ k: 'q' }], 0), null);
});

test('l’aperçu n’envoie ni énoncé ni texte des réponses', () => {
    const item = { k: 'q', ty: 'm', p: 2, e: 'Énoncé secret', s: 'retrait=3', a: [{ t: 'A', ok: true, s: 'juste=2' }, { t: 'B', ok: false }] };
    const q = JSON.parse(new URLSearchParams(scoringQuery(item, { ss: '', sm: 'toutourien=1' })).get('q'));
    assert.deepEqual(q, { ty: 'm', p: 2, s: 'retrait=3', a: [{ ok: true, s: 'juste=2' }, { ok: false, s: '' }], ss: '', sm: 'toutourien=1' });
});
