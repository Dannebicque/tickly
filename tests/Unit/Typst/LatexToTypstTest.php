<?php

declare(strict_types=1);

namespace App\Tests\Unit\Typst;

use App\Typst\LatexToTypst;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LatexToTypstTest extends TestCase
{
    #[TestWith(['\frac{1}{2}', 'frac(1, 2)'])]
    #[TestWith(['\dfrac{P(A\cap B)}{P(A)}', 'display(frac(P(A inter B), P(A)))'])]
    #[TestWith(['x^2+y_1', 'x^(2) +y_(1)'])]
    #[TestWith(['e^{-\lambda x}', 'e^(- lambda x)'])]
    #[TestWith(['\sqrt[3]{x+1}', 'root(3, x+1)'])]
    #[TestWith(['P_{\overline{A}}(B)=0{,}25', 'P_(overline(A)) (B)= "0,25"'])]
    #[TestWith(['x \in [0;1]', 'x in \[ 0\; 1 \]'])]
    #[TestWith(['a<b', 'a lt b'])]
    #[TestWith(['\mathbb{R}', 'RR'])]
    #[TestWith(['\text{si } x \geq 0', '"si " x gt.eq 0'])]
    #[TestWith(['\left( \frac{a}{b} \right)^2', '( frac(a, b) )^(2)'])]
    #[TestWith(['ab', 'a b'])]
    #[TestWith(['2u_n', '2 u_(n)'])]
    #[TestWith(["f'(x)", "f'(x)"])]
    #[TestWith(['é', '"é"'])]
    #[TestWith(['x"y#z', 'x \" y \# z'])]
    public function testConvertsCommonFormulas(string $latex, string $typst): void
    {
        self::assertSame($typst, (new LatexToTypst())->math($latex));
    }

    public function testUnknownCommandIsKeptAndReported(): void
    {
        $converter = new LatexToTypst();

        self::assertSame('upright("foo") x', $converter->math('\foo{x}'));
        self::assertSame(['\foo'], $converter->unknownCommands());
    }

    public function testSplitsTextAndFormulas(): void
    {
        self::assertSame(
            [['t' => 'Soit '], ['m' => 'x^(2)'], ['t' => ' et un prix de 5 $.']],
            (new LatexToTypst())->segments('Soit $x^2$ et un prix de 5 \$.'),
        );
    }

    public function testLonelyDollarStaysText(): void
    {
        self::assertSame([['t' => 'Coût : 5$ environ']], (new LatexToTypst())->segments('Coût : 5$ environ'));
    }

    public function testCodeIsNeverReadAsMath(): void
    {
        self::assertSame(
            [
                ['t' => 'Avec '],
                ['c' => 'a = "$x$"', 'lang' => '', 'b' => false],
                ['t' => ' et '],
                ['m' => 'x'],
                ['t' => ' :'],
                ['c' => "print('$')\n    pass", 'lang' => 'python', 'b' => true],
                ['t' => 'Fin.'],
            ],
            (new LatexToTypst())->segments("Avec `a = \"\$x\$\"` et \$x\$ :\n```Python\nprint('\$')\n    pass\n```\nFin."),
        );
    }

    public function testImagesAreLookedUpNextToTheTemplate(): void
    {
        self::assertSame(
            [['t' => 'Soit '], ['m' => 'f'], ['t' => ' :'], ['i' => 'images/0123456789abcdef.png', 'alt' => 'Courbe de $f$']],
            (new LatexToTypst())->segments('Soit $f$ :![Courbe de $f$](0123456789abcdef.png)'),
        );
    }

    public function testReferencesBecomeAppendixLetters(): void
    {
        self::assertSame(
            [['t' => 'Voir '], ['t' => 'annexe B'], ['t' => ' et '], ['t' => 'annexe ?']],
            (new LatexToTypst(['a' => 'A', 'b' => 'B']))->segments('Voir [annexe:b] et [annexe:x]'),
        );
    }

    public function testBoldAndItalicAreMarkedOnTextAndFormulas(): void
    {
        self::assertSame(
            [['t' => 'Le '], ['t' => 'mot', 'w' => 'b'], ['t' => ' '], ['t' => 'vaut ', 'w' => 'i'], ['m' => 'x^(2)', 'w' => 'i']],
            (new LatexToTypst())->segments('Le **mot** *vaut $x^2$*'),
        );
    }
}
