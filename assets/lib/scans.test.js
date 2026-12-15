import assert from 'node:assert/strict';
import { test } from 'node:test';
import { describeFiles, FIRST_DELAY, formatSize, MAX_DELAY, mergeFiles, nextDelay } from './scans.js';

test('les tailles s’écrivent en ko et en Mo, à la française', () => {
    assert.equal(formatSize(200), '1 ko');
    assert.equal(formatSize(812_400), '812 ko');
    assert.equal(formatSize(12_400_000), '12,4 Mo');
    assert.equal(formatSize(100_000_000), '100 Mo');
});

test('les fichiers choisis sont résumés avant l’envoi', () => {
    assert.equal(describeFiles([]), '');
    assert.equal(describeFiles([{ name: 'salle-B.pdf', size: 12_400_000 }]), '1 fichier choisi : salle-B.pdf (12,4 Mo).');
    assert.equal(
        describeFiles([{ name: 'a.pdf', size: 2_000_000 }, { name: 'b.jpg', size: 800_000 }]),
        '2 fichiers choisis : a.pdf (2 Mo), b.jpg (800 ko).',
    );
});

test('l’actualisation ralentit tant que rien ne change, sans dépasser 30 s', () => {
    let delay = FIRST_DELAY;
    const delays = [];
    for (let i = 0; i < 8; i++) {
        delay = nextDelay(delay, false);
        delays.push(delay);
    }
    assert.deepEqual(delays.slice(0, 3), [4500, 6750, 10125]);
    assert.equal(delays.at(-1), MAX_DELAY);
    assert.equal(nextDelay(MAX_DELAY, true), FIRST_DELAY);
});

test('les fichiers choisis en plusieurs fois s’ajoutent, sans doublon ni dépassement', () => {
    const a = { name: 'salle-A.pdf', size: 10, lastModified: 1 };
    const b = { name: 'salle-B.pdf', size: 20, lastModified: 2 };
    const c = { name: 'salle-C.pdf', size: 30, lastModified: 3 };
    const autreA = { name: 'salle-A.pdf', size: 11, lastModified: 4 };

    assert.deepEqual(mergeFiles([a], [b, { ...a }], 20), { files: [a, b], refused: 0 });
    assert.deepEqual(mergeFiles([a], [autreA], 20).files, [a, autreA]);
    assert.deepEqual(mergeFiles([a, b], [c, autreA], 3), { files: [a, b, c], refused: 1 });
});
