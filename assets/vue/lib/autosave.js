/*
 * Enregistrement automatique : attend une pause dans la saisie, n'envoie
 * jamais deux enregistrements à la fois, et renvoie la dernière version si
 * elle a changé pendant l'envoi.
 *
 * États : 'saved' (rien en attente), 'pending' (modifié, envoi à venir),
 * 'saving' (envoi en cours), 'error' (échec : message dans error, code renvoyé par
 * le serveur dans code, par exemple 'locked' ou 'regrade' pour une épreuve aux copies générées).
 * Avec le code 'stale' (sujet modifié ailleurs), les envois automatiques s'arrêtent jusqu'à flush().
 */
export function createAutosave({ save, delay = 800, onChange = () => {} }) {
    let timer = null;
    let inFlight = false;
    let dirty = false;
    let latest = null;
    const status = { state: 'saved', error: '', code: '' };

    const set = (state, error = '', code = '') => {
        status.state = state;
        status.error = error;
        status.code = code;
        onChange({ ...status });
    };

    async function flush() {
        clearTimeout(timer);
        timer = null;
        if (inFlight || !dirty) return;
        inFlight = true;
        dirty = false;
        set('saving');
        try {
            await save(latest);
            inFlight = false;
            if (dirty) {
                set('pending');
                timer = setTimeout(flush, delay);
            } else {
                set('saved');
            }
        } catch (error) {
            inFlight = false;
            dirty = true;
            set('error', error?.message || "L'enregistrement a échoué.", error?.code || '');
        }
    }

    return {
        status,
        /** Signale une modification : l'envoi part après `delay` ms sans autre changement. */
        schedule(value) {
            latest = value;
            dirty = true;
            if (status.state === 'error' && status.code === 'stale') return;
            if (!inFlight) set('pending');
            clearTimeout(timer);
            timer = setTimeout(flush, delay);
        },
        /** Envoie tout de suite ce qui attend (bouton Réessayer, départ de la page). */
        flush,
        hasUnsavedChanges: () => dirty || inFlight,
    };
}

/**
 * Envoie le sujet au serveur ; rejette avec le message d'erreur lisible renvoyé par Tickly (et son code).
 * regrade : l'enseignant accepte que les notes déjà calculées changent (copies générées, scans déposés).
 * version : version du sujet sur laquelle porte la modification ; le serveur refuse (code 'stale') si elle est dépassée.
 * L'erreur porte unconfirmed quand on ne sait pas si le serveur a enregistré (réponse perdue).
 */
export async function putSubject(url, csrfToken, items, fetchImpl = fetch, { regrade = false, version = '' } = {}) {
    let response;
    try {
        response = await fetchImpl(url, {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrfToken },
            body: JSON.stringify({ items, ...(version && { version }), ...(regrade && { regrade: true }) }),
            credentials: 'same-origin',
        });
    } catch {
        throw Object.assign(new Error('Connexion perdue : vos modifications seront envoyées au retour du réseau.'), { unconfirmed: true });
    }
    if (response.ok) return response.json();
    let message = "L'enregistrement a échoué.";
    let code = '';
    let current = '';
    try {
        const data = await response.json();
        current = data.version || '';
        message = data.error || message;
        code = data.code || '';
    } catch {
        // réponse non JSON (page de connexion après expiration de la session…)
        if (response.status === 401 || response.redirected) message = 'Votre session a expiré : reconnectez-vous dans un autre onglet, puis réessayez.';
    }
    throw Object.assign(new Error(message), { code, version: current, unconfirmed: response.status >= 500 });
}

/**
 * Enregistre le sujet en suivant sa version, pour ne jamais écraser sans prévenir ce qu'un autre onglet a enregistré.
 * onSaved(version) est appelé après chaque enregistrement.
 */
export function createSubjectSaver({ url, csrfToken, version = '', onSaved = () => {}, fetchImpl = fetch }) {
    let base = version;
    let current = '';
    // Dernier sujet envoyé dont la réponse s'est perdue : il est peut-être enregistré
    let unconfirmed = null;

    async function put(items, options) {
        try {
            const saved = await putSubject(url, csrfToken, items, fetchImpl, { ...options, version: base });
            unconfirmed = null;
            base = saved.version || base;
            onSaved(base);
        } catch (error) {
            unconfirmed = error.unconfirmed ? items : null;
            if (error.code === 'stale') current = error.version;
            throw error;
        }
    }

    return {
        get version() {
            return base;
        },
        async save(items, options = {}) {
            if (unconfirmed) {
                // Le renvoyer d'abord : sinon notre propre enregistrement passerait pour celui d'un autre onglet
                try {
                    await put(unconfirmed, options);
                } catch (error) {
                    if (error.unconfirmed || error.code === 'stale') throw error;
                }
            }
            await put(items, options);
        },
        /** L'enseignant garde sa version : le prochain enregistrement remplace la version enregistrée qu'on lui a signalée. */
        overwrite() {
            base = current || base;
        },
    };
}
