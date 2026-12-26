/*
 * Tests au clavier, sans jamais toucher la souris.
 *
 *   BASE_URL=http://127.0.0.1:6600 npm run a11y:clavier            tout
 *   BASE_URL=http://127.0.0.1:6600 npm run a11y:clavier -- menu    les scénarios et écrans dont le nom contient « menu »
 *
 * 1. Parcours de chaque écran avec Tab, sur ordinateur, téléphone et fenêtre zoomée à 200 % : tout ce qui
 *    s'actionne est atteint, le focus se voit, n'est jamais caché sous une barre et ne reste pas piégé.
 * 2. Scénarios : ce que le focus devient après une action (éditeur, alerte entre onglets, vérification,
 *    formulaires en erreur, passage d'un écran à l'autre).
 *
 * Rien n'est enregistré : les scénarios répondent à la place du serveur. Ces tests ne remplacent pas un
 * lecteur d'écran, voir docs/verification-lecteur-ecran.md.
 */
import { BASE_URL, PAGES, PUBLIC_PAGES, launch, logIn, open } from './pages.mjs';

const VIEWPORTS = {
    ordinateur: { width: 1280, height: 800 },
    téléphone: { width: 375, height: 740 },
    'zoom 200 %': { width: 640, height: 400 },
};
const WORKERS = 4;
const only = process.argv[2]?.toLowerCase() ?? '';
const EDITOR = '/epreuves/derivation/questions';
const OPEN_QUESTION = `${EDITOR}, question ouverte`;

const browser = await launch();
const results = [];

/* Une seule connexion, partagée par tous les contextes */
const loginContext = await browser.newContext();
await logIn(await loginContext.newPage());
const storageState = await loginContext.storageState();
await loginContext.close();

function check(condition, message) {
    if (!condition) throw new Error(message);
}

/* ---------- 1. Parcours avec Tab ---------- */

/** Décrit l'élément focalisé (dans la page) ; null quand le focus est revenu au document. */
function describeFocus() {
    const el = document.activeElement;
    if (!el || el === document.body || el === document.documentElement) return null;
    window.reached ??= [];
    const known = window.reached.indexOf(el);
    if (known < 0) window.reached.push(el);
    const label = (el.getAttribute('aria-label') || el.innerText || el.name || el.id || '').replace(/\s+/g, ' ').trim();

    // Contour de l'élément, ou d'un conteneur qui le porte à sa place (:has(:focus-visible), :focus-within)
    let ring = false;
    for (let node = el, i = 0; node && i < 4 && !ring; node = node.parentElement, i++) {
        const style = getComputedStyle(node);
        ring = style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) >= 2;
    }

    // Au moins un point visible à l'écran, pas sous une barre collée (WCAG 2.4.11)
    const box = getComputedStyle(el).opacity === '0' ? (el.closest('label') ?? el) : el;
    const visible = [...box.getClientRects()].some((r) => [0.05, 0.5, 0.95].some((x) => [0.1, 0.5, 0.9].some((y) => {
        const hit = document.elementFromPoint(r.x + r.width * x, r.y + r.height * y);
        return hit && (box.contains(hit) || hit.contains(box));
    })));

    return { index: known < 0 ? window.reached.length - 1 : known, known: known >= 0, name: `${el.tagName.toLowerCase()} « ${label.slice(0, 60)} »`, ring, visible, positive: el.tabIndex > 0 };
}

/** Ce qui s'actionne à l'écran mais que Tab n'a pas atteint. Un groupe de boutons radio n'a qu'un arrêt. */
function describeMissed() {
    const reached = new Set(window.reached);
    const radios = new Set(window.reached.filter((el) => el.type === 'radio').map((el) => el.name));
    return [...document.querySelectorAll('a[href], button, input, select, textarea, summary, [tabindex]')]
        .filter((el) => el.tabIndex >= 0 && !el.disabled && el.type !== 'hidden' && el.checkVisibility({ visibilityProperty: true }))
        .filter((el) => !reached.has(el) && !(el.type === 'radio' && radios.has(el.name)))
        .map((el) => el.outerHTML.replace(/\s+/g, ' ').slice(0, 110));
}

