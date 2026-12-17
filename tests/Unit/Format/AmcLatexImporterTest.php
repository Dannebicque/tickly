<?php

declare(strict_types=1);

namespace App\Tests\Unit\Format;

use App\Format\AmcLatexImporter;
use App\Format\SubjectImporter;
use PHPUnit\Framework\TestCase;

final class AmcLatexImporterTest extends TestCase
{
    private const FIXTURE = __DIR__.'/../../Fixtures/import/amc-latex.tex';

    public function testCompleteDocumentIsRead(): void
    {
        $result = (new AmcLatexImporter())->parse((string) file_get_contents(self::FIXTURE));

        self::assertSame(4, $result->questionCount());
        [$geo, $france, $rivers, $info, $python, $open] = $result->items;

        // Titre de section avant \insertgroup ; groupe sans \shufflegroup : questions dans l'ordre
        self::assertSame(['k' => 'sec', 't' => 'Géographie', 'o' => true], $geo);
        self::assertSame(['k' => 'sec', 't' => 'Informatique'], $info);

        self::assertSame('u', $france['ty']);
        self::assertSame('Quelle est la **capitale** de la France ?', $france['e']);
        self::assertSame(2.0, $france['p']);
        self::assertSame(['Paris', 'Lyon', 'Marseille'], array_column($france['a'], 't'));
        self::assertSame([true, false, false], array_column($france['a'], 'ok'));
        self::assertArrayHasKey('s', $france['a'][2], 'Barème de la réponse repris');

        self::assertSame('m', $rivers['ty']);
        self::assertSame("Lesquels sont des fleuves ?\nCochez toutes les bonnes réponses.", $rivers['e'], 'Paragraphe gardé');
        self::assertTrue($rivers['o'], 'choices[o] : réponses dans l\'ordre');

        self::assertSame('Que vaut `len("abc")` ?', $python['e']);
        self::assertSame([true, false], array_column($python['a'], 'ok'), '\bonne et \mauvaise');

        self::assertSame('o', $open['ty']);
        self::assertSame(4, $open['l']);
        self::assertSame(2.0, $open['p'], 'Points : la plus haute case du correcteur');

        self::assertSame(['shuffleQuestions' => true, 'idDigits' => 6], $result->settings);
        self::assertArrayHasKey('multiple', $result->scoring, '\baremeDefautM repris');
    }

    public function testLinesPointToTheTexFile(): void
    {
        $result = (new AmcLatexImporter())->parse((string) file_get_contents(self::FIXTURE));

        // Section « Géographie » (ligne 47), questions capitale-france (ligne 9), fleuves (17), redaction (37)
        self::assertSame(47, $result->lineOf(1));
        self::assertSame(9, $result->lineOf(2));
        self::assertSame(17, $result->lineOf(3));
        self::assertSame(37, $result->lineOf(6));
    }

    public function testQuestionsWithoutDocumentAreRead(): void
    {
        $tex = <<<'TEX'
            \begin{question}{q1}\scoring{b=3}
              Combien font $2+2$ ? % commentaire retiré
              \begin{choiceshoriz}
                \wrongchoice{3}
                \correctchoice{4}
              \end{choiceshoriz}
            \end{question}

            \begin{questionmult}{q2}
              Code à lire :
              \begin{verbatim}
            # pas une question
            - pas une réponse
              \end{verbatim}
              \begin{choices}
                \correctchoice{oui}
                \correctchoice{oui aussi}
              \end{choices}
            \end{questionmult}
            TEX;
        $result = (new SubjectImporter())->import($tex);

        self::assertSame(2, $result->questionCount());
        self::assertSame('Combien font $2+2$ ?', $result->items[0]['e']);
        self::assertSame(3.0, $result->items[0]['p']);
        self::assertStringContainsString("```\n# pas une question\n- pas une réponse\n```", $result->items[1]['e']);
        self::assertSame(['oui', 'oui aussi'], array_column($result->items[1]['a'], 't'));
        self::assertSame([], $result->settings, 'Sans groupe, aucun réglage de mélange');
    }

    public function testOpenQuestionKeepsItsAnswerLines(): void
    {
        $tex = <<<'TEX'
            \begin{question}{rediger}
              Justifiez.
              \AMCOpen{lines=6,lineheight={0.7cm},dots=false}{\wrongchoice[0]{0}\scoring{0}\correctchoice[2]{2}\scoring{2}}
            \end{question}

            \begin{question}{court}
              Un mot.
              \AMCOpen{}{\correctchoice[1]{1}\scoring{1}}
            \end{question}
            TEX;
        [$long, $short] = (new SubjectImporter())->import($tex)->items;

        self::assertSame(['o', 6, 7.0, false, 2.0], [$long['ty'], $long['l'], $long['lh'], $long['d'], $long['p']]);
        self::assertSame(['o', 1, 10.0], [$short['ty'], $short['l'], $short['lh']], 'Valeurs par défaut d\'AMC : une ligne de 1 cm');
    }

    public function testProblemsAreLocatedInTheTexFile(): void
    {
        $tex = <<<'TEX'
            \begin{question}{q1}
              Sans bonne réponse ?
              \begin{choices}
                \wrongchoice{a}
                \wrongchoice{a}
              \end{choices}
            \end{question}
            \insertgroup{absent}
            \begin{question}{q2}
              Jamais refermée
            TEX;
        $result = (new AmcLatexImporter())->parse($tex);

        $messages = array_map(static fn (array $n): string => $n['line'].' '.$n['message'], $result->notes);
        self::assertContains('1 aucune réponse juste (\correctchoice).', $messages);
        self::assertContains('5 la réponse « a » est écrite deux fois dans la même question.', $messages);
        self::assertContains('8 le groupe « absent » est inséré mais n\'est défini par aucun \element : rien n\'est repris ici.', $messages);
        self::assertContains('9 question non refermée (\end{question} manquant) : elle n\'est pas reprise.', $messages);
    }

    public function testRandomDrawIsAnnounced(): void
    {
        $tex = "\\element{g}{\n\\begin{question}{a} A ? \\begin{choices}\\correctchoice{x}\\wrongchoice{y}\\end{choices}\\end{question}\n"
            ."\\begin{question}{b} B ? \\begin{choices}\\correctchoice{x}\\wrongchoice{y}\\end{choices}\\end{question}\n}\n"
            .'\\begin{document}\\shufflegroup{g}\\insertgroup[1]{g}\\end{document}';
        $result = (new AmcLatexImporter())->parse($tex);

        self::assertSame(2, $result->questionCount());
        self::assertContains('\insertgroup[1]{g} : AMC tire au hasard 1 question sur les 2 du groupe. Tickly les reprend toutes : retirez celles en trop.', $result->warnings);
    }
}
