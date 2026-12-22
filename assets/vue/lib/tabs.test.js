import assert from 'node:assert/strict';
import { mock, test } from 'node:test';
import { createTabs } from './tabs.js';

/** BroadcastChannel simulé, sans délai : un message va à tous les autres canaux du même nom. */
function fakeChannels() {
    const open = new Set();
    return class {
        constructor(name) {
            this.name = name;
            open.add(this);
        }
        postMessage(data) {
            [...open].filter((c) => c !== this && c.name === this.name).forEach((c) => c.onmessage?.({ data }));
        }
        close() {
            open.delete(this);
        }
    };
}

const openTab = (Channel, name = 'sujet') => {
    const seen = { others: 0, saved: [] };
    seen.tab = createTabs({ name, Channel, onOthers: (n) => (seen.others = n), onSaved: (v) => seen.saved.push(v) });
    return seen;
};

test('deux onglets sur le même sujet se voient, puis s’oublient à la fermeture', () => {
    const Channel = fakeChannels();
    const a = openTab(Channel);
    const elsewhere = openTab(Channel, 'autre sujet');
    assert.equal(a.others, 0);

    const b = openTab(Channel);
    assert.deepEqual([a.others, b.others, elsewhere.others], [1, 1, 0]);

    b.tab.saved('v2');
    assert.deepEqual([a.saved, b.saved, elsewhere.saved], [['v2'], [], []]);

    b.tab.close();
    assert.equal(a.others, 0);
});

test('un onglet disparu sans prévenir est oublié à la vérification suivante', () => {
    mock.timers.enable({ apis: ['setTimeout'] });
    const Channel = fakeChannels();
    const a = openTab(Channel);
    const ghost = new Channel('sujet');
    ghost.postMessage({ type: 'hello', from: 'fantôme' });
    ghost.close();
    assert.equal(a.others, 1);

    a.tab.refresh();
    mock.timers.tick(500);
    assert.equal(a.others, 0);
    mock.timers.reset();
});

test('sans BroadcastChannel, rien ne casse', () => {
    const tabs = createTabs({ name: 'sujet', Channel: null });
    tabs.saved('v1');
    tabs.refresh();
    tabs.close();
});
