/*
 * Focus à l'arrivée sur un écran. Turbo remplace la page sans la recharger : sans ce module, le focus
 * est perdu et un lecteur d'écran ne dit rien. On le place, dans l'ordre, sur le récapitulatif des erreurs,
 * sur le message de réussite, sur le résultat demandé (data-page-focus), sinon sur le titre de l'écran.
 * Un focus déjà placé (autofocus, filtre, lien vers une partie de la page) n'est pas déplacé, sauf
 * l'autofocus d'un formulaire quand un message de réussite l'accompagne.
 */
const RESULTS = ['main .alert[role="alert"]', 'main .alert[role="status"]', 'main [data-page-focus]'];

const focusIsFree = () => !document.activeElement || document.activeElement === document.body;

function focusOn(element, options) {
    if (!element.hasAttribute('tabindex')) element.setAttribute('tabindex', '-1');
    element.focus(options);
}

function placeFocus(firstLoad) {
    const message = document.querySelector('main .alert[role="status"]');
    if (!focusIsFree()) {
        // « Un e-mail vient de partir » passe avant l'autofocus du formulaire affiché avec lui
        if (message && document.activeElement.autofocus) focusOn(message);
        return;
    }

    const result = RESULTS.map((selector) => document.querySelector(selector)).find(Boolean);
    if (result) {
        focusOn(result);
        return;
    }
    // Premier chargement : le navigateur annonce lui-même la page. Lien vers une partie : Turbo y a déjà mené.
    if (firstLoad || (window.location.hash && document.getElementById(decodeURIComponent(window.location.hash.slice(1))))) return;

    focusTitle();
}

/** Sans faire défiler : au retour arrière, la page garde sa position. */
function focusTitle() {
    const target = document.querySelector('main h1') ?? document.getElementById('main');
    if (target) focusOn(target, { preventScroll: true });
}

/**
 * L'éditeur (îlot Vue) affiche son titre après la page, à la place d'un titre d'attente :
 * lui donner le focus dès qu'il arrive, sauf si l'enseignant est déjà ailleurs.
 */
function followLateTitle() {
    const main = document.getElementById('main');
    if (document.activeElement !== main && !document.activeElement?.matches('main h1')) return null;
    const observer = new MutationObserver(() => {
        const lost = focusIsFree() || document.activeElement === main;
        if (lost && main.querySelector('h1')) focusTitle();
    });
    observer.observe(main, { childList: true, subtree: true });
    return observer;
}

export function startPageFocus() {
    let observer = null;
    const arrive = (firstLoad) => {
        if (document.documentElement.hasAttribute('data-turbo-preview')) return;
        observer?.disconnect();
        placeFocus(firstLoad);
        observer = firstLoad ? null : followLateTitle();
    };
    // turbo:load suit chaque visite ; un formulaire refusé (422) ne déclenche que turbo:render
    document.addEventListener('turbo:render', () => arrive(false));
    document.addEventListener('turbo:load', () => {
        arrive(true);
        document.addEventListener('turbo:load', () => arrive(false));
    }, { once: true });

    // Dès la première action, plus rien ne déplace le focus
    const stop = () => observer?.disconnect();
    document.addEventListener('keydown', stop, true);
    document.addEventListener('pointerdown', stop, true);
}