async function walk(page, path) {
    const problems = [];
    if (path === OPEN_QUESTION) {
        await openEditor(page);
        await openQuestion(page);
        await page.locator('.block-form .settings > summary').focus();
        await press(page, 'Enter');
    } else {
        await open(page, path);
    }
    // La barre de débogage Symfony n'existe qu'en développement
    await page.evaluate(() => document.querySelectorAll('.sf-toolbar').forEach((el) => el.remove()));

    let last = null;
    let back = 0;
    for (let i = 0; i < 600; i++) {
        await page.keyboard.press('Tab');
        const focus = await page.evaluate(describeFocus);
        if (!focus) {
            if (++back > 1) break;
            continue;
        }
        // Un champ date a plusieurs arrêts : même élément, ce n'est pas un piège
        if (focus.known && focus.index === last && i < 599) continue;
        if (focus.known) {
            if (focus.index !== 0) problems.push(`le focus revient en arrière sur ${focus.name}`);
            break;
        }
        last = focus.index;
        if (last === 0 && path !== OPEN_QUESTION && !focus.name.includes('Aller au contenu') && !page.url().endsWith('/connexion')) problems.push(`premier arrêt inattendu : ${focus.name}`);
        if (!focus.ring) problems.push(`focus invisible : ${focus.name}`);
        if (!focus.visible) problems.push(`focus caché (barre collée ou hors de l'écran) : ${focus.name}`);
        if (focus.positive) problems.push(`tabindex positif : ${focus.name}`);
    }
    problems.push(...(await page.evaluate(describeMissed)).map((html) => `jamais atteint : ${html}`));
    if (problems.length) throw new Error(problems.slice(0, 8).join('\n        '));
}

/* ---------- 2. Scénarios ---------- */

const scenarios = [];
const scenario = (name, run, options = {}) => scenarios.push({ name, run, ...options });

const press = async (page, ...keys) => {
    for (const key of keys) await page.keyboard.press(key);
};

/** Attend que l'élément focalisé remplisse la condition ; sinon, dit où est le focus. */
async function focused(page, selector, message) {
    const where = () => page.evaluate(() => {
        const el = document.activeElement;
        return el === document.body ? 'le document (focus perdu)' : el.outerHTML.replace(/\s+/g, ' ').slice(0, 140);
    });
    await page.waitForFunction((s) => document.activeElement?.matches(s), selector, { timeout: 4000 }).catch(async () => {
        throw new Error(`${message} : attendu ${selector}, focus sur ${await where()}`);
    });
}

/** Le texte est dans une zone annoncée (role="status" ou "alert"), pas seulement affiché. */
async function announced(page, text) {
    await page.waitForFunction((t) => [...document.querySelectorAll('[role=status], [role=alert], [aria-live]')].some((el) => el.textContent.replace(/\s+/g, ' ').includes(t)), text, { timeout: 4000 }).catch(() => {
        throw new Error(`« ${text} » n'est dans aucune zone annoncée`);
    });
}

/** Avance avec Tab jusqu'à l'élément, comme au clavier. */
async function tabTo(page, selector, key = 'Tab') {
    for (let i = 0; i < 150; i++) {
        if (await page.evaluate((s) => document.activeElement?.matches(s), selector)) return;
        await page.keyboard.press(key);
    }
    throw new Error(`${selector} n'est pas atteint avec ${key}`);
}

/** Place le focus sur un élément pour partir de là. */
const from = (page, role, name) => page.getByRole(role, { name }).first().focus();

/** Ouvre l'éditeur ; les enregistrements reçoivent la réponse donnée, rien n'arrive au serveur. */
async function openEditor(page, reply = () => ({ json: { version: 'test' } })) {
    let calls = 0;
    await page.route('**/sujet', async (route) => {
        const answer = reply(++calls);
        if (answer === 'abort') return route.abort();
        return route.fulfill(answer);
    });
    await page.goto(BASE_URL + EDITOR, { waitUntil: 'networkidle' });
    await page.getByRole('heading', { name: 'Questions', level: 1 }).waitFor();
}

