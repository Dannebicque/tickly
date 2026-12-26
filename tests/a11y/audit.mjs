/*
 * Audit d'accessibilité automatique (axe-core, règles WCAG 2.0 / 2.1 / 2.2 A et AA)
 * de tous les écrans des maquettes, en thème clair puis en thème sombre.
 *
 *   BASE_URL=http://127.0.0.1:6600 npm run a11y
 *
 * Les écrans publics (connexion, inscription) sont audités sans compte, puis
 * l'audit se connecte avec A11Y_EMAIL / A11Y_PASSWORD (compte créé par `make db`).
 *
 * Un audit automatique ne couvre qu'une partie du RGAA : il complète les tests
 * manuels (clavier, lecteur d'écran), il ne les remplace pas.
 */
import AxeBuilder from '@axe-core/playwright';
import { chromium } from 'playwright';

const BASE_URL = process.env.BASE_URL ?? 'http://127.0.0.1:6600';
const EMAIL = process.env.A11Y_EMAIL ?? 'demo@tickly.test';
const PASSWORD = process.env.A11Y_PASSWORD ?? 'demonstration-tickly';
const PUBLIC_PAGES = ['/', '/aide', '/confidentialite', '/mentions-legales', '/connexion', '/inscription', '/inscription?erreurs=1', '/mot-de-passe-oublie', '/mot-de-passe-oublie?erreurs=1', '/mot-de-passe/nouveau', '/verifier-adresse/1', '/donnees/00000000000000000000000000000000'];
// Prévisualisation des e-mails : en développement seulement (auditée si la route répond, pas en CI où l'app tourne en prod)
const EMAILS = ['email_verification', 'password_reset', 'retention_warning', 'access_granted', 'access_granted_open', 'access_reminder', 'account_export'];
const DEV_PAGES = ['/dev/e-mails', ...EMAILS.map((name) => `/dev/e-mails/${name}`)];
const STEPS = ['questions', 'mise-en-page', 'impression', 'scans', 'verification', 'identification', 'notes'];
const PAGES = [
    '/epreuves',
    '/epreuves/nouvelle',
    '/epreuves/nouvelle?erreurs=1',
    '/epreuves/derivation/modifier',
    '/epreuves/derivation/supprimer',
    '/epreuves/derivation/supprimer?erreurs=1',
    '/epreuves/derivation/importer',
    '/epreuves/derivation/importer?erreurs=1',
    '/epreuves/derivation/importer?verifier=1',
    '/eleves',
    '/eleves?premiere=1',
    '/eleves?modifier=1',
    '/eleves?modifier=erreurs',
    '/eleves/nouvelle',
    '/eleves/nouvelle?erreurs=1',
    '/eleves/nouvelle?apercu=1',
    '/depots',
    '/depots?erreurs=1',
    '/compte',
    '/aide',
    '/compte?mdp=1',
    '/compte/assistants',
    '/compte/assistants?assistant=demande',
    '/compte/assistants?assistant=refus',
    '/compte/assistants?assistant=connecte',
    '/oauth/autoriser',
    '/epreuves/r101/questions?relire=1',
    '/epreuves/r101/questions?relire=erreurs',
    '/compte/supprimer',
    '/compte/supprimer?erreurs=1',
    '/design-system',
    ...STEPS.map((step) => `/epreuves/derivation/${step}`),
    '/epreuves/derivation/notes/bareme',
    '/epreuves/derivation/notes/bareme?essai=1',
    '/epreuves/derivation/notes/bareme?essai=erreurs',
    '/epreuves/thermo/verification',
    '/epreuves/thermo/impression',
    '/epreuves/derivation/impression?erreurs=1',
    '/epreuves/derivation/identification?filtre=sans-copie',
    '/epreuves/derivation/identification?filtre=a-regler',
    '/epreuves/derivation/identification/copies/44',
    '/epreuves/thermo/identification',
    '/epreuves/derivation/questions?ouverte=1',
    '/epreuves/derivation/questions?texte=1',
    '/epreuves/derivation/questions?onglets=1',
    '/epreuves/derivation/questions?conflit=1',
    // Administration : le compte de démonstration est super-admin (make db)
    '/admin',
    '/admin/sante',
    '/admin/inscrits',
    '/admin/inscrits?premiere=1',
    '/admin/journal',
    '/admin/inscrits?offrir=1',
    '/admin/inscrits?offrir=erreurs',
    '/admin/inscrits?supprimer=1',
    '/admin/inscrits?supprimer=erreurs',
];

const browser = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});
let failures = 0;

