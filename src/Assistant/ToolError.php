<?php

declare(strict_types=1);

namespace App\Assistant;

/** Demande que l'assistant peut corriger lui-même : le message lui est montré. */
final class ToolError extends \RuntimeException
{
}
