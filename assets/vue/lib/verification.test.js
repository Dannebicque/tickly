import assert from 'node:assert/strict';
import { test } from 'node:test';
import { caseReason, caseTitle, cleanNumber, copyLabel, cropDescription, decisionLabel, nextUndecided, postDecision } from './verification.js';

const box = { type: 'box', kind: 'answer', question: 3, answer: 1, copy: 12, page: 2 };
const several = { type: 'several', question: 5, answers: [0, 2], copy: 4, page: 1 };
const id = { type: 'id', read: '2213?087', copy: 4, page: 1 };

test('chaque point se décrit en vocabulaire d’enseignant', () => {
    assert.equal(copyLabel(12), '0012');
    assert.equal(caseTitle(box), 'Question 3, réponse B');
    assert.equal(caseTitle({ ...box, kind: 'grade', value: '1,5' }), 'Question 3, note 1,5');
    assert.equal(caseTitle(several), 'Question 5, plusieurs cases');
    assert.equal(caseTitle(id), "Numéro d'élève");
    assert.equal(caseReason(id), 'Chiffre manquant ou en double');
    assert.equal(cropDescription(box), 'Extrait du scan, copie 0012 page 2 : question 3, réponse B, encadré');
});

test('les décisions s’affichent en clair', () => {
    assert.equal(decisionLabel(box, true), 'Cochée');
    assert.equal(decisionLabel(box, false), 'Non cochée');
    assert.equal(decisionLabel(several, 2), 'Réponse C gardée');
    assert.equal(decisionLabel(several, null), 'Aucune réponse gardée');
    assert.equal(decisionLabel(id, '22134087'), 'N° 22134087');
});

test('le point suivant est le prochain non tranché, puis on reprend au début', () => {
    const cases = [{ d: true }, { d: false }, { d: true }, { d: false }];
    const decided = (c) => c.d;
    assert.equal(nextUndecided(cases, decided, 1), 3);
    assert.equal(nextUndecided(cases, decided, 3), 1);
    assert.equal(nextUndecided(cases.map(() => ({ d: true })), decided, 0), -1);
});

test('le numéro saisi ne garde que les chiffres', () => {
    assert.equal(cleanNumber('2213 4087', 8), '22134087');
    assert.equal(cleanNumber('221340870', 8), '22134087');
});

test('une décision refusée remonte le message du serveur', async () => {
    const sent = [];
    const ok = async (url, init) => {
        sent.push(JSON.parse(init.body));
        return { ok: true, json: async () => ({ pending: 2 }) };
    };
    assert.equal(await postDecision('/d', 't', '7-box:3', true, ok), 2);
    assert.deepEqual(sent, [{ case: '7-box:3', value: true }]);

    const refused = async () => ({ ok: false, status: 422, json: async () => ({ error: "Le numéro d'élève compte 8 chiffres." }) });
    await assert.rejects(postDecision('/d', 't', '7-id', '12', refused), { message: "Le numéro d'élève compte 8 chiffres." });

    const offline = async () => {
        throw new TypeError('Failed to fetch');
    };
    await assert.rejects(postDecision('/d', 't', '7-id', '12', offline), /Connexion perdue/);
});