async function openQuestion(page, number = 1) {
    await from(page, 'button', new RegExp(`^Modifier la question ${number}$`));
    await press(page, 'Enter');
    await focused(page, '.block-form textarea', 'ouvrir une question place le focus dans l\'énoncé');
}

/* Passage d'un écran à l'autre */

scenario('Lien « Aller au contenu »', async (page) => {
    await page.goto(`${BASE_URL}/epreuves`, { waitUntil: 'networkidle' });
    await press(page, 'Tab', 'Enter');
    await focused(page, '#main', 'le lien d\'évitement place le focus dans le contenu');
    await press(page, 'Tab');
    check(await page.evaluate(() => document.querySelector('main').contains(document.activeElement)), 'le premier Tab suivant sort du contenu');
});

scenario('Changer d\'écran place le focus sur le titre', async (page) => {
    await page.goto(`${BASE_URL}/epreuves`, { waitUntil: 'networkidle' });
    await from(page, 'link', 'Listes d\'élèves');
    await press(page, 'Enter');
    await page.waitForURL('**/eleves');
    await focused(page, 'h1', 'après un lien de navigation');
    await page.goBack();
    await page.waitForURL('**/epreuves');
    await focused(page, 'h1', 'après le retour arrière');
});

scenario('Changer d\'étape vers l\'éditeur place le focus sur le titre', async (page) => {
    await page.goto(`${BASE_URL}/epreuves/derivation/mise-en-page`, { waitUntil: 'networkidle' });
    await from(page, 'link', /^Étape précédente/);
    await press(page, 'Enter');
    await page.waitForURL('**/questions');
    await focused(page, 'h1', 'après le chargement de l\'éditeur');
});

scenario('Un lien vers une partie de l\'aide y amène', async (page) => {
    await page.goto(`${BASE_URL}/epreuves/derivation/scans`, { waitUntil: 'networkidle' });
    await from(page, 'link', /^Aide : étape/);
    await press(page, 'Enter');
    await page.waitForURL('**/aide#etape-scans');
    await page.waitForLoadState('networkidle');
    await press(page, 'Tab');
    check(await page.evaluate(() => {
        const target = document.getElementById('etape-scans');
        return Boolean(target.compareDocumentPosition(document.activeElement) & (Node.DOCUMENT_POSITION_FOLLOWING | Node.DOCUMENT_POSITION_CONTAINED_BY));
    }), 'Tab ne repart pas de la partie demandée');
});

for (const [name, path] of Object.entries({ 'nouvelle épreuve': '/epreuves/nouvelle', 'import d\'un sujet': '/epreuves/derivation/importer', 'suppression d\'une épreuve': '/epreuves/derivation/supprimer', 'dépôt de scans': '/depots' })) {
    scenario(`Formulaire en erreur : ${name}`, async (page) => {
        await page.goto(BASE_URL + path, { waitUntil: 'networkidle' });
        await page.locator('main form button[type="submit"]').first().focus();
        await press(page, 'Enter');
        await focused(page, '.form-summary', 'le récapitulatif des erreurs prend le focus');
        await press(page, 'Tab', 'Enter');
        await page.waitForFunction(() => document.activeElement?.matches('main input, main select, main textarea'), null, { timeout: 3000 }).catch(() => {
            throw new Error('le lien du récapitulatif n\'amène pas au champ');
        });
    });
}

scenario('Message de réussite', async (page) => {
    await page.goto(`${BASE_URL}/mot-de-passe-oublie`, { waitUntil: 'networkidle' });
    await page.locator('main input[type=email]').fill('personne@tickly.test');
    await press(page, 'Enter');
    await focused(page, '.alert[role=status]', 'le message affiché après un envoi prend le focus');
}, { anonymous: true });

