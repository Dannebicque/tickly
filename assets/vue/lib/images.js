/*
 * Images du sujet : envoi au serveur (App\Controller\ExamImageController) et texte à insérer.
 */

/** ![description](nom) ; les crochets et sauts de ligne de la description sont retirés. */
export function imageMarkup(alt, name) {
    return `![${String(alt).replace(/[[\]\n\r]+/g, ' ').replace(/\s+/g, ' ').trim()}](${name})`;
}

/** Ajoute un morceau à un texte : sur sa propre ligne (énoncé) ou à la suite (réponse). */
export function appendTo(text, piece, ownLine = true) {
    const current = String(text ?? '').replace(/\s+$/, '');
    if (!current) return piece;
    return `${current}${ownLine ? '\n' : ' '}${piece}`;
}

/** @returns {Promise<{name: string, url: string}>} */
export async function uploadImage(url, token, file, fetchImpl = fetch) {
    const body = new FormData();
    body.append('image', file);
    let response;
    try {
        response = await fetchImpl(url, { method: 'POST', headers: { 'X-CSRF-Token': token, Accept: 'application/json' }, body });
    } catch {
        throw new Error('Envoi impossible : vérifiez votre connexion, puis réessayez.');
    }
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        throw new Error(data.error || (response.status === 413 ? 'Image trop lourde : 2 Mo au plus.' : 'L\'image n\'a pas pu être envoyée. Réessayez.'));
    }
    return data;
}
