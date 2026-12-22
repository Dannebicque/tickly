/*
 * Les onglets de ce navigateur qui ont le même sujet ouvert se signalent entre eux (BroadcastChannel).
 * Les autres appareils ne sont pas vus ici : le serveur refuse leurs enregistrements dépassés (lib/autosave.js).
 */

/**
 * @param {{ name: string, onOthers?: (count: number) => void, onSaved?: (version: string) => void }} options
 *        name : commun aux onglets du même sujet ; onOthers : nombre d'autres onglets ouverts, à chaque changement ;
 *        onSaved : un autre onglet vient d'enregistrer cette version
 */
export function createTabs({ name, onOthers = () => {}, onSaved = () => {}, Channel = globalThis.BroadcastChannel }) {
    // Vieux navigateur : pas d'avertissement à l'ouverture, le serveur protège quand même le sujet
    if (!Channel) return { saved() {}, refresh() {}, close() {} };

    const id = `${Date.now()}-${Math.random()}`;
    const others = new Set();
    const channel = new Channel(name);
    const send = (type, version) => channel.postMessage({ type, from: id, version });

    channel.onmessage = ({ data }) => {
        const before = others.size;
        if (data.type === 'bye') others.delete(data.from);
        else others.add(data.from);
        if (data.type === 'hello') send('here');
        if (others.size !== before) onOthers(others.size);
        if (data.type === 'saved') onSaved(data.version);
    };
    send('hello');

    return {
        /** Prévient les autres onglets qu'une nouvelle version est enregistrée. */
        saved: (version) => send('saved', version),
        /** Recompte les onglets : l'un d'eux a pu se fermer sans prévenir. Sans réponse sous `wait` ms, il est oublié. */
        refresh(wait = 500) {
            const before = others.size;
            others.clear();
            send('hello');
            setTimeout(() => {
                if (others.size === 0 && before > 0) onOthers(0);
            }, wait);
        },
        close() {
            send('bye');
            channel.close();
        },
    };
}