scenario('Connexion refusée', async (page) => {
    await page.goto(`${BASE_URL}/connexion`, { waitUntil: 'networkidle' });
    await focused(page, '#email', 'la page s\'ouvre sur l\'adresse');
    await page.keyboard.type('demo@tickly.test');
    await press(page, 'Tab');
    await page.keyboard.type('mauvais');
    await press(page, 'Enter');
    await page.locator('[role=alert]').waitFor();
    await focused(page, '#password', 'après un refus, le focus est sur le mot de passe');
    const described = await page.evaluate(() => (document.activeElement.getAttribute('aria-describedby') ?? '').split(' ').map((id) => document.getElementById(id)?.textContent ?? '').join(' ').trim());
    check(described !== '', 'le mot de passe refusé n\'est pas relié au message d\'erreur');
}, { anonymous: true });

scenario('Mode sombre au clavier', async (page) => {
    await page.goto(`${BASE_URL}/epreuves`, { waitUntil: 'networkidle' });
    await from(page, 'button', 'Mode sombre');
    await press(page, 'Space');
    check(await page.evaluate(() => document.activeElement.getAttribute('aria-pressed') === 'true' && document.documentElement.dataset.theme === 'dark'), 'Espace n\'active pas le mode sombre');
});

/* Éditeur */

scenario('Éditeur : ouvrir et fermer une question', async (page) => {
    await openEditor(page);
    await openQuestion(page, 2);
    await press(page, 'Escape');
    await focused(page, '.block-read__edit', 'Échap rend le focus au bouton Modifier');
    check(await page.evaluate(() => document.activeElement.textContent.includes('la question 2')), 'le focus n\'est pas revenu à la question 2');
});

scenario('Éditeur : menu d\'une question', async (page) => {
    await openEditor(page);
    await openQuestion(page);
    await from(page, 'button', 'Actions : question 1');
    await press(page, 'ArrowDown');
    await focused(page, '[role=menuitem]:not([aria-disabled])', 'la flèche bas ouvre le menu').catch(() => focused(page, '[role=menuitem]', 'la flèche bas ouvre le menu'));
    await press(page, 'End');
    check(await page.evaluate(() => document.activeElement.textContent.includes('Supprimer')), 'Fin n\'amène pas à la dernière action');
    await press(page, 'ArrowDown');
    check(await page.evaluate(() => document.activeElement === document.querySelector('[role=menuitem]')), 'la flèche bas ne boucle pas au début du menu');
    await press(page, 'Escape');
    await focused(page, '.block-form__head [aria-haspopup=menu][aria-expanded=false]', 'Échap ferme le menu et rend le focus à son bouton');
    check(await page.locator('.block-form').count() === 1, 'Échap dans le menu ferme aussi la question');
    await press(page, 'Enter', 'Tab');
    check(await page.locator('[role=menu]').count() === 0, 'le menu reste ouvert quand Tab en sort');
    check(await page.evaluate(() => document.activeElement !== document.body), 'Tab depuis le menu perd le focus');
});

scenario('Éditeur : supprimer puis annuler', async (page) => {
    await openEditor(page);
    const count = await page.locator('.blocks > li').count();
    await openQuestion(page);
    await from(page, 'button', 'Actions : question 1');
    await press(page, 'Enter', 'End', 'Enter');
    await focused(page, '.undo__action', 'après une suppression, le focus va sur Annuler');
    await announced(page, 'Bouton Annuler disponible');
    await press(page, 'Enter');
    await focused(page, '.block-read__edit', 'après Annuler, le focus va sur l\'élément rétabli');
    check(await page.locator('.blocks > li').count() === count, 'la question n\'est pas rétablie');
    await announced(page, 'Action annulée');
});

scenario('Éditeur : fermer le message d\'annulation', async (page) => {
    await openEditor(page);
    await openQuestion(page);
    await from(page, 'button', 'Actions : question 1');
    await press(page, 'Enter', 'End', 'Enter');
    await focused(page, '.undo__action', 'après une suppression, le focus va sur Annuler');
    await press(page, 'Tab', 'Enter');
    await focused(page, '.block-read__edit', 'fermer le message rend le focus au sujet');
});