/**
 * Ouvre la page. « ?erreurs=1 » envoie le formulaire vide pour auditer l'affichage des erreurs ;
 * « ?modifier=1 » ouvre la modification de la première liste (« modifier=erreurs » l'envoie avec un nom vide) ;
 * « ?ouverte=1 » ouvre une question, ses réglages, l'aperçu de la copie et un menu ; « ?texte=1 » passe le sujet en texte ;
 * « ?onglets=1 » ouvre le même sujet dans un autre onglet ; « ?conflit=1 » simule un sujet modifié ailleurs (rien n'est enregistré) ;
 * « ?mdp=1 » envoie vide le formulaire du mot de passe (compte) ; « ?apercu=1 » colle une liste d'élèves et affiche son aperçu ; « ?premiere=1 » ouvre le premier lien du tableau ;
 * « ?offrir=1 » ouvre le formulaire d'accès complet du premier inscrit (« offrir=erreurs » l'envoie vide) ;
 * « ?supprimer=1 » ouvre la suppression du compte collègue (« supprimer=erreurs » l'envoie vide : rien n'est supprimé) ;
 * « ?essai=1 » essaie un autre barème sans l'enregistrer (« essai=erreurs » enregistre des points illisibles : refusé) ;
 * « ?assistant=… » présente un assistant IA factice et ouvre sa demande d'accès (« refus » y répond non, « connecte » oui, puis affiche la liste) ;
 * « ?relire=1 » ouvre les questions proposées par un assistant (« relire=erreurs » les envoie toutes décochées : rien n'est ajouté) ;
 * « ?verifier=1 » colle un sujet AMC-TXT avec une remarque et affiche sa vérification avant import.
 */
async function open(page, path) {
    const [url, query] = path.split('?');
    await page.goto(BASE_URL + url, { waitUntil: 'networkidle' });
    if (query === 'erreurs=1') {
        await page.locator('main form button[type="submit"]').first().click();
        await page.waitForLoadState('networkidle');
    } else if (query === 'mdp=1') {
        await page.getByRole('button', { name: 'Changer le mot de passe' }).click();
        await page.waitForLoadState('networkidle');
    } else if (query === 'apercu=1') {
        await page.getByLabel('Nom de la liste').fill('Terminale, groupe 2');
        await page.getByLabel('Ou collez les cellules de votre tableur').fill('Numéro;Nom;Prénom\n22134087;Petit;Noah\n;Roux;Rose\n');
        await page.getByRole('button', { name: "Voir l'aperçu" }).click();
        await page.waitForLoadState('networkidle');
    } else if (query === 'verifier=1') {
        await page.getByLabel('Ou collez le texte').fill('*( Partie 1\n* La **capitale** de la France ?\n+ Paris\n- Lyon\n- Lyon\n*)\n*<lines=3> Expliquez.\n');
        await page.getByRole('button', { name: 'Vérifier' }).click();
        await page.waitForLoadState('networkidle');
    } else if (query?.startsWith('essai=')) {
        await page.locator('.grading-question summary').first().click();
        if (query === 'essai=1') {
            await page.getByLabel('Dans les notes').first().selectOption('excluded');
            await page.locator('.grading-changes').waitFor();
        } else {
            await page.locator('#grading_form_questions_0_points').fill('beaucoup');
            await page.getByRole('button', { name: 'Enregistrer et recalculer les notes' }).first().click();
            await page.locator('.form-summary').waitFor();
        }
        await page.waitForLoadState('networkidle');
    } else if (query?.startsWith('modifier=')) {
        await page.locator('main tbody a').first().click();
        await page.getByRole('link', { name: 'Modifier la liste' }).click();
        await page.waitForLoadState('networkidle');
        if (query === 'modifier=erreurs') {
            await page.locator('main tbody input[type="text"]').first().fill('');
            await page.getByRole('button', { name: 'Enregistrer la liste' }).click();
            await page.waitForLoadState('networkidle');
        }
    } else if (query?.startsWith('offrir=')) {
        // Formulaire « Offrir un accès complet » du premier inscrit (« offrir=erreurs » l'envoie sans motif)
        await page.locator('main tbody a').first().click();
        await page.getByRole('link', { name: /Offrir un accès complet|Changer la durée/ }).click();
        await page.waitForLoadState('networkidle');
        if (query === 'offrir=erreurs') {
            await page.locator('main form button[type="submit"]').first().click();
            await page.waitForLoadState('networkidle');
        }
    } else if (query?.startsWith('supprimer=')) {
        await page.getByRole('link', { name: 'Collègue de démonstration' }).click();
        await page.getByRole('link', { name: 'Supprimer le compte…' }).click();
        await page.waitForLoadState('networkidle');
        if (query === 'supprimer=erreurs') {
            await page.getByRole('button', { name: 'Supprimer définitivement ce compte' }).click();
            await page.waitForLoadState('networkidle');
        }
    } else if (query === 'ouverte=1') {
        await page.getByRole('button', { name: 'Modifier la question 1' }).click();
        await page.locator('.block-form .settings > summary').click();
        await page.getByRole('button', { name: 'Aperçu de la copie' }).click();
        await page.getByRole('button', { name: 'Actions : question 1' }).click();
    } else if (query === 'texte=1') {
        await page.getByRole('button', { name: /^Autres actions/ }).click();
        await page.getByRole('menuitem', { name: 'Modifier tout le sujet en texte' }).click();
    } else if (query === 'onglets=1') {
        await (await page.context().newPage()).goto(BASE_URL + url, { waitUntil: 'networkidle' });
        await page.getByText('aussi ouvert dans un autre onglet').waitFor();
    } else if (query === 'conflit=1') {
        await page.route('**/sujet', (route) => route.fulfill({ status: 409, json: { error: 'Ce sujet a été modifié ailleurs.', code: 'stale', version: 'x' } }));
        await page.getByRole('button', { name: 'Modifier la question 1' }).click();
        await page.locator('.block-form textarea').first().fill('Énoncé modifié');
        await page.getByRole('button', { name: 'Remplacer par ma version' }).waitFor();
    } else if (query?.startsWith('assistant=')) {
        await askAccess(page, query === 'assistant=connecte');
        if (query === 'assistant=refus') {
            await page.getByRole('button', { name: 'Refuser' }).click();
            await page.getByRole('link', { name: 'Audit' }).waitFor();
        } else if (query === 'assistant=connecte') {
            await page.getByRole('button', { name: 'Autoriser' }).click();
            await page.waitForURL(/assistant\.example/);
            await page.goto(BASE_URL + url, { waitUntil: 'networkidle' });
        }
    } else if (query?.startsWith('relire=')) {
        await page.getByRole('link', { name: /^Relire/ }).click();
        await page.locator('input[name="garder[]"]').first().waitFor();
        if (query === 'relire=erreurs') {
            for (const box of await page.locator('input[name="garder[]"]').all()) await box.uncheck();
            await page.getByRole('button', { name: 'Ajouter les questions cochées' }).click();
            await page.locator('.alert--error').waitFor();
        }
    } else if (query === 'premiere=1') {
        await page.locator('main tbody a').first().click();
        await page.waitForLoadState('networkidle');
    }
    // Turbo pose aria-busy sur <html> pendant une visite : attendre la fin pour ne pas l'auditer
    await page.waitForSelector('html:not([aria-busy])');
}

