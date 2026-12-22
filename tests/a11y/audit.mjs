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
import { BASE_URL, DEV_PAGES, PAGES, PUBLIC_PAGES, launch, logIn, open } from './pages.mjs';

const browser = await launch();
let failures = 0;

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
