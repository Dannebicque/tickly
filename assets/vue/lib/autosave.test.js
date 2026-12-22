import assert from 'node:assert/strict';
import { mock, test } from 'node:test';
import { createAutosave, createSubjectSaver, putSubject } from './autosave.js';

const tick = () => new Promise((resolve) => setImmediate(resolve));

test('l’enregistrement attend une pause dans la saisie', async () => {
    mock.timers.enable({ apis: ['setTimeout'] });
    const saved = [];
    const autosave = createAutosave({ save: async (v) => saved.push(v), delay: 800 });

    autosave.schedule(1);
    mock.timers.tick(500);
    autosave.schedule(2);
    mock.timers.tick(500);
    assert.deepEqual(saved, []);
    assert.equal(autosave.status.state, 'pending');

    mock.timers.tick(300);
    await tick();
    assert.deepEqual(saved, [2]);
    assert.equal(autosave.status.state, 'saved');
    mock.timers.reset();
});

test('une modification pendant l’envoi repart après lui, jamais en parallèle', async () => {
    mock.timers.enable({ apis: ['setTimeout'] });
    let release;
    const calls = [];
    const autosave = createAutosave({
        save: (v) => {
            calls.push(v);
            return new Promise((resolve) => (release = resolve));
        },
        delay: 100,
    });

    autosave.schedule('a');
    mock.timers.tick(100);
    assert.equal(autosave.status.state, 'saving');
    autosave.schedule('b');
    mock.timers.tick(100);
    assert.deepEqual(calls, ['a'], 'pas de second envoi pendant le premier');

    release();
    await tick();
    assert.equal(autosave.status.state, 'pending');
    mock.timers.tick(100);
    assert.deepEqual(calls, ['a', 'b']);
    release();
    await tick();
    assert.equal(autosave.status.state, 'saved');
    assert.equal(autosave.hasUnsavedChanges(), false);
    mock.timers.reset();
});

test('un échec garde la modification et expose le message', async () => {
    const autosave = createAutosave({ save: async () => { throw new Error('Élément 2 : type inconnu.'); } });
    autosave.schedule('x');
    await autosave.flush();
    assert.equal(autosave.status.state, 'error');
    assert.equal(autosave.status.error, 'Élément 2 : type inconnu.');
    assert.equal(autosave.hasUnsavedChanges(), true);
});

test('putSubject envoie le jeton et relaie le message d’erreur du serveur', async () => {
    let request;
    const ok = await putSubject('/s', 'jeton', [{ k: 'sec', t: 'A' }], async (url, init) => {
        request = init;
        return { ok: true, json: async () => ({ questions: 0 }) };
    });
    assert.deepEqual(ok, { questions: 0 });
    assert.equal(request.method, 'PUT');
    assert.equal(request.headers['X-CSRF-Token'], 'jeton');
    assert.deepEqual(JSON.parse(request.body), { items: [{ k: 'sec', t: 'A' }] });

    await assert.rejects(
        putSubject('/s', 'jeton', [], async () => ({ ok: false, status: 422, json: async () => ({ error: 'Le sujet reçu est illisible.' }) })),
        { message: 'Le sujet reçu est illisible.' },
    );
    await assert.rejects(putSubject('/s', 'jeton', [], async () => { throw new TypeError('Failed to fetch'); }), /Connexion perdue/);
});

test('copies générées : le code du serveur est relayé, la confirmation des notes est envoyée', async () => {
    const conflict = async () => ({ ok: false, status: 409, json: async () => ({ error: 'Confirmez.', code: 'regrade' }) });
    await assert.rejects(putSubject('/s', 'jeton', [], conflict), { message: 'Confirmez.', code: 'regrade' });

    let body;
    await putSubject('/s', 'jeton', [], async (url, init) => {
        body = JSON.parse(init.body);
        return { ok: true, json: async () => ({}) };
    }, { regrade: true });
    assert.deepEqual(body, { items: [], regrade: true });

    const autosave = createAutosave({ save: () => conflict().then(async (r) => { throw Object.assign(new Error((await r.json()).error), { code: 'locked' }); }) });
    autosave.schedule([]);
    await autosave.flush();
    assert.equal(autosave.status.state, 'error');
    assert.equal(autosave.status.code, 'locked');
});

test('sujet modifié ailleurs : les envois automatiques s’arrêtent jusqu’au choix de l’enseignant', async () => {
    mock.timers.enable({ apis: ['setTimeout'] });
    const sent = [];
    let stale = true;
    const autosave = createAutosave({
        save: async (v) => {
            sent.push(v);
            if (stale) throw Object.assign(new Error('Modifié ailleurs.'), { code: 'stale' });
        },
        delay: 100,
    });
    autosave.schedule('a');
    await autosave.flush();
    autosave.schedule('b');
    mock.timers.tick(500);
    await tick();
    assert.deepEqual(sent, ['a']);
    assert.equal(autosave.status.code, 'stale', 'le message reste affiché pendant la saisie');

    stale = false;
    await autosave.flush();
    assert.deepEqual(sent, ['a', 'b'], 'la dernière saisie est envoyée');
    assert.equal(autosave.status.state, 'saved');
    mock.timers.reset();
});

/** Serveur simulé : même règle que ExamController::storeSubject, la version est le contenu. */
function fakeServer(initial) {
    const server = { subject: JSON.stringify(initial), loseResponse: false };
    server.fetch = async (url, init) => {
        const { items, version } = JSON.parse(init.body);
        const next = JSON.stringify(items);
        if (version !== server.subject && next !== server.subject) {
            return { ok: false, status: 409, json: async () => ({ error: 'Modifié ailleurs.', code: 'stale', version: server.subject }) };
        }
        server.subject = next;
        if (server.loseResponse) throw new TypeError('Failed to fetch');
        return { ok: true, json: async () => ({ version: next }) };
    };
    server.tab = (onSaved) => createSubjectSaver({ url: '/s', csrfToken: 'jeton', version: server.subject, onSaved, fetchImpl: server.fetch });
    return server;
}

test('deux onglets : le second n’écrase pas le premier, sauf si l’enseignant le demande', async () => {
    const server = fakeServer(['départ']);
    const saved = [];
    const first = server.tab((version) => saved.push(version));
    const second = server.tab();

    await first.save(['un']);
    await first.save(['un', 'suite']);
    assert.equal(saved.length, 2, 'un onglet seul enregistre sans conflit');

    await assert.rejects(second.save(['deux']), { code: 'stale' });
    assert.equal(server.subject, '["un","suite"]');

    second.overwrite();
    await second.save(['deux']);
    assert.equal(server.subject, '["deux"]');
    await assert.rejects(first.save(['un', 'fin']), { code: 'stale' });
});

test('réponse perdue : l’onglet ne se met pas en conflit avec lui-même', async () => {
    const server = fakeServer(['départ']);
    const tab = server.tab();
    server.loseResponse = true;
    await assert.rejects(tab.save(['a']), /Connexion perdue/);
    server.loseResponse = false;

    await tab.save(['a', 'b']);
    assert.equal(server.subject, '["a","b"]');
});
