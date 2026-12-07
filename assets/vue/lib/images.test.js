import { test } from 'node:test';
import assert from 'node:assert/strict';
import { appendTo, imageMarkup, uploadImage } from './images.js';

test('le texte inséré décrit l’image sans casser la syntaxe', () => {
    assert.equal(imageMarkup(' Courbe [f]\n ', '0123456789abcdef.png'), '![Courbe f](0123456789abcdef.png)');
    assert.equal(appendTo('Énoncé  ', 'X'), 'Énoncé\nX');
    assert.equal(appendTo('A', 'X', false), 'A X');
    assert.equal(appendTo('', 'X'), 'X');
});

test('l’envoi renvoie le nom, ou le message du serveur', async () => {
    const ok = async () => ({ ok: true, status: 200, json: async () => ({ name: 'a.png' }) });
    assert.deepEqual(await uploadImage('/u', 't', new Blob(['x']), ok), { name: 'a.png' });
    const refused = async () => ({ ok: false, status: 422, json: async () => ({ error: 'Format non pris en charge.' }) });
    await assert.rejects(uploadImage('/u', 't', new Blob(['x']), refused), /Format non pris en charge/);
});
