import { test } from 'node:test';
import assert from 'node:assert/strict';
import { richTokens, richToHtml } from './richText.js';

test('le code est repéré en bloc et dans la phrase, sans être lu comme une formule', () => {
    const text = 'Que vaut `len("$a$")` ?\n```Python\nx = 1  # $\nprint(x)\n```\nFin $x^2$';
    assert.deepEqual(richTokens(text), [
        { t: 'Que vaut ' },
        { c: 'len("$a$")', lang: '', b: false },
        { t: ' ?' },
        { c: 'x = 1  # $\nprint(x)', lang: 'python', b: true },
        { t: 'Fin $x^2$' },
    ]);
});

test('le HTML du code est échappé', () => {
    const html = richToHtml('```html\n<b>gras</b>\n```');
    assert.equal(html, '<pre class="paper-code" data-lang="html"><code>&lt;b&gt;gras&lt;/b&gt;</code></pre>');
    assert.match(richToHtml('a `<i>` b'), /<code class="paper-code-inline">&lt;i&gt;<\/code>/);
});

test('un bloc non refermé reste du texte', () => {
    assert.deepEqual(richTokens('```\nx'), [{ t: '```\nx' }]);
});

test('l’export LaTeX met le code en verbatim ou en \\texttt', async () => {
    const { latexText } = await import('./latexFormat.js');
    assert.equal(latexText('Soit `a_b{}` et $x$.'), 'Soit \\texttt{a\\_b\\{\\}} et $x$.');
    assert.equal(latexText('Avant\n```py\nx = 1\n```\nAprès'), 'Avant\n\\begin{verbatim}\nx = 1\n\\end{verbatim}\nAprès');
});

test('le résumé d’une question tient sur une ligne', async () => {
    const { richSummaryHtml } = await import('./richText.js');
    assert.equal(richSummaryHtml('Que vaut `f(3)` ?\n```python\nx = 1\n```'), 'Que vaut <code>f(3)</code> ? [code python]');
});
