<?php

declare(strict_types=1);

namespace App\Print;

/** Document d'impression préparé en tâche de fond. */
enum PrintJobKind: string
{
    /** Le PDF de toutes les copies, avec la position des cases, puis le corrigé. */
    case Copies = 'copies';
    /** Le corrigé seul (bonne réponse changée après la génération). */
    case AnswerKey = 'answer_key';
}
