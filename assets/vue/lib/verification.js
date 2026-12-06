/*
 * Écran Vérification : textes et enchaînement des points à trancher (testés par verification.test.js).
 * Un point vient de App\Scan\ReviewCases : type « box », « several » ou « id ».
 */
import { LETTERS } from './subject.js';

/** Numéro de copie tel qu'imprimé : 0012. */
export const copyLabel = (copy) => String(copy ?? '?').padStart(4, '0');

/** Ce que montre l'extrait, en une ligne (liste de droite, annonces). */
export function caseTitle(c) {
    if (c.type === 'id') return "Numéro d'élève";
    if (c.type === 'several') return `Question ${c.question}, plusieurs cases`;
    if (c.kind === 'grade') return `Question ${c.question}, note ${c.value}`;
    return `Question ${c.question}, réponse ${LETTERS[c.answer] ?? '?'}`;
}

/** Pourquoi la lecture automatique hésite. */
export function caseReason(c) {
    if (c.type === 'id') return c.read.includes('?') ? 'Chiffre manquant ou en double' : 'Numéro à confirmer';
    if (c.type === 'several') return 'Plusieurs cases cochées à une question à réponse unique';
    return 'Case à moitié noircie';
}

/** La décision prise, en clair. */
export function decisionLabel(c, value) {
    if (c.type === 'box') return value ? 'Cochée' : 'Non cochée';
    if (c.type === 'several') return value === null ? 'Aucune réponse gardée' : `Réponse ${LETTERS[value]} gardée`;
    return `N° ${value}`;
}

/** Description de l'extrait pour les lecteurs d'écran. */
export function cropDescription(c) {
    const title = caseTitle(c);
    return `Extrait du scan, copie ${copyLabel(c.copy)} page ${c.page} : ${title.charAt(0).toLowerCase()}${title.slice(1)}, encadré`;
}

/** Point suivant à trancher : après l'actuel d'abord, puis depuis le début ; -1 s'il n'en reste pas. */
export function nextUndecided(cases, decided, index) {
    const ahead = cases.findIndex((c, i) => i > index && !decided(c));
    return ahead >= 0 ? ahead : cases.findIndex((c) => !decided(c));
}

/** Chiffres seulement, tronqué à la longueur du numéro. */
export const cleanNumber = (value, digits) => String(value).replace(/\D/g, '').slice(0, digits);

/** Envoie une décision ; renvoie le nombre de points qui restent, ou lève une erreur lisible. */
export async function postDecision(url, csrfToken, caseId, value, fetchImpl = fetch) {
    let response;
    try {
        response = await fetchImpl(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrfToken },
            body: JSON.stringify({ case: caseId, value }),
            credentials: 'same-origin',
        });
    } catch {
        throw new Error("Connexion perdue : la décision n'est pas enregistrée. Réessayez.");
    }
    if (response.ok) return (await response.json()).pending;
    let message = "La décision n'est pas enregistrée.";
    try {
        message = (await response.json()).error || message;
    } catch {
        if (response.status === 401 || response.redirected) message = 'Votre session a expiré : reconnectez-vous dans un autre onglet, puis réessayez.';
    }
    throw new Error(message);
}