scenario('Éditeur : réponses', async (page) => {
    await openEditor(page);
    await openQuestion(page);
    const answers = page.locator('.answers__field input');
    const count = await answers.count();
    await answers.first().focus();
    await press(page, 'Enter');
    await focused(page, '[aria-label="Texte de la réponse B"]', 'Entrée ajoute une réponse et y va');
    check(await answers.count() === count + 1, 'Entrée n\'ajoute pas de réponse');
    await page.keyboard.type('Nouvelle');
    await press(page, 'Alt+ArrowUp');
    await focused(page, '[aria-label="Texte de la réponse A"]', 'Alt+↑ suit la réponse déplacée');
    check(await answers.first().inputValue() === 'Nouvelle', 'Alt+↑ ne déplace pas la réponse');
    await announced(page, 'éponse');
    await press(page, 'Tab', 'Enter', 'End', 'Enter');
    await focused(page, '[aria-label="Texte de la réponse A"]', 'supprimer une réponse garde le focus dans la liste');
    await announced(page, 'Réponse A supprimée');
    check(await answers.count() === count, 'la réponse n\'est pas supprimée');
    await tabTo(page, '.undo__action');
    await press(page, 'Enter');
    check(await answers.count() === count + 1, 'Annuler ne rétablit pas la réponse');
    check(await page.evaluate(() => document.activeElement.closest('.block-form') !== null), 'Annuler perd le focus');
});

scenario('Éditeur : type de réponse aux flèches', async (page) => {
    await openEditor(page);
    await openQuestion(page);
    await page.locator('.segmented input:checked').focus();
    await press(page, 'ArrowRight');
    check(await page.evaluate(() => document.activeElement.matches('.segmented input:checked')), 'la flèche ne choisit pas le type suivant');
});

scenario('Éditeur : mise en forme', async (page) => {
    await openEditor(page);
    await openQuestion(page);
    await press(page, 'Control+a', 'Shift+Tab');
    await tabTo(page, '[aria-label="Gras"]', 'Shift+Tab');
    await press(page, 'Enter');
    await focused(page, '.block-form textarea', 'après Gras, le focus revient au texte');
    check((await page.locator('.block-form textarea').first().inputValue()).startsWith('**'), 'Gras n\'entoure pas la sélection');
});

scenario('Éditeur : image', async (page) => {
    await openEditor(page);
    await page.route('**/images', async (route) => {
        await new Promise((resolve) => setTimeout(resolve, 300));
        await route.fulfill({ status: 422, json: { error: 'Image refusée pour le test.' } });
    });
    await openQuestion(page);
    await from(page, 'button', 'Image');
    await press(page, 'Enter');
    await focused(page, '.image-insert input[type=file]', 'ouvrir Image place le focus sur le fichier');
    await from(page, 'button', 'Insérer l\'image');
    await press(page, 'Enter');
    await announced(page, 'Choisissez d\'abord un fichier');
    await focused(page, '.image-insert input[type=file]', 'sans fichier, le focus va au champ');
    await page.locator('.image-insert input[type=file]').setInputFiles({ name: 'a.png', mimeType: 'image/png', buffer: Buffer.from('test') });
    await page.locator('.image-insert input[type=text]').fill('Courbe');
    await from(page, 'button', 'Insérer l\'image');
    await press(page, 'Enter');
    await announced(page, 'Image refusée');
    check(await page.evaluate(() => document.activeElement.closest('.image-insert') !== null), 'après un envoi refusé, le focus est perdu');
});

scenario('Éditeur : ajouter, déplacer', async (page) => {
    await openEditor(page);
    await from(page, 'button', '+ Section');
    await press(page, 'Enter');
    await focused(page, '.block-form input[type=text]', 'une section ajoutée s\'ouvre sur son titre');
    await from(page, 'button', 'Actions : section');
    await press(page, 'Enter', 'Enter');
    await focused(page, '.block-form__head [aria-haspopup=menu]', 'après Monter, le focus reste sur le menu');
    await announced(page, 'éplacé');
});

scenario('Éditeur : masquer la liste et l\'aperçu', async (page) => {
    await openEditor(page);
    await from(page, 'button', 'Masquer la liste des questions');
    await press(page, 'Enter');
    await focused(page, '.editor__tools [aria-expanded=false]', 'Masquer rend le focus au bouton Liste');
    await press(page, 'Tab', 'Enter');
    await page.locator('.editor__preview').waitFor();
    await from(page, 'button', 'Masquer l\'aperçu de la copie');
    await press(page, 'Enter');
    await focused(page, '.editor__tools [aria-expanded=false]', 'Masquer rend le focus au bouton Aperçu');
});

