/*
 * Étape Scans : logique pure de la zone de dépôt et du suivi de la lecture (testée par scans.test.js).
 */

const number = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 });

/** Taille lisible par un enseignant : « 800 ko », « 12,4 Mo ». */
export function formatSize(bytes) {
    if (bytes < 1000 * 1000) {
        return `${number.format(Math.max(1, Math.round(bytes / 1000)))} ko`;
    }
    return `${number.format(bytes / (1000 * 1000))} Mo`;
}

/** Phrase qui résume les fichiers choisis, avant l'envoi. */
export function describeFiles(files) {
    const list = [...files];
    if (list.length === 0) {
        return '';
    }
    const names = list.map((file) => `${file.name} (${formatSize(file.size)})`).join(', ');
    return list.length === 1 ? `1 fichier choisi : ${names}.` : `${list.length} fichiers choisis : ${names}.`;
}

export const FIRST_DELAY = 3000;
export const MAX_DELAY = 30000;

/** Délai avant la prochaine actualisation : il s'allonge tant que rien ne change. */
export function nextDelay(delay, changed) {
    if (changed) {
        return FIRST_DELAY;
    }
    return Math.min(MAX_DELAY, Math.round(delay * 1.5));
}
