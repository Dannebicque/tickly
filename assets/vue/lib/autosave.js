/*
 * Enregistrement automatique : attend une pause dans la saisie, n'envoie
 * jamais deux enregistrements à la fois, et renvoie la dernière version si
 * elle a changé pendant l'envoi.
 *
 * États : 'saved' (rien en attente), 'pending' (modifié, envoi à venir),
 * 'saving' (envoi en cours), 'error' (échec : message dans error).
 */
export function createAutosave({ save, delay = 800, onChange = () => {} }) {
    let timer = null;
    let inFlight = false;
    let dirty = false;
    let latest = null;
    const status = { state: 'saved', error: '' };

    const set = (state, error = '') => {
        status.state = state;
        status.error = error;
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
            set('error', error?.message || "L'enregistrement a échoué.");
        }
    }

    return {
        status,
        /** Signale une modification : l'envoi part après `delay` ms sans autre changement. */
        schedule(value) {
            latest = value;
            dirty = true;
            if (!inFlight) set('pending');
            clearTimeout(timer);
            timer = setTimeout(flush, delay);
        },
        /** Envoie tout de suite ce qui attend (bouton Réessayer, départ de la page). */
        flush,
        hasUnsavedChanges: () => dirty || inFlight,
    };
}

/** Envoie le sujet au serveur ; rejette avec le message d'erreur lisible renvoyé par Tickly. */
export async function putSubject(url, csrfToken, items, fetchImpl = fetch) {
    let response;
    try {
        response = await fetchImpl(url, {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrfToken },
            body: JSON.stringify({ items }),
            credentials: 'same-origin',
        });
    } catch {
        throw new Error('Connexion perdue : vos modifications seront envoyées au retour du réseau.');
    }
    if (response.ok) return response.json();
    let message = "L'enregistrement a échoué.";
    try {
        message = (await response.json()).error || message;
    } catch {
        // réponse non JSON (page de connexion après expiration de la session…)
        if (response.status === 401 || response.redirected) message = 'Votre session a expiré : reconnectez-vous dans un autre onglet, puis réessayez.';
    }
    throw new Error(message);
}