scenario('Éditeur : panneaux sur téléphone', async (page) => {
    await openEditor(page);
    await from(page, 'button', /^Liste/);
    await press(page, 'Enter');
    await page.locator('dialog[open]').waitFor();
    check(await page.evaluate(() => document.activeElement.closest('dialog') !== null), 'le focus n\'entre pas dans le panneau');
    await press(page, 'Escape');
    await focused(page, '.editor__tools .btn', 'Échap ferme le panneau et rend le focus au bouton');
    await press(page, 'Enter');
    await tabTo(page, 'dialog .subject-list li:nth-child(2) button');
    await press(page, 'Enter');
    await focused(page, '.block-form textarea, .block-form input[type=text]', 'choisir dans le panneau ouvre l\'élément');
}, { viewport: VIEWPORTS.téléphone });

scenario('Éditeur : tout le sujet en texte', async (page) => {
    await openEditor(page);
    await from(page, 'button', /^Autres actions/);
    await press(page, 'Enter', 'Enter');
    await focused(page, 'textarea.code', 'le focus va dans le texte du sujet');
    await press(page, 'Shift+Tab', 'Enter');
    await page.locator('.blocks').waitFor();
    await focused(page, '.editor h1', 'Revenir au formulaire garde le focus dans l\'éditeur');
});

scenario('Éditeur : enregistrement en échec puis réessayé', async (page) => {
    await openEditor(page, (call) => (call === 1 ? 'abort' : { json: { version: 'test' } }));
    await openQuestion(page);
    await page.keyboard.type('x');
    await announced(page, 'Connexion perdue');
    await focused(page, '.block-form textarea', 'l\'échec ne déplace pas le focus');
    await from(page, 'button', 'Réessayer');
    await press(page, 'Enter');
    await announced(page, 'Enregistré');
    await focused(page, '.editor h1', 'après Réessayer, le focus reste dans l\'éditeur');
});

scenario('Éditeur : recalcul des notes confirmé', async (page) => {
    await openEditor(page, (call) => (call === 1 ? { status: 409, json: { error: 'Des notes changeraient.', code: 'regrade' } } : { json: { version: 'test' } }));
    await openQuestion(page);
    await page.keyboard.type('x');
    await announced(page, 'Des notes changeraient');
    await from(page, 'button', 'Recalculer les notes et enregistrer');
    await press(page, 'Enter');
    await announced(page, 'Enregistré');
    await focused(page, '.editor h1', 'après la confirmation, le focus reste dans l\'éditeur');
});

/* Alerte entre onglets */

scenario('Onglets : message fermé au clavier', async (page) => {
    await openEditor(page);
    await openQuestion(page);
    const other = await page.context().newPage();
    await openEditor(other);
    await announced(page, 'aussi ouvert dans un autre onglet');
    await page.bringToFront();
    await focused(page, '.block-form textarea', 'l\'alerte ne vole pas le focus');
    await from(page, 'button', 'Fermer ce message');
    await press(page, 'Enter');
    await focused(page, '.editor h1', 'fermer le message rend le focus au titre');
});

scenario('Onglets : l\'autre onglet se ferme', async (page) => {
    await openEditor(page);
    const other = await page.context().newPage();
    await openEditor(other);
    await announced(page, 'aussi ouvert dans un autre onglet');
    await page.bringToFront();
    await from(page, 'button', 'Fermer ce message');
    await other.close({ runBeforeUnload: false });
    await page.getByText('aussi ouvert dans un autre onglet').waitFor({ state: 'detached', timeout: 1000 }).catch(() => {});
    if (await page.getByRole('button', { name: 'Fermer ce message' }).count() === 0) await focused(page, '.editor h1', 'le message disparu ne perd pas le focus');
});

