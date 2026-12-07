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

/** Même fichier choisi deux fois : même nom, même taille, même date. */
function sameFile(a, b) {
    return a.name === b.name && a.size === b.size && a.lastModified === b.lastModified;
}

/**
 * Ajoute des fichiers à ceux déjà choisis, sans doublon et sans dépasser la limite d'un envoi.
 * Renvoie les fichiers gardés et le nombre de fichiers écartés faute de place.
 */
export function mergeFiles(current, added, max) {
    const files = [...current];
    let refused = 0;
    for (const file of added) {
        if (files.some((kept) => sameFile(kept, file))) {
            continue;
        }
        if (files.length >= max) {
            refused++;
            continue;
        }
        files.push(file);
    }
    return { files, refused };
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