/** Se présente comme un assistant IA et ouvre la page où l'enseignant accepte ou refuse. */
async function askAccess(page, leave) {
    // Assistant factice. Une réponse vide (204) garde à l'écran la page qui y renvoie d'elle-même
    const back = 'https://assistant.example/retour';
    await page.route(`${back}**`, (route) => route.fulfill(leave ? { body: 'Audit' } : { status: 204 }));
    const registered = await page.request.post(`${BASE_URL}/oauth/enregistrer`, { data: { client_name: 'Audit', redirect_uris: [back] } });
    const { client_id: clientId } = await registered.json();
    await page.goto(`${BASE_URL}/oauth/autoriser?${new URLSearchParams({
        response_type: 'code', client_id: clientId, redirect_uri: back, code_challenge: 'x'.repeat(43), code_challenge_method: 'S256',
    })}`, { waitUntil: 'networkidle' });
}

async function logIn(page) {
    await page.goto(`${BASE_URL}/connexion`, { waitUntil: 'networkidle' });
    await page.getByLabel('Adresse e-mail').fill(EMAIL);
    await page.getByLabel('Mot de passe').fill(PASSWORD);
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await page.waitForURL(`${BASE_URL}/epreuves`).catch(() => {
        console.error(`Connexion impossible avec ${EMAIL} : créez le compte avec « make db ».`);
        process.exit(1);
    });
}

const probe = await browser.newPage();
const devAvailable = (await probe.goto(`${BASE_URL}/dev/e-mails`))?.status() === 200;
await probe.close();
if (!devAvailable) {
    console.log('Prévisualisation des e-mails absente (application hors développement) : non auditée.');
}

for (const colorScheme of ['light', 'dark']) {
    const context = await browser.newContext({ colorScheme, reducedMotion: 'reduce' });
    const page = await context.newPage();

    for (const path of [...PUBLIC_PAGES, ...(devAvailable ? DEV_PAGES : []), 'connexion', ...PAGES]) {
        if (path === 'connexion') {
            await logIn(page);
            continue;
        }
        await open(page, path);
        const { violations } = await new AxeBuilder({ page })
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
            // La barre de débogage Symfony n'existe qu'en développement
            .exclude('.sf-toolbar')
            .analyze();
        // Remettre l'onglet audité dans son état normal pour l'écran suivant
        await page.unroute('**/sujet');
        for (const other of context.pages().filter((p) => p !== page)) await other.close();

        if (violations.length === 0) {
            console.log(`✓ ${colorScheme.padEnd(5)} ${path}`);
            continue;
        }
        failures += violations.length;
        console.log(`✗ ${colorScheme.padEnd(5)} ${path}`);
        for (const v of violations) {
            console.log(`    [${v.impact}] ${v.id} : ${v.help}`);
            v.nodes.slice(0, 3).forEach((n) => console.log(`        ${n.target.join(' ')}`));
        }
    }
    await context.close();
}

await browser.close();
if (failures > 0) {
    console.error(`\n${failures} violation(s) d'accessibilité.`);
    process.exit(1);
}
console.log('\nAucune violation détectée par axe-core.');