scenario('Onglets : version dépassée', async (page) => {
    await openEditor(page);
    await openQuestion(page);
    const other = await page.context().newPage();
    await openEditor(other, () => ({ json: { version: 'autre' } }));
    await openQuestion(other);
    await other.keyboard.type('x');
    await announced(page, 'vient d\'être modifié dans un autre onglet');
    await page.bringToFront();
    await focused(page, '.block-form textarea', 'l\'alerte ne vole pas le focus');
    await tabTo(page, '.editor__tabs button', 'Shift+Tab');
    await press(page, 'Enter');
    await page.waitForLoadState('networkidle');
    check(await page.locator('.block-form').count() === 0, 'la dernière version n\'est pas chargée');
});

scenario('Onglets : conflit, garder ma version', async (page) => {
    await openEditor(page, (call) => (call === 1 ? { status: 409, json: { error: 'Ce sujet a été modifié ailleurs.', code: 'stale', version: 'x' } } : { json: { version: 'test' } }));
    await openQuestion(page);
    await page.keyboard.type('x');
    await announced(page, 'modifié ailleurs');
    await focused(page, '.block-form textarea', 'le conflit ne vole pas le focus');
    await tabTo(page, '.editor__error button:last-of-type', 'Shift+Tab');
    await press(page, 'Enter');
    await focused(page, '.editor h1', 'après le choix, le focus reste dans l\'éditeur');
    await announced(page, 'Enregistré');
});

/* Vérification des scans */

const openReview = async (page, status = 200) => {
    await page.route('**/verification/decision', async (route) => {
        await new Promise((resolve) => setTimeout(resolve, 200));
        await route.fulfill(status === 200 ? { json: {} } : { status, json: { error: 'Décision refusée pour le test.' } });
    });
    await page.goto(`${BASE_URL}/epreuves/derivation/verification`, { waitUntil: 'networkidle' });
    await page.locator('.review').waitFor();
};

scenario('Vérification : boutons et raccourcis', async (page) => {
    await openReview(page);
    await from(page, 'button', /^Cochée/);
    await press(page, 'Enter');
    await focused(page, '.review h2', 'après une décision, le focus va au point suivant');
    await announced(page, 'Point suivant');
    const before = await page.locator('.review h2').first().textContent();
    await press(page, 'ArrowRight');
    await page.waitForFunction((t) => document.querySelector('.review h2').textContent !== t, before, { timeout: 2000 }).catch(() => {
        throw new Error('la flèche droite ne passe pas au point suivant');
    });
    await focused(page, '.review h2', 'la flèche garde le focus sur le titre');
});

scenario('Vérification : décision refusée', async (page) => {
    await openReview(page, 500);
    await from(page, 'button', /^Cochée/);
    await press(page, 'Enter');
    await page.locator('.review [role=alert]').waitFor();
    await focused(page, '.review button', 'après une erreur, le focus reste sur le bouton');
});

/* Zones qui se rechargent seules */

scenario('Dépôt : l\'actualisation garde le focus', async (page) => {
    let loads = 0;
    await page.route('**/depots', async (route) => {
        loads++;
        const response = await route.fetch();
        await route.fulfill({ response, body: (await response.text()).replace(/data-pending="\d+"/, 'data-pending="1"') });
    });
    await page.goto(`${BASE_URL}/depots`, { waitUntil: 'networkidle' });
    const target = page.locator('#deposit-results').locator('a[href], button, input:not([type=hidden]), select').first();
    await target.focus();
    const name = await target.evaluate((el) => el.outerHTML);
    await page.waitForFunction(() => document.querySelector('#deposit-results')?.hasAttribute('complete') && document.querySelector('#deposit-results').src);
    await page.waitForTimeout(500);
    check(loads > 1, 'la zone ne s\'est pas rechargée');
    check(await page.evaluate((html) => document.activeElement.outerHTML === html, name), 'le rechargement automatique perd le focus');
});

scenario('Dépôt : une saisie en cours suspend l\'actualisation', async (page) => {
    let loads = 0;
    await page.route('**/depots', async (route) => {
        loads++;
        const response = await route.fetch();
        // Un champ dans la zone, comme pour une page à rattacher à la main
        const body = (await response.text()).replace(/data-pending="\d+"([^>]*)>/, 'data-pending="1"$1></div><input id="essai" aria-label="Essai"><div hidden>');
        await route.fulfill({ response, body });
    });
    await page.goto(`${BASE_URL}/depots`, { waitUntil: 'networkidle' });
    await page.locator('#essai').focus();
    await page.keyboard.type('12');
    await page.waitForTimeout(4500);
    check(loads === 1 && await page.locator('#essai').inputValue() === '12', 'la saisie est effacée par l\'actualisation');
});

