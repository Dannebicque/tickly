<?php

declare(strict_types=1);

namespace App\Tests\Unit\Format;

use App\Format\LatexText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LatexTextTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function texts(): iterable
    {
        yield 'gras et italique' => ['Un \textbf{mot} et \emph{un autre}, \textit{puis} {\bf groupe}', 'Un **mot** et *un autre*, *puis* **groupe**'];
        yield 'code et caractères' => ['\texttt{cd \textasciitilde{}/a\_b} puis \texttt{a \&\& b}', '`cd ~/a_b` puis `a && b`'];
        yield 'groupe vide dans le code' => ['\texttt{>{}>}', '`>>`'];
        yield 'formules gardées' => ['Soit $x^2$, \(y\) et \[z\]', 'Soit $x^2$, $y$ et $z$'];
        yield 'balises AMC' => ['[*gras*] [_italique_] [|code|] [[\pi]]', '**gras** *italique* `code` $\pi$'];
        yield 'typographie' => ["\\og citation\\fg{} --- 50\\,\\% ``a'' \\'etude \\c{c}a", "«\u{a0}citation\u{a0}» — 50\u{202f}% “a” étude ça"];
        yield 'sauts de ligne' => ["Ligne une\\par Ligne deux\\\\Ligne trois\nsuite\n\nParagraphe", "Ligne une\nLigne deux\nLigne trois suite\nParagraphe"];
        yield 'mise en page retirée' => ['\noindent\vspace{2mm}\small Texte\hfill\rule{\linewidth}{0.4pt}', 'Texte'];
        yield 'commentaire' => ["Texte % remarque\nsuite", 'Texte suite'];
        yield 'commande inconnue' => ['\foo{bar} baz', 'bar baz'];
        yield 'astérisques' => ['2*3 et * seul', '2*3 et \* seul'];
        yield 'liste' => ['\begin{itemize}\item un \item deux\end{itemize}', "• un\n• deux"];
        yield 'verbatim' => ["\\begin{verbatim}\nx = 1\n\n  y\n\\end{verbatim}", "```\nx = 1\n\n  y\n```"];
        yield 'dollar échappé' => ['Prix : 5 \$', 'Prix : 5 \$'];
    }

    #[DataProvider('texts')]
    public function testConvert(string $latex, string $expected): void
    {
        self::assertSame($expected, (new LatexText())->convert($latex));
    }

    public function testIgnoredAndUnknownCommandsAreCounted(): void
    {
        $converter = new LatexText();
        $converter->convert('\vspace{1mm}\noindent A \vspace*{2mm} \foo{B} \newpage \includegraphics[width=2cm]{x.png}');

        self::assertSame(['\vspace' => 2, '\noindent' => 1, '\newpage' => 1], $converter->ignored());
        self::assertSame(['\foo' => 1], $converter->unknown());
        self::assertSame(1, $converter->images());
    }
}