scenario('Dépôt : retirer un fichier choisi', async (page) => {
    await page.goto(`${BASE_URL}/depots`, { waitUntil: 'networkidle' });
    const file = (name) => ({ name, mimeType: 'application/pdf', buffer: Buffer.from(name) });
    await page.locator('.dropzone input[type=file]').setInputFiles([file('a.pdf'), file('b.pdf')]);
    await announced(page, '2 fichiers choisis');
    await from(page, 'button', 'Retirer a.pdf');
    await press(page, 'Enter');
    await focused(page, '.upload-list button', 'le focus passe au fichier suivant');
    await announced(page, 'a.pdf retiré');
    await press(page, 'Enter');
    await focused(page, '.dropzone input[type=file]', 'sans fichier, le focus revient au champ');
});

scenario('Barème : l\'essai garde le focus', async (page) => {
    await page.goto(`${BASE_URL}/epreuves/derivation/notes/bareme`, { waitUntil: 'networkidle' });
    await page.locator('.grading-question summary').first().focus();
    await press(page, 'Enter');
    await tabTo(page, '#grading_form_questions_0_points');
    await press(page, 'Control+a');
    await page.keyboard.type('3');
    await page.locator('.grading-changes').waitFor();
    await focused(page, '#grading_form_questions_0_points', 'l\'essai ne déplace pas le focus');
    await page.waitForFunction(() => document.querySelector('[data-grading-trial-target=status]').textContent !== '', null, { timeout: 4000 });
});

scenario('Identification : filtre aux flèches', async (page) => {
    await page.goto(`${BASE_URL}/epreuves/derivation/identification`, { waitUntil: 'networkidle' });
    await page.locator('input[name=filtre]:checked').focus();
    await press(page, 'ArrowRight');
    await page.waitForURL('**filtre=a-regler');
    await page.waitForLoadState('networkidle');
    await focused(page, 'input[name=filtre][value=a-regler]', 'le filtre garde le focus');
    await announced(page, 'Liste affichée : à régler');
});

/* ---------- Lancement ---------- */

const jobs = [
    ...Object.entries(VIEWPORTS).flatMap(([device, viewport]) => [
        ...PUBLIC_PAGES.filter((p) => !p.includes('?')).map((path) => ({ name: `Tab, ${device}, ${path} (sans compte)`, viewport, anonymous: true, run: (page) => walk(page, path) })),
        ...[...PAGES.filter((p) => !p.includes('?')), OPEN_QUESTION].map((path) => ({ name: `Tab, ${device}, ${path}`, viewport, run: (page) => walk(page, path) })),
    ]),
    ...scenarios,
].filter((job) => job.name.toLowerCase().includes(only));

async function runJob({ name, run, viewport = VIEWPORTS.ordinateur, anonymous = false }) {
    const context = await browser.newContext({ viewport, reducedMotion: 'reduce', ...(anonymous ? {} : { storageState }) });
    context.setDefaultTimeout(10000);
    try {
        await run(await context.newPage());
        results.push({ name });
        console.log(`✓ ${name}`);
    } catch (error) {
        results.push({ name, error });
        console.log(`✗ ${name}\n        ${error.message}`);
    } finally {
        await context.close();
    }
}

const queue = [...jobs];
await Promise.all(Array.from({ length: WORKERS }, async () => {
    while (queue.length) await runJob(queue.shift());
}));
await browser.close();

const failed = results.filter((r) => r.error);
if (!results.length || failed.length) {
    console.error(results.length ? `\n${failed.length} échec(s) sur ${results.length} vérifications au clavier.` : `Aucune vérification ne contient « ${only} ».`);
    process.exit(1);
}
console.log(`\n${results.length} vérifications au clavier réussies.`);
